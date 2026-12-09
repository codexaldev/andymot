<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Enums\AlertCategory;
use App\Enums\AlertSeverity;
use App\Enums\AlertStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ReminderStatus;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockReservationStatus;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Models\ServiceReminder;
use App\Models\StockReservation;
use App\Models\SystemAlert;
use App\Models\User;
use App\Services\Billing\InvoiceBalanceService;
use App\Services\CompanySettingsService;
use App\Services\ElectronicInvoicing\ElectronicInvoicingSettingsService;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Evaluates, persists, and caches branch-isolated operational/fiscal alerts (R-BR-01 / R-BR-03 / R-TECH-05 / CA-10-02).
 */
final readonly class SystemAlertService
{
    public function __construct(
        private CompanySettingsService $companySettingsService,
        private ElectronicInvoicingSettingsService $electronicSettingsService,
        private InvoiceBalanceService $balanceService,
        private DecimalCalculator $calculator,
    ) {}

    public function cacheKeyForBranch(int $branchId): string
    {
        return "branch:{$branchId}:alerts:bell";
    }

    public function forgetBranchCache(int $branchId): void
    {
        Cache::forget($this->cacheKeyForBranch($branchId));
    }

    /**
     * Returns branch-scoped alerts for the header bell (cached per branch with 60s TTL).
     *
     * @return array{
     *     unread_count: int,
     *     critical_count: int,
     *     alerts: list<array{
     *         id: int,
     *         branch_id: int,
     *         category: string,
     *         severity: string,
     *         title: string,
     *         message: string,
     *         action_url: ?string,
     *         status: string,
     *         detected_at: string
     *     }>
     * }
     */
    public function getBellPayloadForBranch(int $branchId, bool $forceSync = false): array
    {
        if ($forceSync) {
            $this->syncBranchAlerts($branchId);
        }

        return Cache::remember(
            $this->cacheKeyForBranch($branchId),
            now()->addSeconds(60),
            function () use ($branchId): array {
                // Ensure initial sync if branch has never synced alerts recently
                if (! SystemAlert::query()->withoutBranchScope()->where('branch_id', $branchId)->exists()) {
                    $this->syncBranchAlerts($branchId, flushCache: false);
                }

                $alerts = SystemAlert::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->whereIn('status', [AlertStatus::Active->value, AlertStatus::Acknowledged->value])
                    ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END")
                    ->orderByDesc('detected_at')
                    ->limit(25)
                    ->get();

                $timezone = (string) config('app.timezone', 'America/Lima');

                $activeCount = 0;
                $criticalCount = 0;
                $items = [];

                foreach ($alerts as $alert) {
                    if ($alert->status === AlertStatus::Active) {
                        $activeCount++;
                    }
                    if ($alert->status === AlertStatus::Active && $alert->severity === AlertSeverity::Critical) {
                        $criticalCount++;
                    }

                    $items[] = [
                        'id' => $alert->id,
                        'branch_id' => $alert->branch_id,
                        'category' => $alert->category->value,
                        'severity' => $alert->severity->value,
                        'title' => $alert->title,
                        'message' => $alert->message,
                        'action_url' => $alert->action_url,
                        'status' => $alert->status->value,
                        'detected_at' => CarbonImmutable::parse($alert->detected_at)->timezone($timezone)->format('d/m/Y H:i'),
                    ];
                }

                return [
                    'unread_count' => $activeCount,
                    'critical_count' => $criticalCount,
                    'alerts' => $items,
                ];
            },
        );
    }

    public function syncAllBranches(): int
    {
        $branchIds = Branch::query()->where('is_active', true)->pluck('id')->all();
        $totalActive = 0;

        foreach ($branchIds as $branchId) {
            $totalActive += $this->syncBranchAlerts((int) $branchId);
        }

        return $totalActive;
    }

    public function syncBranchAlerts(int $branchId, bool $flushCache = true): int
    {
        $candidates = $this->collectBranchCandidates($branchId);
        $activeKeys = array_keys($candidates);
        $now = now();

        DB::transaction(function () use ($branchId, $candidates, $activeKeys, $now): void {
            $existing = SystemAlert::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->get()
                ->keyBy('alert_key');

            // Resolve alerts whose underlying condition is no longer present
            foreach ($existing as $key => $alert) {
                if (! in_array($key, $activeKeys, true) && $alert->status !== AlertStatus::Resolved) {
                    $alert->status = AlertStatus::Resolved;
                    $alert->resolved_at = $now;
                    $alert->save();
                }
            }

            foreach ($candidates as $key => $payload) {
                $record = $existing->get($key);
                if (! $record instanceof SystemAlert) {
                    SystemAlert::query()->create([
                        'branch_id' => $branchId,
                        'alert_key' => $key,
                        'category' => $payload['category'],
                        'severity' => $payload['severity'],
                        'title' => $payload['title'],
                        'message' => $payload['message'],
                        'reference_type' => $payload['reference_type'],
                        'reference_id' => $payload['reference_id'],
                        'action_url' => $payload['action_url'],
                        'status' => AlertStatus::Active,
                        'detected_at' => $now,
                    ]);
                } elseif ($record->status === AlertStatus::Resolved) {
                    $record->status = AlertStatus::Active;
                    $record->severity = $payload['severity'];
                    $record->title = $payload['title'];
                    $record->message = $payload['message'];
                    $record->action_url = $payload['action_url'];
                    $record->detected_at = $now;
                    $record->acknowledged_by = null;
                    $record->acknowledged_at = null;
                    $record->resolved_at = null;
                    $record->save();
                } else {
                    $record->severity = $payload['severity'];
                    $record->title = $payload['title'];
                    $record->message = $payload['message'];
                    $record->action_url = $payload['action_url'];
                    $record->save();
                }
            }
        });

        if ($flushCache) {
            $this->forgetBranchCache($branchId);
        }

        return count($candidates);
    }

    public function acknowledge(User $actor, SystemAlert $alert, int $branchId): SystemAlert
    {
        if ($alert->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes gestionar alertas de otra sucursal.');
        }

        if ($alert->status === AlertStatus::Active) {
            $alert->status = AlertStatus::Acknowledged;
            $alert->acknowledged_by = $actor->id;
            $alert->acknowledged_at = now();
            $alert->save();
            $this->forgetBranchCache($branchId);
        }

        return $alert->refresh();
    }

    /**
     * @return array<string, array{
     *     category: AlertCategory,
     *     severity: AlertSeverity,
     *     title: string,
     *     message: string,
     *     reference_type: ?string,
     *     reference_id: ?int,
     *     action_url: ?string
     * }>
     */
    private function collectBranchCandidates(int $branchId): array
    {
        $candidates = [];
        $timezone = (string) config('app.timezone', 'America/Lima');
        $now = CarbonImmutable::now($timezone);
        $company = $this->companySettingsService->getSetting();

        // 1. Critical / Low Stock
        $lowStocks = BranchStock::query()
            ->withoutBranchScope()
            ->with('product:id,sku,name,minimum_stock,is_active')
            ->where('branch_id', $branchId)
            ->whereHas('product', static fn ($q) => $q->where('is_active', true)->where('minimum_stock', '>', 0))
            ->get();

        foreach ($lowStocks as $stock) {
            $product = $stock->product;
            if ($this->calculator->isGreaterThan($stock->available_stock, $product->minimum_stock)) {
                continue;
            }
            $isZero = ! $this->calculator->isPositive($stock->available_stock);
            $key = "low_stock:{$product->id}";
            $candidates[$key] = [
                'category' => AlertCategory::LowStock,
                'severity' => $isZero ? AlertSeverity::Critical : AlertSeverity::Warning,
                'title' => $isZero ? "Stock agotado: {$product->sku}" : "Stock bajo: {$product->sku}",
                'message' => "{$product->name} — disponible: {$stock->available_stock} (mínimo: {$product->minimum_stock}).",
                'reference_type' => 'product',
                'reference_id' => $product->id,
                'action_url' => '/inventory',
            ];
        }

        // 2. SUNAT pending / rejected documents
        $electronicIssues = Invoice::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->whereIn('electronic_status', [InvoiceElectronicStatus::Pending->value, InvoiceElectronicStatus::Rejected->value])
            ->get(['id', 'full_number', 'electronic_status']);

        foreach ($electronicIssues as $inv) {
            $isRejected = $inv->electronic_status === InvoiceElectronicStatus::Rejected;
            $key = "electronic_issue:{$inv->id}";
            $candidates[$key] = [
                'category' => AlertCategory::ElectronicIssue,
                'severity' => $isRejected ? AlertSeverity::Critical : AlertSeverity::Warning,
                'title' => $isRejected ? "Comprobante rechazado SUNAT: {$inv->full_number}" : "Envío SUNAT pendiente: {$inv->full_number}",
                'message' => $isRejected
                    ? "El comprobante {$inv->full_number} fue rechazado por SUNAT/PSE y requiere revisión o reenvío."
                    : "El comprobante {$inv->full_number} está en cola de envío electrónico.",
                'reference_type' => 'invoice',
                'reference_id' => $inv->id,
                'action_url' => "/invoices/{$inv->id}",
            ];
        }

        // 3. Overdue credits (CxC)
        $creditInvoices = Invoice::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('status', InvoiceStatus::Issued->value)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $now->toDateString())
            ->get();

        $summaries = $this->balanceService->summarizeInvoices($creditInvoices);
        foreach ($creditInvoices as $inv) {
            $summary = $summaries[$inv->id];
            if (! $summary['is_overdue'] || ! $this->calculator->isPositive($summary['balance_due'])) {
                continue;
            }
            $key = "overdue_credit:{$inv->id}";
            $candidates[$key] = [
                'category' => AlertCategory::OverdueCredit,
                'severity' => $summary['days_overdue'] >= 15 ? AlertSeverity::Critical : AlertSeverity::Warning,
                'title' => "Crédito vencido: {$inv->full_number}",
                'message' => "{$inv->client_name} debe S/ {$summary['balance_due']} ({$summary['days_overdue']} días vencidos).",
                'reference_type' => 'invoice',
                'reference_id' => $inv->id,
                'action_url' => '/accounts-receivable',
            ];
        }

        // 4. Stale service orders holding stock reservations
        $staleHours = max(1, $company->stale_stock_alert_hours);
        $cutoff = $now->subHours($staleHours)->utc();

        $staleOrderIds = StockReservation::query()
            ->withoutBranchScope()
            ->join('service_order_items', 'service_order_items.stock_reservation_id', '=', 'stock_reservations.id')
            ->where('stock_reservations.branch_id', $branchId)
            ->where('stock_reservations.status', StockReservationStatus::Active->value)
            ->where('stock_reservations.created_at', '<=', $cutoff)
            ->distinct()
            ->pluck('service_order_items.service_order_id')
            ->all();

        if ($staleOrderIds !== []) {
            $staleOrders = ServiceOrder::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->whereIn('id', $staleOrderIds)
                ->whereNotIn('status', [
                    ServiceOrderStatus::Delivered->value,
                    ServiceOrderStatus::WithdrawnUnfinished->value,
                    ServiceOrderStatus::Cancelled->value,
                ])
                ->get(['id', 'order_code']);

            foreach ($staleOrders as $order) {
                $key = "stale_stock_order:{$order->id}";
                $candidates[$key] = [
                    'category' => AlertCategory::StaleStockOrder,
                    'severity' => AlertSeverity::Warning,
                    'title' => "Orden reteniendo stock: {$order->order_code}",
                    'message' => "La orden {$order->order_code} mantiene repuestos reservados por más de {$staleHours} horas.",
                    'reference_type' => 'service_order',
                    'reference_id' => $order->id,
                    'action_url' => "/service-orders/{$order->id}",
                ];
            }
        }

        // 5. Overdue maintenance reminders
        $reminders = ServiceReminder::query()
            ->withoutBranchScope()
            ->with(['vehicle:id,plate,brand,model,current_odometer_km', 'client:id,full_name'])
            ->where('branch_id', $branchId)
            ->whereIn('status', [ReminderStatus::Pending->value, ReminderStatus::Sent->value])
            ->get();

        foreach ($reminders as $reminder) {
            $dateOverdue = $reminder->due_at !== null && $reminder->due_at->toDateString() <= $now->toDateString();
            $kmOverdue = $reminder->due_mileage_km !== null
                && $reminder->vehicle->current_odometer_km >= $reminder->due_mileage_km;

            if (! $dateOverdue && ! $kmOverdue) {
                continue;
            }

            $plate = $reminder->vehicle->plate ?: 'Sin placa';
            $key = "overdue_reminder:{$reminder->id}";
            $candidates[$key] = [
                'category' => AlertCategory::OverdueReminder,
                'severity' => AlertSeverity::Info,
                'title' => "Recordatorio vencido: {$plate}",
                'message' => "{$reminder->title} — {$reminder->client->full_name}.",
                'reference_type' => 'service_reminder',
                'reference_id' => $reminder->id,
                'action_url' => '/reminders',
            ];
        }

        // 6. Cash discrepancies on closed registers (last 30 days)
        $discrepancies = CashRegister::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('status', CashRegisterStatus::Closed->value)
            ->whereNotNull('discrepancy_amount')
            ->where('discrepancy_amount', '!=', 0)
            ->where('closed_at', '>=', $now->subDays(30)->utc())
            ->get(['id', 'register_code', 'discrepancy_amount']);

        foreach ($discrepancies as $reg) {
            $key = "cash_discrepancy:{$reg->id}";
            $candidates[$key] = [
                'category' => AlertCategory::CashDiscrepancy,
                'severity' => AlertSeverity::Warning,
                'title' => "Descuadre de caja: {$reg->register_code}",
                'message' => "La caja {$reg->register_code} cerró con diferencia de S/ {$reg->discrepancy_amount}.",
                'reference_type' => 'cash_register',
                'reference_id' => $reg->id,
                'action_url' => '/cash-registers',
            ];
        }

        // 7. Certificate expiry alert when electronic invoicing is enabled
        $electronicSetting = $this->electronicSettingsService->getSetting();
        $certAlert = $this->electronicSettingsService->evaluateCertificateAlert($electronicSetting);
        if (
            $electronicSetting->is_enabled
            && in_array($certAlert['level'], ['expired', 'expiring_soon'], true)
            && $certAlert['message'] !== null
        ) {
            $candidates['certificate_expiry:global'] = [
                'category' => AlertCategory::CertificateExpiry,
                'severity' => $certAlert['level'] === 'expired' ? AlertSeverity::Critical : AlertSeverity::Warning,
                'title' => 'Certificado digital SUNAT',
                'message' => $certAlert['message'],
                'reference_type' => 'electronic_invoicing_setting',
                'reference_id' => $electronicSetting->id,
                'action_url' => '/settings/electronic-invoicing',
            ];
        }

        return $candidates;
    }
}
