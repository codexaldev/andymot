<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Enums\ReminderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\StoreServiceReminderRequest;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Notifications\WhatsappLinkBuilder;
use App\Services\Workshop\ServiceReminderService;
use App\Support\Branch\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ServiceReminderController extends Controller
{
    public function __construct(
        private readonly ServiceReminderService $reminderService,
        private readonly WhatsappLinkBuilder $whatsappLinkBuilder,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        $status = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $overdueOnly = $request->boolean('overdue_only', false);
        $timezone = (string) config('app.timezone', 'America/Lima');
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $query = ServiceReminder::query()
            ->with([
                'branch:id,code,name',
                'vehicle:id,plate,brand,model,current_odometer_km',
                'client:id,full_name,phone_whatsapp,whatsapp_operational_consent,whatsapp_marketing_consent,is_active,is_anonymized',
                'sourceServiceOrder' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code']),
                'returnedServiceOrder' => static fn ($q) => $q->withoutBranchScope()->select(['id', 'branch_id', 'order_code']),
            ])
            ->orderByRaw("CASE status WHEN 'pending' THEN 1 WHEN 'sent' THEN 2 WHEN 'returned' THEN 3 ELSE 4 END")
            ->orderBy('due_at')
            ->orderByDesc('id');

        if (in_array($status, ReminderStatus::values(), true)) {
            $query->where('status', $status);
        }

        if ($overdueOnly) {
            $query->whereIn('status', [ReminderStatus::Pending->value, ReminderStatus::Sent->value])
                ->where(static function ($q) use ($today): void {
                    $q->whereDate('due_at', '<=', $today->toDateString())
                        ->orWhereHas('vehicle', static function ($vq): void {
                            $vq->whereNotNull('service_reminders.due_mileage_km')
                                ->whereColumn('vehicles.current_odometer_km', '>=', 'service_reminders.due_mileage_km');
                        });
                });
        }

        $paginator = $query->paginate(20)->withQueryString();
        $paginator->through(function (ServiceReminder $reminder) use ($today, $timezone): array {
            $isOverdue = in_array($reminder->status, [ReminderStatus::Pending, ReminderStatus::Sent], true)
                && (
                    ($reminder->due_at !== null && $reminder->due_at->toDateString() <= $today->toDateString())
                    || ($reminder->due_mileage_km !== null && $reminder->vehicle->current_odometer_km >= $reminder->due_mileage_km)
                );

            $plateLabel = $reminder->vehicle->plate ?: "{$reminder->vehicle->brand} {$reminder->vehicle->model}";
            $whatsapp = $this->whatsappLinkBuilder->buildForClient(
                client: $reminder->client,
                templateKey: 'maintenance_reminder',
                placeholders: [
                    '{placa}' => $plateLabel,
                    '{orden}' => $reminder->sourceServiceOrder !== null ? $reminder->sourceServiceOrder->order_code : '—',
                    '{total}' => '—',
                ],
                requiresMarketingConsent: true,
            );

            return [
                'id' => $reminder->id,
                'branch_name' => $reminder->branch->name,
                'vehicle_id' => $reminder->vehicle_id,
                'vehicle_label' => trim(($reminder->vehicle->plate ? "{$reminder->vehicle->plate} — " : '')."{$reminder->vehicle->brand} {$reminder->vehicle->model}"),
                'current_odometer_km' => $reminder->vehicle->current_odometer_km,
                'client_name' => $reminder->client->full_name,
                'client_whatsapp' => $reminder->client->phone_whatsapp,
                'source_order_code' => $reminder->sourceServiceOrder?->order_code,
                'returned_order_code' => $reminder->returnedServiceOrder?->order_code,
                'reminder_type' => $reminder->reminder_type->value,
                'title' => $reminder->title,
                'due_at' => $reminder->due_at?->toDateString(),
                'due_mileage_km' => $reminder->due_mileage_km,
                'status' => $reminder->status->value,
                'is_overdue' => $isOverdue,
                'sent_at' => $reminder->sent_at !== null ? CarbonImmutable::parse($reminder->sent_at)->timezone($timezone)->format('d/m/Y H:i') : null,
                'returned_at' => $reminder->returned_at !== null ? CarbonImmutable::parse($reminder->returned_at)->timezone($timezone)->format('d/m/Y H:i') : null,
                'notes' => $reminder->notes,
                'whatsapp' => $whatsapp,
            ];
        });

        $vehicles = Vehicle::query()
            ->with('currentOwner:id,full_name')
            ->where('is_active', true)
            ->orderBy('plate')
            ->limit(100)
            ->get(['id', 'plate', 'brand', 'model', 'current_odometer_km', 'current_owner_id'])
            ->map(static fn (Vehicle $v): array => [
                'id' => $v->id,
                'label' => trim(($v->plate ? "{$v->plate} — " : '')."{$v->brand} {$v->model}"),
                'current_odometer_km' => $v->current_odometer_km,
                'client_id' => $v->current_owner_id,
                'client_name' => $v->currentOwner?->full_name,
            ])
            ->values()
            ->all();

        return Inertia::render('reminders/index', [
            'reminders' => $paginator,
            'vehicles' => $vehicles,
            'canManage' => $request->user()?->can('reminders.manage') && $this->branchContext->isResolved(),
            'filters' => [
                'status' => $status,
                'overdue_only' => $overdueOnly,
            ],
        ]);
    }

    public function store(StoreServiceReminderRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->requireBranchId();

        $this->reminderService->create($actor, $branchId, $request->validated());

        return back()->with('success', 'Recordatorio de mantenimiento programado correctamente.');
    }

    public function markSent(Request $request, ServiceReminder $serviceReminder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->isGlobal()
            ? $serviceReminder->branch_id
            : $this->branchContext->requireBranchId();

        $this->reminderService->markSent($actor, $serviceReminder, $branchId);

        return back()->with('success', 'Recordatorio marcado como enviado.');
    }

    public function dismiss(Request $request, ServiceReminder $serviceReminder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->isGlobal()
            ? $serviceReminder->branch_id
            : $this->branchContext->requireBranchId();

        $this->reminderService->dismiss($actor, $serviceReminder, $branchId);

        return back()->with('success', 'Recordatorio descartado.');
    }
}
