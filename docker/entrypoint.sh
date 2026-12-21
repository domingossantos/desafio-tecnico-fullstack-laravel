#!/bin/sh
# Prepara o ambiente conforme o papel do container.
#   web    -> espera o banco, migra, popula (seeders) e sobe o servidor
#   worker -> processa a fila (Laravel Horizon, painel em /horizon)
#   scheduler -> agendador (horizon:snapshot, métricas do painel)
#   outro  -> executa o comando recebido (ex.: php artisan test)
set -e

case "$1" in
  web)
    echo "Aguardando o banco de dados..."
    until php artisan migrate --force >/dev/null 2>&1; do
      sleep 2
    done
    php artisan migrate --force
    php artisan db:seed --force
    php artisan horizon:publish
    exec php artisan serve --host=0.0.0.0 --port=8000
    ;;
  worker)
    exec php artisan horizon
    ;;
  scheduler)
    exec php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
