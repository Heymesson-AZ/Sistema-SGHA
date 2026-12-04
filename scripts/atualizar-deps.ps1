<#
.SYNOPSIS
    Audita e atualiza as bibliotecas Composer do Sistema SGHA com segurança.
.DESCRIPTION
    Por padrão, executa em modo diagnóstico (lista pacotes desatualizados e roda
    auditoria de segurança). Use o parâmetro -Aplicar para efetivamente atualizar
    as dependências dentro das restrições do composer.json e rodar a suíte de
    testes automaticamente após a atualização.
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1
    powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1 -Aplicar
#>
param(
    [switch]$Aplicar
)

$ErrorActionPreference = "Stop"
$RootDir = Split-Path -Parent $PSScriptRoot
Set-Location $RootDir

$ComposerBin = (Get-Command composer -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)
if (-not $ComposerBin) {
    Write-Host "Composer não encontrado no PATH." -ForegroundColor Red
    Write-Host "Instale em https://getcomposer.org/ ou execute via Docker:" -ForegroundColor Yellow
    Write-Host "  docker compose exec app composer outdated --direct" -ForegroundColor Gray
    Write-Host "  docker compose exec app composer update --no-interaction" -ForegroundColor Gray
    exit 1
}

Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  GERENCIAMENTO DE DEPENDENCIAS - SISTEMA SGHA" -ForegroundColor Cyan
Write-Host "============================================================" -ForegroundColor Cyan

Write-Host "`n[1/3] Validando composer.json..." -ForegroundColor Yellow
& $ComposerBin validate --no-check-publish

Write-Host "`n[2/3] Verificando pacotes desatualizados (diretos)..." -ForegroundColor Yellow
& $ComposerBin outdated --direct

Write-Host "`n[3/3] Executando auditoria de segurança (composer audit)..." -ForegroundColor Yellow
& $ComposerBin audit

if ($Aplicar) {
    Write-Host "`n[APLICAR] Atualizando dependências e otimizando autoloader..." -ForegroundColor Cyan
    & $ComposerBin update --with-all-dependencies --optimize-autoloader --no-interaction
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }

    Write-Host "`n[VALIDAÇÃO] Executando suíte de testes pós-atualização..." -ForegroundColor Cyan
    & powershell -ExecutionPolicy Bypass -File "$PSScriptRoot\testar.ps1"
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
    Write-Host "`nBibliotecas atualizadas e validadas com sucesso!" -ForegroundColor Green
} else {
    Write-Host "`nModo diagnóstico concluído. Para aplicar a atualização, execute:" -ForegroundColor Green
    Write-Host "  powershell -ExecutionPolicy Bypass -File .\scripts\atualizar-deps.ps1 -Aplicar" -ForegroundColor White
}
