#!/bin/sh
set -eu

environment_file=/var/www/html/storage/app/private/docker.env

# A chave é compartilhada entre os processos e permanece no volume após reinicializações.
if [ ! -s "$environment_file" ]; then
    umask 077
    key="${DOCKER_APP_KEY:-}"

    if [ -z "$key" ]; then
        key="$(php artisan key:generate --show --no-interaction)"
    fi

    printf 'APP_KEY=%s\n' "$key" > "${environment_file}.tmp"
    mv "${environment_file}.tmp" "$environment_file"
fi

php artisan migrate --force --seed --no-interaction
