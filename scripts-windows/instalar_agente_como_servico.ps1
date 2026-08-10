<#
.SYNOPSIS
    Instala o agente de troca de senha (agente_troca_senha.ps1) como um
    servico permanente do Windows, usando o NSSM.

.DESCRIPTION
    Baixa e instala o NSSM, cria o servico "AgenteSenhaCIT" apontando para
    o script do agente, configura reinicio automatico em caso de falha, e
    inicia o servico.

    Rode este script como Administrador, DEPOIS de já ter testado o
    agente_troca_senha.ps1 manualmente com sucesso.

.NOTES
    Ajuste as variaveis na secao CONFIGURACAO abaixo antes de rodar.
#>

# =====================================================================
# CONFIGURACAO - ajuste antes de rodar
# =====================================================================

# Caminho completo onde está o agente_troca_senha.ps1 nesta máquina
$ScriptPath = "C:\Scripts\Agente-Senha\agente_troca_senha.ps1"

# Se a conta que roda o serviço for uma conta de domínio específica
# (delegada com "Reset Password"), preencha aqui. Deixe em branco para
# rodar como Local System (padrão, se a permissão foi delegada ao
# COMPUTADOR em vez de uma conta específica).
$ContaServico = ""       # ex: "DOMINIO\svc-agente-senha"
$SenhaServico = ""       # senha dessa conta, se preenchida acima

# =====================================================================
# Não é necessário alterar nada abaixo desta linha
# =====================================================================

$NomeServico = "AgenteSenhaCIT"
$PastaAgente = Split-Path -Path $ScriptPath -Parent
$NssmPath = "C:\Scripts\nssm.exe"
$LogServico = Join-Path $PastaAgente "servico.log"

# ---------------------------------------------------------------------
# Validacoes iniciais
# ---------------------------------------------------------------------
if (-not (Test-Path $ScriptPath)) {
    Write-Host "ERRO: não encontrei o script em '$ScriptPath'. Ajuste a variável `$ScriptPath e rode novamente." -ForegroundColor Red
    exit 1
}

$isAdmin = ([Security.Principal.WindowsIdentity]::GetCurrent()).Groups -contains "S-1-5-32-544"
if (-not $isAdmin) {
    Write-Host "ERRO: rode este script como Administrador." -ForegroundColor Red
    exit 1
}

# ---------------------------------------------------------------------
# 1) Baixa e extrai o NSSM, se ainda não estiver presente
# ---------------------------------------------------------------------
if (-not (Test-Path $NssmPath)) {
    Write-Host "Baixando o NSSM..."
    $zipPath = "$env:TEMP\nssm.zip"
    $extractPath = "$env:TEMP\nssm_extract"

    try {
        Invoke-WebRequest -Uri "https://nssm.cc/release/nssm-2.24.zip" -OutFile $zipPath -ErrorAction Stop
    } catch {
        Write-Host "ERRO ao baixar o NSSM: $($_.Exception.Message)" -ForegroundColor Red
        Write-Host "Se este servidor não tem acesso à internet, baixe manualmente em https://nssm.cc/download em outra máquina, copie nssm.exe para C:\Scripts\nssm.exe e rode este script de novo." -ForegroundColor Yellow
        exit 1
    }

    Expand-Archive -Path $zipPath -DestinationPath $extractPath -Force

    New-Item -ItemType Directory -Path "C:\Scripts" -Force | Out-Null
    Copy-Item "$extractPath\nssm-2.24\win64\nssm.exe" -Destination $NssmPath -Force

    Write-Host "NSSM instalado em $NssmPath" -ForegroundColor Green
} else {
    Write-Host "NSSM já presente em $NssmPath - pulando download."
}

# ---------------------------------------------------------------------
# 2) Remove uma instalação anterior do serviço, se existir (permite
#    rodar este script de novo para reconfigurar, sem dar erro)
# ---------------------------------------------------------------------
$servicoExistente = Get-Service -Name $NomeServico -ErrorAction SilentlyContinue
if ($servicoExistente) {
    Write-Host "Serviço '$NomeServico' já existe - removendo para reinstalar..."
    Stop-Service -Name $NomeServico -Force -ErrorAction SilentlyContinue
    & $NssmPath remove $NomeServico confirm
    Start-Sleep -Seconds 2
}

# ---------------------------------------------------------------------
# 3) Instala o serviço
# ---------------------------------------------------------------------
Write-Host "Instalando o serviço '$NomeServico'..."

$powershellExe = "C:\Windows\System32\WindowsPowerShell\v1.0\powershell.exe"
$argumentos = "-ExecutionPolicy Bypass -File `"$ScriptPath`""

& $NssmPath install $NomeServico $powershellExe $argumentos

& $NssmPath set $NomeServico AppDirectory $PastaAgente
& $NssmPath set $NomeServico AppExit Default Restart
& $NssmPath set $NomeServico AppRestartDelay 5000
& $NssmPath set $NomeServico AppStdout $LogServico
& $NssmPath set $NomeServico AppStderr $LogServico
& $NssmPath set $NomeServico Start SERVICE_AUTO_START
& $NssmPath set $NomeServico DisplayName "Agente de Troca de Senha - CIT"
& $NssmPath set $NomeServico Description "Recebe pedidos do sistema CIT para redefinir senhas no AD via Kerberos/RPC (Set-ADAccountPassword), sem exigir LDAPS."

if ($ContaServico -ne "") {
    Write-Host "Configurando o serviço para rodar como '$ContaServico'..."
    & $NssmPath set $NomeServico ObjectName $ContaServico $SenhaServico
}

# ---------------------------------------------------------------------
# 4) Libera a porta no firewall (ajuste o RemoteAddress para o IP real
#    do servidor onde o CIT/Docker está rodando)
# ---------------------------------------------------------------------
$IpServidorCIT = "10.1.180.50"  # <-- ajuste se for diferente

$regraExistente = Get-NetFirewallRule -DisplayName "Agente Senha CIT" -ErrorAction SilentlyContinue
if (-not $regraExistente) {
    Write-Host "Criando regra de firewall para a porta 8443 (origem: $IpServidorCIT)..."
    New-NetFirewallRule -DisplayName "Agente Senha CIT" -Direction Inbound -Protocol TCP `
        -LocalPort 8443 -RemoteAddress $IpServidorCIT -Action Allow -Profile Any | Out-Null
} else {
    Write-Host "Regra de firewall 'Agente Senha CIT' já existe - pulando."
}

# ---------------------------------------------------------------------
# 5) Inicia o serviço
# ---------------------------------------------------------------------
Write-Host "Iniciando o serviço..."
Start-Service -Name $NomeServico
Start-Sleep -Seconds 2

$status = Get-Service -Name $NomeServico
Write-Host ""
Write-Host "=========================================="
Write-Host "Status do serviço: $($status.Status)" -ForegroundColor $(if ($status.Status -eq "Running") { "Green" } else { "Red" })
Write-Host "=========================================="

# ---------------------------------------------------------------------
# 6) Teste local automático
# ---------------------------------------------------------------------
Start-Sleep -Seconds 2
try {
    $teste = Invoke-RestMethod -Uri "http://localhost:8443/ping" -TimeoutSec 5
    Write-Host "Teste local (ping): sucesso -> $($teste.message)" -ForegroundColor Green
} catch {
    Write-Host "Teste local (ping) FALHOU: $($_.Exception.Message)" -ForegroundColor Red
    Write-Host "Verifique o log em: $LogServico" -ForegroundColor Yellow
}

Write-Host ""
Write-Host "Verifique também, deste mesmo servidor, se a política local de firewall não está sob controle de GPO:"
Write-Host "    netsh advfirewall show currentprofile"
Write-Host "(procure pela linha 'LocalFirewallRules' - deve mostrar 'Enable', não 'N/A (GPO-store only)')"
