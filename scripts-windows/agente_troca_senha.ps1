<#
.SYNOPSIS
    Agente HTTP que recebe pedidos de troca de senha do sistema CIT e os
    executa localmente no Active Directory, via modulo PowerShell
    ActiveDirectory (Set-ADAccountPassword) - metodo que usa Kerberos/RPC,
    nao exige LDAPS.

.DESCRIPTION
    Roda uma maquina Windows QUALQUER do dominio (nao precisa ser o
    Controlador de Dominio), com o modulo ActiveDirectory (RSAT) instalado.

    Fica escutando requisicoes HTTP na porta configurada. O CIT chama esse
    agente em vez de falar direto com o AD via LDAP, quando o AD nao tem
    LDAPS configurado.

    Endpoints:
      GET  /ping           - healthcheck simples (usado pelo botao "Testar Agente")
      POST /reset-password - troca a senha de um usuario do AD

.NOTES
    Veja "IMPLANTACAO_AGENTE_SENHA.md" (arquivo que acompanha este script)
    para o passo a passo completo de instalacao, permissoes e como
    transformar isso num servico do Windows.
#>

# =====================================================================
# CONFIGURACAO - ajuste estas linhas para o seu ambiente
# =====================================================================

# Porta onde o agente vai escutar. Precisa ser liberada no firewall do
# Windows APENAS para o IP do servidor onde o CIT (Docker) roda.
$Porta = 8443

# Token de autenticacao - o mesmo valor que voce vai colocar no campo
# "Token do Agente" nas configuracoes de LDAP/AD do CIT. Gere um valor
# aleatorio forte, por exemplo com:
#   -join ((48..57)+(65..90)+(97..122) | Get-Random -Count 48 | % {[char]$_})
$Token = "COLE_AQUI_UM_TOKEN_ALEATORIO_FORTE"

# Arquivo de log das requisicoes recebidas (sucesso e falha), para auditoria
$LogPath = "C:\Scripts\Agente-Senha\agente_senha.log"

# =====================================================================
# Nao e necessario alterar nada abaixo desta linha
# =====================================================================

Import-Module ActiveDirectory -ErrorAction Stop

function Escrever-Log {
    param([string]$Mensagem)
    $timestamp = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    $linha = "[$timestamp] $Mensagem"
    Write-Output $linha
    try {
        Add-Content -Path $LogPath -Value $linha -ErrorAction SilentlyContinue
    } catch {}
}

$pastaLog = Split-Path -Path $LogPath -Parent
if (-not (Test-Path $pastaLog)) {
    New-Item -ItemType Directory -Path $pastaLog -Force | Out-Null
}

# ---------------------------------------------------------------------
# Prepara o listener HTTP nativo do .NET (sem dependencias externas)
# ---------------------------------------------------------------------
$prefixo = "http://+:$Porta/"

$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add($prefixo)

try {
    $listener.Start()
} catch {
    Escrever-Log "ERRO ao iniciar o listener em $prefixo : $($_.Exception.Message)"
    Escrever-Log "Se o erro for 'Access is denied', rode este comando uma unica vez, como Administrador:"
    Escrever-Log "    netsh http add urlacl url=$prefixo user=Everyone"
    Escrever-Log "(ou rode este script sempre como Administrador/SYSTEM, o que dispensa o comando acima)"
    exit 1
}

Escrever-Log "Agente de troca de senha iniciado. Escutando em $prefixo"
Escrever-Log "Pressione Ctrl+C para parar (ou pare o servico, se estiver rodando como servico)."

# ---------------------------------------------------------------------
# Loop principal - fica sempre rodando, atendendo uma requisicao por vez
# ---------------------------------------------------------------------
while ($listener.IsListening) {
    try {
        $context = $listener.GetContext()  # bloqueia aqui até chegar uma requisição
    } catch {
        Escrever-Log "ERRO ao aceitar conexão: $($_.Exception.Message)"
        continue
    }

    $request = $context.Request
    $response = $context.Response

    try {
        $ip = $request.RemoteEndPoint.Address.ToString()

        # -------------------------------------------------------------
        # GET /ping - healthcheck (nao exige token, so confirma que o
        # agente esta de pe; nao expoe nenhuma informacao sensivel)
        # -------------------------------------------------------------
        if ($request.HttpMethod -eq "GET" -and $request.Url.AbsolutePath -eq "/ping") {
            $corpoResposta = '{"success":true,"message":"Agente ativo."}'
            $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
            $response.ContentType = "application/json"
            $response.StatusCode = 200
            $response.OutputStream.Write($bytes, 0, $bytes.Length)
            $response.OutputStream.Close()
            continue
        }

        # -------------------------------------------------------------
        # Todas as outras rotas exigem o token no cabecalho X-Agent-Token
        # -------------------------------------------------------------
        $tokenRecebido = $request.Headers["X-Agent-Token"]

        if ($tokenRecebido -ne $Token) {
            Escrever-Log "Tentativa com token invalido, de $ip."
            $corpoResposta = '{"success":false,"message":"Token invalido."}'
            $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
            $response.StatusCode = 401
            $response.ContentType = "application/json"
            $response.OutputStream.Write($bytes, 0, $bytes.Length)
            $response.OutputStream.Close()
            continue
        }

        # -------------------------------------------------------------
        # POST /reset-password - troca a senha de fato
        # -------------------------------------------------------------
        if ($request.HttpMethod -eq "POST" -and $request.Url.AbsolutePath -eq "/reset-password") {
            $reader = New-Object System.IO.StreamReader($request.InputStream, [System.Text.Encoding]::UTF8)
            $corpoRecebido = $reader.ReadToEnd()
            $reader.Close()

            $dados = $null
            try {
                $dados = $corpoRecebido | ConvertFrom-Json -ErrorAction Stop
            } catch {
                Escrever-Log "Corpo da requisicao invalido (nao e JSON), de $ip."
                $corpoResposta = '{"success":false,"message":"Corpo da requisicao invalido."}'
                $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
                $response.StatusCode = 400
                $response.ContentType = "application/json"
                $response.OutputStream.Write($bytes, 0, $bytes.Length)
                $response.OutputStream.Close()
                continue
            }

            $usuario = $dados.username
            $novaSenha = $dados.new_password
            $forcarTroca = [bool]$dados.force_change_at_logon

            if (-not $usuario -or -not $novaSenha) {
                $corpoResposta = '{"success":false,"message":"Campos username e new_password sao obrigatorios."}'
                $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
                $response.StatusCode = 400
                $response.ContentType = "application/json"
                $response.OutputStream.Write($bytes, 0, $bytes.Length)
                $response.OutputStream.Close()
                continue
            }

            try {
                $senhaSegura = ConvertTo-SecureString -String $novaSenha -AsPlainText -Force

                Set-ADAccountPassword -Identity $usuario -NewPassword $senhaSegura -Reset -ErrorAction Stop

                if ($forcarTroca) {
                    Set-ADUser -Identity $usuario -ChangePasswordAtLogon $true -ErrorAction SilentlyContinue
                }

                Escrever-Log "Senha do usuario '$usuario' redefinida com sucesso (solicitado por $ip)."

                $corpoResposta = '{"success":true,"message":"Senha redefinida com sucesso."}'
                $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
                $response.StatusCode = 200
                $response.ContentType = "application/json"
                $response.OutputStream.Write($bytes, 0, $bytes.Length)
                $response.OutputStream.Close()
            } catch {
                $mensagemErro = $_.Exception.Message
                Escrever-Log "ERRO ao redefinir senha do usuario '$usuario': $mensagemErro"

                $corpoResposta = (@{ success = $false; message = $mensagemErro } | ConvertTo-Json)
                $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
                $response.StatusCode = 500
                $response.ContentType = "application/json"
                $response.OutputStream.Write($bytes, 0, $bytes.Length)
                $response.OutputStream.Close()
            }

            continue
        }

        # -------------------------------------------------------------
        # Qualquer outra rota/metodo
        # -------------------------------------------------------------
        $corpoResposta = '{"success":false,"message":"Rota nao encontrada."}'
        $bytes = [System.Text.Encoding]::UTF8.GetBytes($corpoResposta)
        $response.StatusCode = 404
        $response.ContentType = "application/json"
        $response.OutputStream.Write($bytes, 0, $bytes.Length)
        $response.OutputStream.Close()

    } catch {
        Escrever-Log "ERRO inesperado ao processar requisicao: $($_.Exception.Message)"
        try { $response.StatusCode = 500; $response.OutputStream.Close() } catch {}
    }
}

$listener.Stop()
Escrever-Log "Agente de troca de senha encerrado."
