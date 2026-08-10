#!/bin/sh
set -e

cd /var/www/html

# Garante que o arquivo do banco SQLite existe (importante quando um volume
# novo e vazio é montado em /var/www/html/database)
if [ ! -f database/database.sqlite ]; then
    touch database/database.sqlite
fi

chmod -R 775 storage bootstrap/cache database

# Gera o token usado pelo script do servidor Windows para autenticar o
# envio dos dados de impressao. Fica salvo em storage/app/print_ingest_token.txt
# (persistido pelo volume app_storage - sobrevive a reinicios/rebuilds).
#
# Se a variavel de ambiente PRINT_INGEST_TOKEN estiver definida (no
# docker-compose.yml), ela sempre prevalece - assim o token fica fixo
# mesmo recriando o projeto do zero, sem precisar reconfigurar o script
# no servidor de impressao a cada vez. Sem essa variavel, o token e
# gerado aleatoriamente na primeira subida (comportamento antigo).
if [ -n "$PRINT_INGEST_TOKEN" ]; then
    printf '%s' "$PRINT_INGEST_TOKEN" > storage/app/print_ingest_token.txt
    echo "Token de ingestão de impressões definido via variável de ambiente PRINT_INGEST_TOKEN."
elif [ ! -f storage/app/print_ingest_token.txt ]; then
    php -r "echo bin2hex(random_bytes(32));" > storage/app/print_ingest_token.txt
    echo "Token de ingestão de impressões gerado em storage/app/print_ingest_token.txt"
fi

# Aplica migrations pendentes a cada subida do container
php artisan migrate --force

# Pré-configura o token/URL do agente Windows a partir de variaveis de
# ambiente, se o banco estiver vazio (projeto novo) - assim o token nao
# precisa ser redigitado na tela a cada reinstalacao (mesma logica do
# PRINT_INGEST_TOKEN acima, mas para a configuracao de LDAP/agente).
php artisan ldap:seed-agent-from-env

# Garante que o usuário admin padrão existe (idempotente)
php artisan db:seed --force

# Roda o agendador do Laravel em segundo plano (verifica e-mails a cada 5 min)
php artisan schedule:work >> storage/logs/schedule.log 2>&1 &

exec "$@"
