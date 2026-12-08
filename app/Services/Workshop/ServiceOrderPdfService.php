<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use App\Services\CompanySettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Generates server-side PDF documents via barryvdh/laravel-dompdf using dynamic company_settings (R-TECH-01 / R-ARCH-02 / CA-06-03).
 */
final readonly class ServiceOrderPdfService
{
    /** 80 mm thermal paper width in PostScript points (approx. 227 pt). */
    private const int THERMAL_80MM_WIDTH_PT = 227;

    /** @var array<string, string> */
    private const array STATUS_LABELS = [
        'quote' => 'Presupuesto',
        'rejected' => 'Rechazado',
        'received' => 'Recibido',
        'in_progress' => 'En reparación',
        'waiting_parts' => 'Esperando repuestos',
        'waiting_approval' => 'Esperando aprobación',
        'ready' => 'Listo para entrega',
        'delivered' => 'Entregado',
        'withdrawn_unfinished' => 'Retirado sin terminar',
        'cancelled' => 'Anulado',
    ];

    /** @var array<string, string> */
    private const array SERVICE_TYPE_LABELS = [
        'preventive' => 'Mantenimiento preventivo',
        'corrective' => 'Reparación correctiva',
        'warranty' => 'Garantía',
        'insurance' => 'Seguro / Siniestro',
    ];

    /** @var array<string, string> */
    private const array PAYER_TYPE_LABELS = [
        'client' => 'Cliente',
        'workshop_warranty' => 'Garantía de taller',
        'brand_warranty' => 'Garantía de marca',
        'insurance' => 'Aseguradora',
    ];

    /** @var array<string, string> */
    private const array FUEL_LEVEL_LABELS = [
        'empty' => 'Vacío / Reserva',
        'quarter' => '1/4',
        'half' => '1/2',
        'three_quarters' => '3/4',
        'full' => 'Lleno',
    ];

    /** @var array<string, string> */
    private const array FUEL_TYPE_LABELS = [
        'gasoline' => 'Gasolina',
        'lpg' => 'GLP',
        'cng' => 'GNV',
        'dual_lpg' => 'Dual Gasolina / GLP',
        'dual_cng' => 'Dual Gasolina / GNV',
    ];

    /** @var array<string, string> */
    private const array CHECKLIST_LABELS = [
        'spare_tire' => 'Llanta de repuesto',
        'jack_and_wrench' => 'Gata y llave de ruedas',
        'canopy_roof' => 'Techo / toldo',
        'windshield' => 'Parabrisas',
        'wiper' => 'Limpiaparabrisas',
        'doors_curtains' => 'Puertas / cortinas',
        'mirrors' => 'Espejos retrovisores',
        'radio_speakers' => 'Radio y parlantes',
        'battery' => 'Batería',
        'gas_tank_valve' => 'Tanque y válvula GLP/GNV',
        'ownership_card_soat' => 'Tarjeta propiedad / SOAT',
    ];

    /** @var array<string, string> */
    private const array CHECKLIST_STATUS_LABELS = [
        'ok' => 'OK',
        'damaged' => 'DAÑADO',
        'missing' => 'FALTA',
        'not_applicable' => 'N/A',
    ];

    /** @var array<string, string> */
    private const array EXTERIOR_TAG_LABELS = [
        'good_condition' => 'Sin daños visibles',
        'scratches' => 'Rayones',
        'dents' => 'Abolladuras',
        'broken_glass' => 'Parabrisas/luna rajada',
        'torn_canopy' => 'Toldo rasgado',
        'damaged_lights' => 'Faros/micas rotas',
        'missing_trim' => 'Molduras faltantes',
        'rust_corrosion' => 'Óxido/corrosión',
        'oil_leak' => 'Fuga de aceite',
    ];

    public function __construct(
        private CompanySettingsService $companySettingsService,
    ) {}

    public function buildReceptionTicket80mm(ServiceOrder $serviceOrder): DomPdfWrapper
    {
        $serviceOrder->load([
            'branch',
            'client',
            'vehicle',
            'leadEmployee' => static function ($query): void {
                $query->withoutBranchScope();
            },
            'creator',
            'inspection',
            'photos',
        ]);

        $company = $this->companySettingsService->getSetting();
        $timezone = (string) config('app.timezone', 'America/Lima');

        $fontsDir = storage_path('fonts');
        if (! File::isDirectory($fontsDir)) {
            File::makeDirectory($fontsDir, 0755, true);
        }

        $logoDataUri = $this->resolveLogoDataUri($company->logo_path);

        $checklistRows = [];
        $inspection = $serviceOrder->inspection;
        if ($inspection instanceof ServiceOrderInspection) {
            foreach (ServiceOrderInspection::CHECKLIST_FIELDS as $field) {
                $statusValue = $inspection->checklistValues()[$field] ?? 'not_applicable';
                $checklistRows[] = [
                    'label' => self::CHECKLIST_LABELS[$field],
                    'status' => self::CHECKLIST_STATUS_LABELS[$statusValue] ?? $statusValue,
                    'code' => $statusValue,
                ];
            }
        }

        $exteriorTags = [];
        if ($inspection instanceof ServiceOrderInspection && is_array($inspection->exterior_condition_tags)) {
            foreach ($inspection->exterior_condition_tags as $tag) {
                $exteriorTags[] = self::EXTERIOR_TAG_LABELS[$tag] ?? $tag;
            }
        }

        $extraLines = 0;
        $extraLines += intdiv(mb_strlen($serviceOrder->reported_issue), 34) + 1;
        if ($serviceOrder->diagnosis_notes !== null && $serviceOrder->diagnosis_notes !== '') {
            $extraLines += intdiv(mb_strlen($serviceOrder->diagnosis_notes), 34) + 2;
        }
        if ($inspection?->exterior_notes !== null && $inspection->exterior_notes !== '') {
            $extraLines += intdiv(mb_strlen($inspection->exterior_notes), 34) + 2;
        }
        if ($inspection?->valuables_notes !== null && $inspection->valuables_notes !== '') {
            $extraLines += intdiv(mb_strlen($inspection->valuables_notes), 34) + 2;
        }
        if ($serviceOrder->is_contingency) {
            $extraLines += 4;
        }
        if ($logoDataUri !== null) {
            $extraLines += 5;
        }

        // Dynamic ticket length so 80 mm receipts fit cleanly on one continuous thermal page.
        $estimatedHeightPt = max(620, 560 + ($extraLines * 11));

        return Pdf::loadView('pdf.service-order-ticket-80mm', [
            'company' => $company,
            'logoDataUri' => $logoDataUri,
            'order' => $serviceOrder,
            'statusLabel' => self::STATUS_LABELS[$serviceOrder->status->value],
            'serviceTypeLabel' => self::SERVICE_TYPE_LABELS[$serviceOrder->service_type->value],
            'payerTypeLabel' => self::PAYER_TYPE_LABELS[$serviceOrder->payer_type->value],
            'fuelLevelLabel' => self::FUEL_LEVEL_LABELS[$serviceOrder->fuel_level->value],
            'gasLevelLabel' => $serviceOrder->gas_level !== null
                ? self::FUEL_LEVEL_LABELS[$serviceOrder->gas_level->value]
                : null,
            'fuelTypeLabel' => self::FUEL_TYPE_LABELS[$serviceOrder->vehicle->fuel_type->value],
            'receivedAtFormatted' => $serviceOrder->received_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'recordedAtFormatted' => $serviceOrder->recorded_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'estimatedDeliveryFormatted' => $serviceOrder->estimated_delivery_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'checklistRows' => $checklistRows,
            'exteriorTags' => $exteriorTags,
            'exteriorNotes' => $inspection?->exterior_notes,
            'valuablesNotes' => $inspection?->valuables_notes,
            'photosCount' => $serviceOrder->photos->count(),
        ])
            ->setPaper([0, 0, self::THERMAL_80MM_WIDTH_PT, $estimatedHeightPt])
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true);
    }

    private function resolveLogoDataUri(?string $logoPath): ?string
    {
        if (! is_string($logoPath) || $logoPath === '') {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($logoPath)) {
            return null;
        }

        $bytes = $disk->get($logoPath);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
