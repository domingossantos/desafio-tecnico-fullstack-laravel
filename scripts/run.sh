#!/bin/sh
# Uso: ./scripts/run.sh [comando]
#   (sem comando)  testes -> derruba o container de teste -> sobe banco + app + worker
#   test           só roda os testes e remove o container
#   down           para a aplicação (mantém os dados do banco)
#   reset          para a aplicação e APAGA os dados do banco
set -eu
cd "$(dirname "$0")/.."

command -v docker >/dev/null 2>&1 || { echo "Docker não encontrado. Instale o Docker e tente de novo."; exit 1; }
docker info >/dev/null 2>&1 || { echo "O Docker está instalado mas não está rodando. Inicie o Docker Desktop/daemon."; exit 1; }

run_tests() {
  echo "==> Construindo a imagem (instala as dependências)"
  docker compose --profile test build
  echo "==> Rodando os testes em um container isolado"
  if ! docker compose --profile test run --rm test; then
    docker compose --profile test down --remove-orphans >/dev/null 2>&1 || true
    echo "Os testes falharam. A aplicação NÃO foi iniciada."
    exit 1
  fi
  echo "==> Testes OK. Derrubando o container de teste"
  docker compose --profile test down --remove-orphans
}

start_app() {
  echo "==> Subindo banco, aplicação e worker"
  docker compose up -d --build --wait
  echo
  echo "Aplicação:  http://localhost:8000"
  echo "Login demo: ana@example.com / password   (ou bruno@example.com)"
  echo "Logs:       docker compose logs -f app worker"
}

case "${1:-up}" in
  up)    run_tests; start_app ;;
  test)  run_tests ;;
  down)  docker compose --profile test down --remove-orphans ;;
  reset) docker compose --profile test down --remove-orphans -v ;;
  *)     echo "Comando desconhecido: $1 (use: up | test | down | reset)"; exit 1 ;;
esac
