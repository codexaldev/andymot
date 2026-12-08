# Guía de Respaldos Completos, Resguardo de `.env` / `APP_KEY` y Recuperación (R-CONT-01)

Esta guía define el procedimiento operativo estándar para proteger la continuidad de cada instalación independiente de **CODEXAL** (tanto en producción VPS con **MySQL 8.4 LTS** como en staging/testing Hostinger con **MariaDB 10.11+ LTS**).

## 1. Qué contiene cada respaldo automático diario

El comando `php artisan codexal:backup-run` genera un archivo ZIP íntegro en el disco privado `backups` (`storage/app/backups/codexal/`) con:

1. **Base de datos completa (`db-dumps/*.sql`):** volcado transaccional (`--single-transaction`, UTF-8 `utf8mb4`) mediante `spatie/db-dumper`, compatible con `mysqldump` (MySQL 8.4 LTS) y `mariadb-dump` (MariaDB 10.11+ LTS).
2. **Archivos privados (`files/private/...`):** fotos de inspección de recepción (`storage/app/private/branch-*/service-orders/*`) y documentos internos, excluyendo temporales de staging CSV.
3. **Activos corporativos (`files/public/...`):** logo institucional de `storage/app/public/company/`.
4. **Manifiesto de integridad (`manifest.json`):** versión de motor de BD, conteos y huellas **SHA-256** de cada archivo respaldado.

> **Importante de seguridad (`R-SEC-02`):** El archivo `.env` **NUNCA** se empaqueta dentro del ZIP de respaldo para evitar fugas de contraseñas, llaves de API o `APP_KEY` si el repositorio de backups fuera comprometido.

## 2. Programación automática (Scheduler diario)

El planificador en `routes/console.php` ejecuta diariamente (hora `America/Lima`):

- **02:00:** `php artisan codexal:backup-run` (respaldo completo).
- **02:30:** `php artisan codexal:backup-clean` (retención por `BACKUP_RETENTION_DAYS` y `BACKUP_MAX_FILES`, conservando siempre al menos el último respaldo).

En servidor Linux (VPS / Hostinger), asegurar el cron del sistema cada minuto:

```cron
* * * * * cd /ruta/del/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

## 3. Custodia obligatoria de `.env` y `APP_KEY`

Sin el `APP_KEY` original **no es posible descifrar** secretos cifrados en base de datos (por ejemplo, secretos 2FA de Fortify, códigos de recuperación o credenciales PSE/SUNAT encriptadas).

### Reglas de resguardo:

1. Guardar una copia cifrada del archivo `.env` completo (o al menos `APP_KEY`, credenciales de BD y tokens de integración) en **un gestor de contraseñas corporativo** (Bitwarden, 1Password o KeePassXC con archivo `.kdbx` protegido por frase maestra).
2. Mantener una **segunda copia física/offline cifrada** (USB cifrada o bóveda en la nube separada del VPS) fuera del servidor donde corre la aplicación.
3. **Nunca** subir `.env` a Git, **nunca** enviarlo por WhatsApp/correo sin cifrar y **nunca** almacenarlo dentro de `public/` ni dentro del ZIP de backups.
4. Si por emergencia se pierde el acceso 2FA del Administrador General tras una restauración, usar el comando de rescate oficial:
    ```bash
    php artisan admin:reset-2fa {correo_admin}
    ```

## 4. Copias externas (Regla 3-2-1)

Además del disco local `storage/app/backups`:

- Configurar sincronización diaria hacia almacenamiento externo (S3 compatible, Backblaze B2, Google Drive cifrado o segundo servidor) vía `rclone` o disco `s3` en `config/filesystems.php` (`BACKUP_DISK=s3`).

## 5. Verificación periódica de restauración (sin tocar producción)

Al menos una vez al mes (y antes de cualquier migración mayor), ejecutar la prueba automatizada sobre una base de datos temporal y carpeta temporal:

- **Windows / Laragon:**
    ```powershell
    .\scripts\verify-backup-restore.ps1
    ```
- **Linux VPS / Hostinger:**
    ```bash
    ./scripts/verify-backup-restore.sh
    ```
- **Manualmente para un ZIP específico:**
    ```bash
    php artisan codexal:backup-verify-restore /ruta/al/backup.zip
    ```

El comando valida todos los hashes **SHA-256** del manifiesto, crea una BD temporal aislada (`*_restore_test_*`), importa el SQL completo, comprueba tablas y migraciones restauradas, verifica los archivos privados extraídos y elimina automáticamente la BD y carpeta temporal al finalizar.

## 6. Procedimiento de Recuperación ante Desastres (DR)

1. Provisionar servidor limpio con PHP 8.3+, MySQL 8.4 LTS (o MariaDB 10.11+ LTS) y el código base de la versión desplegada.
2. Restaurar el archivo `.env` desde la bóveda cifrada (verificando que `APP_KEY` coincida exactamente con el original).
3. Descomprimir el último ZIP verificado en una carpeta temporal:
    ```bash
    unzip backup-YYYYMMDD-HHMMSS.zip -d /tmp/codexal-restore
    ```
4. Crear la base de datos vacía (`utf8mb4_unicode_ci`) e importar el volcado:
    ```bash
    mysql -u USUARIO -p NOMBRE_BD < /tmp/codexal-restore/db-dumps/*.sql
    ```
5. Restaurar los archivos privados y públicos preservando permisos:
    ```bash
    rsync -a /tmp/codexal-restore/files/private/ storage/app/private/
    rsync -a /tmp/codexal-restore/files/public/ storage/app/public/
    ```
6. Regenerar enlaces y cachés de Laravel:
    ```bash
    php artisan storage:link
    php artisan optimize:clear
    php artisan inventory:reconcile
    ```
7. Verificar inicio de sesión, historial de órdenes con fotos privadas, saldo de caja e integridad del Kardex antes de reabrir el acceso al taller.
