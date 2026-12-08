<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BoletaDispatchMode;
use App\Enums\ElectronicEnvironment;
use App\Enums\ElectronicProviderType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Global electronic invoicing configuration with encrypted credentials/secrets (R-ARCH-02 / R-SEC-02).
 *
 * @property int $id
 * @property ElectronicProviderType $provider
 * @property ElectronicEnvironment $environment
 * @property bool $is_enabled
 * @property BoletaDispatchMode $boleta_dispatch_mode
 * @property int $void_deadline_days
 * @property string|null $pse_endpoint_url
 * @property string|null $pse_token_encrypted
 * @property string|null $sunat_sol_user_encrypted
 * @property string|null $sunat_sol_password_encrypted
 * @property string|null $certificate_path
 * @property string|null $certificate_password_encrypted
 * @property string|null $certificate_subject
 * @property CarbonInterface|null $certificate_expires_at
 * @property int $certificate_alert_days
 * @property CarbonInterface|null $last_connection_tested_at
 * @property string|null $last_connection_status
 * @property string|null $last_connection_message
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'provider',
    'environment',
    'is_enabled',
    'boleta_dispatch_mode',
    'void_deadline_days',
    'pse_endpoint_url',
    'pse_token_encrypted',
    'sunat_sol_user_encrypted',
    'sunat_sol_password_encrypted',
    'certificate_path',
    'certificate_password_encrypted',
    'certificate_subject',
    'certificate_expires_at',
    'certificate_alert_days',
    'last_connection_tested_at',
    'last_connection_status',
    'last_connection_message',
])]
class ElectronicInvoicingSetting extends Model
{
    /** @var list<string> */
    protected $hidden = [
        'pse_token_encrypted',
        'sunat_sol_user_encrypted',
        'sunat_sol_password_encrypted',
        'certificate_password_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ElectronicProviderType::class,
            'environment' => ElectronicEnvironment::class,
            'is_enabled' => 'boolean',
            'boleta_dispatch_mode' => BoletaDispatchMode::class,
            'void_deadline_days' => 'integer',
            'certificate_expires_at' => 'datetime',
            'certificate_alert_days' => 'integer',
            'last_connection_tested_at' => 'datetime',
        ];
    }
}
