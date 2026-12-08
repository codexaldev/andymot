<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Enums\BoletaDispatchMode;
use App\Enums\ElectronicEnvironment;
use App\Enums\ElectronicProviderType;
use App\Models\ElectronicInvoicingSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Manages global electronic invoicing configuration with encrypted secrets & X.509 expiry alerts (R-SEC-02).
 */
final readonly class ElectronicInvoicingSettingsService
{
    private const string CERTIFICATE_DIR = 'electronic-invoicing/certificates';

    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    public function getSetting(): ElectronicInvoicingSetting
    {
        $existing = ElectronicInvoicingSetting::query()->first();

        if ($existing instanceof ElectronicInvoicingSetting) {
            return $existing;
        }

        return ElectronicInvoicingSetting::query()->create([
            'provider' => ElectronicProviderType::Fake,
            'environment' => ElectronicEnvironment::Beta,
            'is_enabled' => false,
            'boleta_dispatch_mode' => BoletaDispatchMode::Individual,
            'void_deadline_days' => 7,
            'certificate_alert_days' => 30,
        ]);
    }

    /**
     * Returns UI-safe configuration payload strictly masking all encrypted credentials (R-SEC-02).
     *
     * @return array{
     *     provider: string,
     *     environment: string,
     *     is_enabled: bool,
     *     boleta_dispatch_mode: string,
     *     void_deadline_days: int,
     *     pse_endpoint_url: string,
     *     has_pse_token: bool,
     *     has_sunat_sol_user: bool,
     *     has_sunat_sol_password: bool,
     *     has_certificate: bool,
     *     has_certificate_password: bool,
     *     certificate_subject: ?string,
     *     certificate_expires_at: ?string,
     *     certificate_alert_days: int,
     *     certificate_alert: array{level: string, days_remaining: ?int, message: ?string},
     *     last_connection_tested_at: ?string,
     *     last_connection_status: ?string,
     *     last_connection_message: ?string
     * }
     */
    public function formatForUi(ElectronicInvoicingSetting $setting): array
    {
        $timezone = (string) config('app.timezone', 'America/Lima');

        return [
            'provider' => $setting->provider->value,
            'environment' => $setting->environment->value,
            'is_enabled' => $setting->is_enabled,
            'boleta_dispatch_mode' => $setting->boleta_dispatch_mode->value,
            'void_deadline_days' => $setting->void_deadline_days,
            'pse_endpoint_url' => $setting->pse_endpoint_url ?? '',
            'has_pse_token' => $setting->pse_token_encrypted !== null && $setting->pse_token_encrypted !== '',
            'has_sunat_sol_user' => $setting->sunat_sol_user_encrypted !== null && $setting->sunat_sol_user_encrypted !== '',
            'has_sunat_sol_password' => $setting->sunat_sol_password_encrypted !== null && $setting->sunat_sol_password_encrypted !== '',
            'has_certificate' => $setting->certificate_path !== null && Storage::disk('local')->exists($setting->certificate_path),
            'has_certificate_password' => $setting->certificate_password_encrypted !== null && $setting->certificate_password_encrypted !== '',
            'certificate_subject' => $setting->certificate_subject,
            'certificate_expires_at' => $setting->certificate_expires_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'certificate_alert_days' => $setting->certificate_alert_days,
            'certificate_alert' => $this->evaluateCertificateAlert($setting),
            'last_connection_tested_at' => $setting->last_connection_tested_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'last_connection_status' => $setting->last_connection_status,
            'last_connection_message' => $setting->last_connection_message,
        ];
    }

    /**
     * @return array{level: string, days_remaining: ?int, message: ?string}
     */
    public function evaluateCertificateAlert(ElectronicInvoicingSetting $setting): array
    {
        if ($setting->certificate_expires_at === null) {
            return [
                'level' => 'none',
                'days_remaining' => null,
                'message' => null,
            ];
        }

        $now = CarbonImmutable::now();
        $expiresAt = CarbonImmutable::parse($setting->certificate_expires_at);
        $daysRemaining = (int) $now->diffInDays($expiresAt, false);

        if ($daysRemaining < 0) {
            return [
                'level' => 'expired',
                'days_remaining' => $daysRemaining,
                'message' => sprintf('El certificado digital venció hace %d día(s). Renuévalo de inmediato para evitar rechazos SUNAT.', abs($daysRemaining)),
            ];
        }

        if ($daysRemaining <= $setting->certificate_alert_days) {
            return [
                'level' => 'expiring_soon',
                'days_remaining' => $daysRemaining,
                'message' => sprintf('El certificado digital vence en %d día(s). Programa su renovación.', $daysRemaining),
            ];
        }

        return [
            'level' => 'ok',
            'days_remaining' => $daysRemaining,
            'message' => sprintf('Certificado digital vigente (%d días restantes).', $daysRemaining),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        User $actor,
        array $data,
        ?UploadedFile $certificateFile = null,
    ): ElectronicInvoicingSetting {
        $setting = $this->getSetting();

        return DB::transaction(function () use ($actor, $setting, $data, $certificateFile): ElectronicInvoicingSetting {
            $setting->provider = ElectronicProviderType::from((string) $data['provider']);
            $setting->environment = ElectronicEnvironment::from((string) $data['environment']);
            $setting->is_enabled = (bool) ($data['is_enabled'] ?? false);
            $setting->boleta_dispatch_mode = BoletaDispatchMode::from((string) $data['boleta_dispatch_mode']);
            $setting->void_deadline_days = max(1, min(30, (int) ($data['void_deadline_days'] ?? 7)));
            $setting->certificate_alert_days = max(1, min(365, (int) ($data['certificate_alert_days'] ?? 30)));
            $setting->pse_endpoint_url = isset($data['pse_endpoint_url']) && is_string($data['pse_endpoint_url']) && trim($data['pse_endpoint_url']) !== ''
                ? rtrim(trim($data['pse_endpoint_url']), '/')
                : null;

            if (isset($data['pse_token']) && is_string($data['pse_token']) && trim($data['pse_token']) !== '') {
                $setting->pse_token_encrypted = Crypt::encryptString(trim($data['pse_token']));
            }

            if (isset($data['sunat_sol_user']) && is_string($data['sunat_sol_user']) && trim($data['sunat_sol_user']) !== '') {
                $setting->sunat_sol_user_encrypted = Crypt::encryptString(trim($data['sunat_sol_user']));
            }

            if (isset($data['sunat_sol_password']) && is_string($data['sunat_sol_password']) && trim($data['sunat_sol_password']) !== '') {
                $setting->sunat_sol_password_encrypted = Crypt::encryptString(trim($data['sunat_sol_password']));
            }

            $certPasswordPlain = null;
            if (isset($data['certificate_password']) && is_string($data['certificate_password']) && trim($data['certificate_password']) !== '') {
                $certPasswordPlain = trim($data['certificate_password']);
                $setting->certificate_password_encrypted = Crypt::encryptString($certPasswordPlain);
            } elseif ($setting->certificate_password_encrypted !== null) {
                $certPasswordPlain = $this->decryptOrNull($setting->certificate_password_encrypted);
            }

            if ($certificateFile instanceof UploadedFile) {
                $certBytes = file_get_contents($certificateFile->getRealPath() ?: '');
                if ($certBytes === false || $certBytes === '') {
                    throw ValidationException::withMessages([
                        'certificate_file' => 'El archivo del certificado digital está vacío o no pudo leerse.',
                    ]);
                }

                $parsedMeta = $this->extractCertificateMetadata($certBytes, $certPasswordPlain);
                $ext = strtolower($certificateFile->getClientOriginalExtension() ?: 'pem');
                $safeExt = in_array($ext, ['pem', 'crt', 'cer', 'pfx', 'p12'], true) ? $ext : 'pem';
                $newPath = self::CERTIFICATE_DIR.'/cert-'.Str::uuid()->toString().'.'.$safeExt;

                Storage::disk('local')->put($newPath, $certBytes);
                $setting->certificate_path = $newPath;

                if ($parsedMeta['subject'] !== null) {
                    $setting->certificate_subject = $parsedMeta['subject'];
                }
                if ($parsedMeta['expires_at'] !== null) {
                    $setting->certificate_expires_at = $parsedMeta['expires_at'];
                }
            } elseif (isset($data['certificate_expires_at']) && is_string($data['certificate_expires_at']) && trim($data['certificate_expires_at']) !== '') {
                $setting->certificate_expires_at = CarbonImmutable::parse($data['certificate_expires_at']);
            }

            $setting->save();

            // Strictly audit only non-secret operational settings (R-SEC-02).
            $this->auditLogger->log(
                logName: 'electronic_invoicing',
                event: 'electronic_settings_updated',
                description: sprintf(
                    'Configuración de facturación electrónica actualizada (proveedor: %s, entorno: %s, activo: %s).',
                    $setting->provider->value,
                    $setting->environment->value,
                    $setting->is_enabled ? 'sí' : 'no',
                ),
                subject: $setting,
                causer: $actor,
                properties: [
                    'provider' => $setting->provider->value,
                    'environment' => $setting->environment->value,
                    'is_enabled' => $setting->is_enabled,
                    'boleta_dispatch_mode' => $setting->boleta_dispatch_mode->value,
                    'void_deadline_days' => $setting->void_deadline_days,
                    'certificate_updated' => $certificateFile instanceof UploadedFile,
                    'certificate_expires_at' => $setting->certificate_expires_at?->toIso8601String(),
                ],
            );

            return $setting->refresh();
        });
    }

    public function decryptPseToken(ElectronicInvoicingSetting $setting): ?string
    {
        return $this->decryptOrNull($setting->pse_token_encrypted);
    }

    public function decryptSolUser(ElectronicInvoicingSetting $setting): ?string
    {
        return $this->decryptOrNull($setting->sunat_sol_user_encrypted);
    }

    public function decryptSolPassword(ElectronicInvoicingSetting $setting): ?string
    {
        return $this->decryptOrNull($setting->sunat_sol_password_encrypted);
    }

    public function decryptCertificatePassword(ElectronicInvoicingSetting $setting): ?string
    {
        return $this->decryptOrNull($setting->certificate_password_encrypted);
    }

    private function decryptOrNull(?string $cipherText): ?string
    {
        if ($cipherText === null || $cipherText === '') {
            return null;
        }

        try {
            return Crypt::decryptString($cipherText);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extracts X.509 subject and validTo expiry date from PEM or PKCS#12 (.pfx/.p12) certificates.
     *
     * @return array{subject: ?string, expires_at: ?CarbonImmutable}
     */
    private function extractCertificateMetadata(string $bytes, ?string $password): array
    {
        if (! extension_loaded('openssl')) {
            return ['subject' => null, 'expires_at' => null];
        }

        $x509Pem = null;

        if (str_contains($bytes, 'BEGIN CERTIFICATE')) {
            $x509Pem = $bytes;
        } else {
            $certs = [];
            if (@openssl_pkcs12_read($bytes, $certs, $password ?? '') && is_string($certs['cert'] ?? null)) {
                $x509Pem = $certs['cert'];
            }
        }

        if ($x509Pem === null) {
            return ['subject' => null, 'expires_at' => null];
        }

        $parsed = @openssl_x509_parse($x509Pem);
        if (! is_array($parsed)) {
            return ['subject' => null, 'expires_at' => null];
        }

        $subject = is_string($parsed['name'] ?? null) ? trim($parsed['name']) : null;
        $validToTs = is_numeric($parsed['validTo_time_t'] ?? null) ? (int) $parsed['validTo_time_t'] : null;

        return [
            'subject' => $subject !== '' ? $subject : null,
            'expires_at' => $validToTs !== null ? CarbonImmutable::createFromTimestamp($validToTs) : null,
        ];
    }
}
