<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Enums\CommissionEntryType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\MechanicCommission;
use App\Services\CompanySettingsService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MechanicCommissionController extends Controller
{
    public function __construct(
        private readonly BranchContext $branchContext,
        private readonly CompanySettingsService $companySettingsService,
        private readonly DecimalCalculator $calculator,
    ) {}

    public function index(Request $request): Response
    {
        $timezone = (string) config('app.timezone', 'America/Lima');
        $employeeId = is_numeric($request->query('employee_id')) ? (int) $request->query('employee_id') : null;
        $entryType = is_string($request->query('entry_type')) ? trim($request->query('entry_type')) : '';
        $dateFrom = is_string($request->query('date_from')) ? trim($request->query('date_from')) : '';
        $dateTo = is_string($request->query('date_to')) ? trim($request->query('date_to')) : '';

        $query = MechanicCommission::query()
            ->with([
                'branch:id,code,name',
                'employee' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'full_name', 'specialty']),
                'serviceOrder' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code']),
                'invoice' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'full_number']),
                'invoiceItem' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'description']),
            ])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($employeeId !== null && $employeeId > 0) {
            $query->where('employee_id', $employeeId);
        }

        if (in_array($entryType, CommissionEntryType::values(), true)) {
            $query->where('entry_type', $entryType);
        }

        if ($dateFrom !== '') {
            $query->whereDate('occurred_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('occurred_at', '<=', $dateTo);
        }

        $allMatching = (clone $query)->get(['employee_id', 'entry_type', 'commission_amount']);
        $accruedParts = [];
        $reversedParts = [];
        /** @var array<int, array{accrued: list<string>, reversed: list<string>}> $byEmployee */
        $byEmployee = [];

        foreach ($allMatching as $row) {
            $amt = $this->calculator->roundTotal($row->commission_amount);
            $byEmployee[$row->employee_id] ??= ['accrued' => [], 'reversed' => []];

            if ($row->entry_type === CommissionEntryType::Accrual) {
                $accruedParts[] = $amt;
                $byEmployee[$row->employee_id]['accrued'][] = $amt;
            } else {
                $reversedParts[] = $amt;
                $byEmployee[$row->employee_id]['reversed'][] = $amt;
            }
        }

        $totalAccrued = $this->calculator->sum($accruedParts, DecimalCalculator::SCALE_TOTAL);
        $totalReversed = $this->calculator->sum($reversedParts, DecimalCalculator::SCALE_TOTAL);
        $netTotal = $this->calculator->add($totalAccrued, $totalReversed, DecimalCalculator::SCALE_TOTAL);

        $employees = Employee::query()
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'specialty', 'commission_type', 'commission_value']);

        $employeeSummaries = $employees
            ->filter(static fn (Employee $emp): bool => isset($byEmployee[$emp->id]))
            ->map(function (Employee $emp) use ($byEmployee): array {
                $accrued = $this->calculator->sum($byEmployee[$emp->id]['accrued'], DecimalCalculator::SCALE_TOTAL);
                $reversed = $this->calculator->sum($byEmployee[$emp->id]['reversed'], DecimalCalculator::SCALE_TOTAL);

                return [
                    'employee_id' => $emp->id,
                    'full_name' => $emp->full_name,
                    'specialty' => $emp->specialty->value,
                    'accrued_total' => $accrued,
                    'reversed_total' => $reversed,
                    'net_total' => $this->calculator->add($accrued, $reversed, DecimalCalculator::SCALE_TOTAL),
                ];
            })
            ->values()
            ->all();

        $paginator = $query->paginate(25)->withQueryString();
        $paginator->through(static fn (MechanicCommission $entry): array => [
            'id' => $entry->id,
            'branch_name' => $entry->branch->name,
            'employee_name' => $entry->employee->full_name,
            'order_code' => $entry->serviceOrder->order_code,
            'service_order_id' => $entry->service_order_id,
            'invoice_id' => $entry->invoice_id,
            'invoice_number' => $entry->invoice->full_number,
            'item_description' => $entry->invoiceItem->description,
            'entry_type' => $entry->entry_type->value,
            'commission_type' => $entry->commission_type->value,
            'commission_rate_or_value' => $entry->commission_rate_or_value,
            'labor_base_amount' => $entry->labor_base_amount,
            'collected_ratio' => $entry->collected_ratio,
            'commission_amount' => $entry->commission_amount,
            'occurred_at' => CarbonImmutable::parse($entry->occurred_at)->timezone($timezone)->format('d/m/Y H:i'),
            'notes' => $entry->notes,
        ]);

        $company = $this->companySettingsService->getSetting();

        return Inertia::render('commissions/index', [
            'commissions' => $paginator,
            'employeeSummaries' => $employeeSummaries,
            'totals' => [
                'accrued' => $totalAccrued,
                'reversed' => $totalReversed,
                'net' => $netTotal,
            ],
            'employees' => $employees->map(static fn (Employee $emp): array => [
                'id' => $emp->id,
                'full_name' => $emp->full_name,
                'commission_type' => $emp->commission_type->value,
                'commission_value' => $emp->commission_value,
            ])->values()->all(),
            'accrualMode' => $company->commission_accrual_mode->value,
            'currencySymbol' => $company->currency_symbol,
            'isBranchScoped' => $this->branchContext->isBranchScoped(),
            'filters' => [
                'employee_id' => $employeeId !== null ? (string) $employeeId : '',
                'entry_type' => $entryType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
