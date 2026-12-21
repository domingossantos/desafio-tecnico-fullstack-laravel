<#
Uso: .\scripts\run.ps1 [comando]
  (sem comando)  testes -> derruba o container de teste -> sobe banco + app + worker
  test           só roda os testes e remove o container
  down           para a aplicação (mantém os dados do banco)
  reset          para a aplicação e APAGA os dados do banco
#>
param([ValidateSet('up', 'test', 'down', 'reset')][string]$Command = 'up')

$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Write-Error 'Docker não encontrado. Instale o Docker e tente de novo.'
}
$previous = $ErrorActionPreference
$ErrorActionPreference = "Continue"
docker info *> $null
$dockerUp = ($LASTEXITCODE -eq 0)
$ErrorActionPreference = $previous
if (-not $dockerUp) {
    Write-Error 'O Docker está instalado mas não está rodando. Inicie o Docker Desktop.'
}

function Invoke-Compose {
    # O docker escreve progresso no stderr; só o código de saída indica erro.
    $previous = $ErrorActionPreference
    $ErrorActionPreference = "Continue"
    try {
        docker compose @args | Out-Host
        return $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
    }
}

function Invoke-Tests {
    Write-Host '==> Construindo a imagem (instala as dependências)'
    if ((Invoke-Compose --profile test build) -ne 0) { throw 'Falha ao construir a imagem.' }

    Write-Host '==> Rodando os testes em um container isolado'
    $code = Invoke-Compose --profile test run --rm test
    if ($code -ne 0) {
        Invoke-Compose --profile test down --remove-orphans *> $null
        throw 'Os testes falharam. A aplicação NÃO foi iniciada.'
    }

    Write-Host '==> Testes OK. Derrubando o container de teste'
    Invoke-Compose --profile test down --remove-orphans | Out-Null
}

function Start-App {
    Write-Host '==> Subindo banco, aplicação e worker'
    if ((Invoke-Compose up -d --build --wait) -ne 0) { throw 'Falha ao subir a aplicação.' }
    Write-Host ''
    Write-Host 'Aplicação:  http://localhost:8000'
    Write-Host 'Login demo: ana@example.com / password   (ou bruno@example.com)'
    Write-Host 'Logs:       docker compose logs -f app worker'
}

switch ($Command) {
    'up'    { Invoke-Tests; Start-App }
    'test'  { Invoke-Tests }
    'down'  { Invoke-Compose --profile test down --remove-orphans | Out-Null }
    'reset' { Invoke-Compose --profile test down --remove-orphans -v | Out-Null }
}
