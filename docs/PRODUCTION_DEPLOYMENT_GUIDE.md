# Guía de Despliegue, Endurecimiento, Actualización y Rollback en Producción (CODEXAL — Andy Motors)

Esta guía documenta el despliegue independiente (`R-ARCH-01`) de **CODEXAL** en **VPS Linux (MySQL 8.4 LTS)** y **staging/testing compartido Hostinger (MariaDB 10.11+ LTS)**, cubriendo seguridad, continuidad operativa (`R-CONT-01`) y rollback controlado.

---

## 1. Requisitos del servidor

- **PHP 8.3+** con extensiones: `pdo_mysql`, `bcmath`, `gd`, `openssl`, `xml`, `curl`, `zip`, `mbstring`, `intl`.
- **Base de datos:** MySQL **8.4 LTS** (driver `mysql`) o MariaDB **10.11+ LTS** (driver `mariadb`), `utf8mb4_unicode_ci`.
- **Node.js 20+** para compilación de activos (`npm ci && npm run build`).
- **Certificado TLS/HTTPS** válido (Let's Encrypt / Nginx o Apache).

---

## 2. Instalación inicial idempotente (`app:install`)

1. Clonar el código base en `/var/www/codexal` y copiar `.env.example` a `.env`.
2. Configurar `.env` de producción (nunca subir a Git):
    - `APP_ENV=production`
    - `APP_DEBUG=false`
    - `APP_URL=https://sistema.andymotors.pe`
    - `APP_TIMEZONE=America/Lima`
    - `SESSION_DRIVER=database`
    - `SESSION_LIFETIME=120`
    - `SESSION_SECURE_COOKIE=true`
    - `QUEUE_CONNECTION=database`
    - `CACHE_STORE=database`
3. Ejecutar instalación:
    ```bash
    composer install --no-dev --optimize-autoloader
    php artisan key:generate --force
    php artisan migrate --force
    php artisan storage:link
    php artisan app:install \
      --business-name="ANDY MOTORS E.I.R.L." \
      --trade-name="Andy Motors" \
      --ruc="20601234565" \
      --tax-regime="RMT" \
      --branch-code="SUC-01" \
      --branch-name="Sede Principal" \
      --admin-email="admin@andymotors.pe" \
      --admin-password="<CONTRASEÑA_TEMPORAL_SEGURA>" \
      --no-interaction
    npm ci && npm run build
    php artisan optimize
    php artisan app:production-check --strict
    ```
4. Al primer inicio de sesión, el `general_admin` será obligado a cambiar su contraseña (`must_change_password = true`) y activar **2FA** (`EnsureTwoFactorEnabledForAdmin`).

---

## 3. Supervisor (Colas SUNAT/PSE) y Cron (Scheduler)

### Supervisor (`/etc/supervisor/conf.d/codexal-worker.conf`)

```ini
[program:codexal-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/codexal/artisan queue:work database --sleep=3 --tries=5 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/codexal/storage/logs/worker.log
stopwaitsecs=3600
```

### Cron del sistema (`crontab -e -u www-data`)

```cron
* * * * * cd /var/www/codexal && php artisan schedule:run >> /dev/null 2>&1
```

El scheduler ejecuta automáticamente:

- `02:00` — `codexal:backup-run` (BD + archivos privados/públicos + manifiesto SHA-256)
- `02:30` — `codexal:backup-clean` (retención configurada)
- Cada 15 min — `codexal:alerts-sync` (evaluación de alertas operativas, fiscales y de caja)

---

## 4. Endurecimiento Web y Cabeceras HTTP

La aplicación inyecta cabeceras defensivas vía `ApplySecurityHeaders` (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` y `Strict-Transport-Security` bajo HTTPS en producción). En Nginx/Apache se debe adicionalmente:

- Redirigir todo tráfico HTTP (80) a HTTPS (443).
- Bloquear acceso directo a archivos ocultos (`/.env`, `/.git`) y servir únicamente `public/` como `DocumentRoot`.

---

## 5. Respaldo, Rescate 2FA y Verificación

- **Custodia de `.env` y `APP_KEY`:** Ver [BACKUP_AND_RECOVERY_GUIDE.md](BACKUP_AND_RECOVERY_GUIDE.md).
- **Prueba mensual de restauración:** `./scripts/verify-backup-restore.sh` (o `php artisan codexal:backup-verify-restore`).
- **Rescate de emergencia 2FA:** `php artisan admin:reset-2fa admin@andymotors.pe --reason="Cambio de equipo"`.

---

## 6. Actualización sin pérdida de datos y Rollback

### Actualización

```bash
php artisan codexal:backup-run
php artisan down --retry=60
git fetch --all --tags
git checkout <TAG_RELEASE>
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan optimize:clear && php artisan optimize
php artisan queue:restart
php artisan inventory:reconcile
php artisan app:production-check --strict
php artisan up
```

### Rollback

1. Activar mantenimiento: `php artisan down`.
2. Si hubo migración fallida en el release actual, revertir el último lote: `php artisan migrate:rollback --step=1 --force` (o restaurar el respaldo ZIP previo creado antes del despliegue según `BACKUP_AND_RECOVERY_GUIDE.md`).
3. Volver al tag Git anterior (`git checkout <TAG_ANTERIOR>`), reconstruir dependencias/activos (`composer install --no-dev`, `npm run build`), ejecutar `php artisan optimize:clear && php artisan optimize && php artisan queue:restart` y levantar con `php artisan up`.
