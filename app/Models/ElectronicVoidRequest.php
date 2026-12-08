<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ElectronicVoidType;
use App\Exceptions\ElectronicInvoicingException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated SUNAT void request differentiating Factura Comunicación de Baja (RA) vs Boleta Resumen Diario (RC).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $invoice_id
 * @property ElectronicVoidType $void_type
 * @property string $batch_code
 * @property string $reason
 * @property string $status
 * @property string|null $sunat_ticket
 * @property string|null $sunat_response_code
 * @property string|null $sunat_response_description
 * @property string|null $xml_path
 * @property string|null $cdr_path
 * @property int $requested_by
 * @property CarbonInterface $requested_at
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Invoice $invoice
 * @property-read User $requester
 */
#[Fillable([
    'branch_id',
    'invoice_id',
    'void_type',
    'batch_code',
    'reason',
    'status',
    'sunat_ticket',
    'sunat_response_code',
    'sunat_response_description',
    'xml_path',
    'cdr_path',
    'requested_by',
    'requested_at',
    'resolved_at',
])]
class ElectronicVoidRequest extends BranchScopedModel
{
    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw ElectronicInvoicingException::immutableLegalRecord('electronic_void_requests');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'void_type' => ElectronicVoidType::class,
            'requested_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
