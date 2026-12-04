<#
.SYNOPSIS
    Executa a bateria completa de verificações e testes do Sistema SGHA.
.DESCRIPTION
    1. Valida sintaxe PHP (php -l) em todos os arquivos do projeto (exceto vendor/).
    2. Valida sintaxe JavaScript (node --check) em todos os arquivos em assets/js/.
    3. Executa os testes PHP de Controller, Modais e Buscas Dinâmicas AJAX (scripts/testes-sistema.php).
    4. Executa os testes JavaScript em Node.js (scripts/testes-js.js).
    5. Opcionalmente executa o benchmark de consultas MySQL com o parâmetro -Benchmark.
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\testar.ps1
    powershell -ExecutionPolicy Bypass -File .\scripts\testar.ps1 -Benchmark
#>
param(
    [switch]$Benchmark
)

$ErrorActionPreference = "Stop"
$RootDir = Split-Path -Parent $PSScriptRoot
Set-Location $RootDir

# Resolve executável do PHP (PATH ou instalação padrão do XAMPP)
$PhpBin = (Get-Command php -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)
if (-not $PhpBin -and (Test-Path "C:\xampp\php\php.exe")) {
    $PhpBin = "C:\xampp\php\php.exe"
}
if (-not $PhpBin) {
    Write-Error "PHP não encontrado no PATH nem em C:\xampp\php\php.exe."
    exit 1
}

$NodeBin = (Get-Command node -ErrorAction SilentlyContinue | Select-Object -ExpandProperty Source -First 1)

Write-Host "============================================================" -ForegroundColor Cyan
Write-Host "  VALIDACAO COMPLETA - SISTEMA SGHA" -ForegroundColor Cyan
Write-Host "  PHP : $PhpBin" -ForegroundColor DarkGray
Write-Host "  Node: $(if ($NodeBin) { $NodeBin } else { 'não encontrado' })" -ForegroundColor DarkGray
Write-Host "============================================================" -ForegroundColor Cyan

# 1. Lint PHP
Write-Host "`n[1/4] Verificando sintaxe PHP..." -ForegroundColor Yellow
$phpArquivos = Get-ChildItem -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '\\vendor\\|\\node_modules\\' }
$phpErros = 0
foreach ($arq in $phpArquivos) {
    $out = & $PhpBin -l $arq.FullName 2>&1
    if ($LASTEXITCODE -ne 0) {
        Write-Host "  [ERRO] $($arq.FullName): $out" -ForegroundColor Red
        $phpErros++
    }
}
if ($phpErros -gt 0) {
    Write-Error "$phpErros arquivo(s) PHP com erro de sintaxe."
    exit 1
}
Write-Host "  [OK] $($phpArquivos.Count) arquivo(s) PHP sem erros de sintaxe." -ForegroundColor Green

# 2. Sintaxe JS
Write-Host "`n[2/4] Verificando sintaxe JavaScript..." -ForegroundColor Yellow
if ($NodeBin) {
    $jsArquivos = Get-ChildItem -Path "assets\js" -Filter *.js
    $jsErros = 0
    foreach ($arq in $jsArquivos) {
        $out = & $NodeBin --check $arq.FullName 2>&1
        if ($LASTEXITCODE -ne 0) {
            Write-Host "  [ERRO] $($arq.FullName): $out" -ForegroundColor Red
            $jsErros++
        }
    }
    if ($jsErros -gt 0) {
        Write-Error "$jsErros arquivo(s) JS com erro de sintaxe."
        exit 1
    }
    Write-Host "  [OK] $($jsArquivos.Count) arquivo(s) JS sem erros de sintaxe." -ForegroundColor Green
} else {
    Write-Host "  [AVISO] Node.js nao encontrado - etapa JS ignorada." -ForegroundColor DarkYellow
}

# 3. Testes PHP + AJAX em tempo real
Write-Host "`n[3/4] Executando testes PHP e buscas dinâmicas em tempo real..." -ForegroundColor Yellow
& $PhpBin "scripts\testes-sistema.php"
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

# 4. Testes JS
Write-Host "`n[4/4] Executando testes unitários JavaScript..." -ForegroundColor Yellow
if ($NodeBin) {
    & $NodeBin "scripts\testes-js.js"
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
}

# 5. Benchmark opcional
if ($Benchmark) {
    Write-Host "`n[EXTRA] Executando benchmark MySQL..." -ForegroundColor Yellow
    & $PhpBin "scripts\benchmark-db.php"
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
}

Write-Host "`nTudo validado com sucesso no Sistema SGHA!" -ForegroundColor Green
