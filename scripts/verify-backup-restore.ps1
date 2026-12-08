# Script de verificación de restauración sobre BD temporal y carpeta temporal (Windows / Laragon)
# Uso: .\scripts\verify-backup-restore.ps1 [-ZipPath "ruta\al\backup.zip"]
param(
    [string]$ZipPath = ""
)

$ErrorActionPreference = "Stop"
$ProjectRoot = Split-Path -Parent $PSScriptRoot
Set-Location $ProjectRoot

if ([string]::IsNullOrWhiteSpace($ZipPath)) {
    Write-Host "[CODEXAL] Generando respaldo completo y verificando restauración en entorno temporal..." -ForegroundColor Cyan
    php artisan codexal:backup-run
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    php artisan codexal:backup-verify-restore
    exit $LASTEXITCODE
} else {
    Write-Host "[CODEXAL] Verificando restauración del archivo especificado en entorno temporal..." -ForegroundColor Cyan
    php artisan codexal:backup-verify-restore $ZipPath
    exit $LASTEXITCODE
}
