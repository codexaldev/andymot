<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommissionEntryType;
use App\Enums\CommissionType;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable branch-isolated mechanic commission ledger (R-BR-01 / CA-10-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property int $service_order_id
 * @property int $invoice_id
 * @property int $invoice_item_id
 * @property CommissionEntryType $entry_type
 * @property int|null $reversed_commission_id
 * @property CommissionType $commission_type
 * @property string $commission_rate_or_value
 * @property string $labor_base_amount
 * @property string $collected_ratio
 * @property string $commission_amount
 * @property CarbonInterface $occurred_at
 * @property int $created_by
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read Employee $employee
 * @property-read ServiceOrder $serviceOrder
 * @property-read Invoice $invoice
 * @property-read InvoiceItem $invoiceItem
 * @property-read MechanicCommission|null $reversedCommission
 * @property-read User $creator
 */
#[Fillable([
    'branch_id',
    'employee_id',
    'service_order_id',
    'invoice_id',
    'invoice_item_id',
    'entry_type',
    'reversed_commission_id',
    'commission_type',
    'commission_rate_or_value',
    'labor_base_amount',
    'collected_ratio',
    'commission_amount',
    'occurred_at',
    'created_by',
    'notes',
])]
class MechanicCommission extends BranchScopedModel
{
    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new DomainException('Los asientos de comisiones de mecánicos son inmutables; registre un asiento compensatorio.');
        });

        static::deleting(static function (): never {
            throw new DomainException('Los asientos de comisiones de mecánicos no se pueden eliminar.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_type' => CommissionEntryType::class,
            'commission_type' => CommissionType::class,
            'commission_rate_or_value' => 'decimal:4',
            'labor_base_amount' => 'decimal:2',
            'collected_ratio' => 'decimal:4',
            'commission_amount' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<InvoiceItem, $this>
     */
    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversedCommission(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_commission_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
