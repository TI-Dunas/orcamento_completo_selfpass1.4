# Implantação do Agente de Troca de Senha (alternativa ao LDAPS)

Este agente resolve um problema específico: o Active Directory só permite
trocar a senha de um usuário em uma conexão LDAP **criptografada** (LDAPS).
Se o seu AD não tem LDAPS configurado (nenhum certificado nos Controladores
de Domínio), a troca de senha via LDAP simples é recusada pelo próprio
Windows - não é uma limitação do CIT.

Este agente contorna isso: ele roda numa máquina Windows do domínio e troca
a senha usando o cmdlet `Set-ADAccountPassword`, que usa Kerberos/RPC (já
criptografado nativamente pelo Windows), sem exigir LDAPS.

**A busca de usuário no AD continua funcionando em LDAP simples, sem
mudança nenhuma** - só a troca de senha em si passa a usar este agente.

## 1. Escolha a máquina

Precisa ser uma máquina Windows **no domínio** (Windows Server ou até um
Windows 10/11 profissional, desde que fique sempre ligada). **Não precisa
ser o Controlador de Domínio** - de propósito, para não expor o DC
diretamente à rede onde o Docker roda.

## 2. Instale o módulo ActiveDirectory (RSAT)

No PowerShell, como Administrador:

```powershell
Install-WindowsFeature RSAT-AD-PowerShell
```

(Em uma estação de trabalho, em vez de Windows Server, use:
`Add-WindowsCapability -Online -Name Rsat.ActiveDirectory.DS-LDS.Tools~~~~0.0.1.0`)

## 3. Delegue a permissão de "Reset Password"

A conta que vai rodar o agente (se for uma conta de serviço dedicada) ou o
computador em si (se for rodar como SYSTEM) precisa ter permissão para
redefinir senha nas OUs onde estão os usuários:

1. Abra **Active Directory Users and Computers**.
2. Clique com botão direito na OU relevante → **Delegate Control**.
3. Selecione a conta/computador do agente.
4. Marque **"Reset user passwords and force password change at next logon"**.

## 4. Gere um token forte

No PowerShell, na própria máquina do agente:

```powershell
-join ((48..57)+(65..90)+(97..122) | Get-Random -Count 48 | % {[char]$_})
```

Copie o resultado - você vai usar em **dois lugares**: na variável `$Token`
do script `agente_troca_senha.ps1`, e no campo **"Token do Agente"** nas
configurações de LDAP/AD do CIT.

## 5. Configure o script

Copie `agente_troca_senha.ps1` para, por exemplo,
`C:\Scripts\Agente-Senha\agente_troca_senha.ps1`, e edite as 3 linhas de
configuração no topo:

```powershell
$Porta = 8443
$Token = "COLE_AQUI_O_TOKEN_QUE_VOCE_GEROU"
$LogPath = "C:\Scripts\Agente-Senha\agente_senha.log"
```

## 6. Libere a porta no firewall (só para o IP do Docker)

**Importante**: restrinja ao IP exato do servidor onde o CIT roda, para não
expor essa porta pra rede inteira.

```powershell
New-NetFirewallRule -DisplayName "Agente Senha CIT" -Direction Inbound `
    -Protocol TCP -LocalPort 8443 -RemoteAddress 10.1.180.50 -Action Allow
```
(troque `10.1.180.50` pelo IP real do servidor do CIT.)

## 7. Teste manualmente antes de instalar como serviço

Como Administrador:

```powershell
powershell -ExecutionPolicy Bypass -File "C:\Scripts\Agente-Senha\agente_troca_senha.ps1"
```

Deve aparecer:
```
Agente de troca de senha iniciado. Escutando em http://+:8443/
```

Se aparecer erro "Access is denied" ao iniciar o listener, rode uma vez
(como Administrador):
```powershell
netsh http add urlacl url=http://+:8443/ user=Everyone
```

Deixe rodando e, de outra máquina (ou do próprio servidor do CIT), teste o
healthcheck:
```powershell
Invoke-RestMethod -Uri "http://IP-DO-AGENTE:8443/ping"
```
Deve responder `{"success":true,"message":"Agente ativo."}`.

Pare o teste com `Ctrl+C`.

## 8. Instale como serviço do Windows (para rodar sempre, sem precisar de tela aberta)

Este script precisa ficar **sempre ativo** (diferente do script de
impressão, que roda periodicamente). A forma recomendada é usando o
[NSSM](https://nssm.cc/) (Non-Sucking Service Manager), gratuito:

1. Baixe o NSSM e extraia `nssm.exe` em, por exemplo, `C:\Scripts\nssm.exe`.
2. Instale o serviço:
   ```powershell
   C:\Scripts\nssm.exe install AgenteSenhaCIT
   ```
3. Na janela que abrir:
   - **Path**: `C:\Windows\System32\WindowsPowerShell\v1.0\powershell.exe`
   - **Arguments**: `-ExecutionPolicy Bypass -File "C:\Scripts\Agente-Senha\agente_troca_senha.ps1"`
   - Na aba **Log on**, configure para rodar como uma conta com a permissão
     delegada do passo 3 (ou "Local System" se você delegou a permissão
     para o computador).
4. Inicie o serviço:
   ```powershell
   Start-Service AgenteSenhaCIT
   ```
5. Confirme que está rodando:
   ```powershell
   Get-Service AgenteSenhaCIT
   ```

O serviço agora inicia automaticamente com o Windows e reinicia sozinho se
cair.

## 9. Configure no CIT

Na aba **Config. LDAP/AD**, seção "Método de Troca de Senha":

- ☑️ **Usar agente Windows para trocar senha**
- **URL do Agente**: `http://IP-DO-AGENTE:8443`
- **Token do Agente**: o mesmo token gerado no passo 4
- Clique em **"Testar Agente"**

A partir daí, tanto a redefinição manual (Config. LDAP/AD) quanto o
autoatendimento (`/selfpassword`) passam a usar o agente para trocar a
senha.

## Segurança - pontos de atenção

- O tráfego entre o CIT e o agente é **HTTP simples** por padrão (não
  HTTPS). Como o firewall já restringe a origem a um único IP (o do
  servidor do CIT), isso reduz bastante a exposição, mas se quiser
  criptografar esse tráfego também, é possível configurar HTTPS no
  `HttpListener` com um certificado (`netsh http add sslcert`) - avise se
  quiser ajuda com esse passo extra.
- Guarde o token do agente com o mesmo cuidado que uma senha - qualquer um
  que o tenha pode pedir troca de senha de qualquer usuário nas OUs
  delegadas.
- O arquivo `agente_senha.log` registra toda tentativa (sucesso, falha,
  token inválido) - vale revisar periodicamente.
