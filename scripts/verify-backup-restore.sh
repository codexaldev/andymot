#!/usr/bin/env bash
# Script de verificación de restauración sobre BD temporal y carpeta temporal (Linux VPS / Hostinger)
# Uso: ./scripts/verify-backup-restore.sh [ruta/al/backup.zip]
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PROJECT_ROOT"

if [[ $# -eq 0 ]]; then
  echo "[CODEXAL] Generando respaldo completo y verificando restauración en entorno temporal..."
  php artisan codexal:backup-run
  php artisan codexal:backup-verify-restore
else
  echo "[CODEXAL] Verificando restauración del archivo especificado en entorno temporal..."
  php artisan codexal:backup-verify-restore "$1"
fi
