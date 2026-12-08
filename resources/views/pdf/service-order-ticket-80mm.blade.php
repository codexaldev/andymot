<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket de Recepción {{ $order->order_code }}</title>
    <style>
        @page {
            margin: 6pt 7pt 10pt 7pt;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 7.5pt;
            line-height: 1.3;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .center {
            text-align: center;
        }
        .right {
            text-align: right;
        }
        .bold {
            font-weight: bold;
        }
        .mono {
            font-family: "DejaVu Sans Mono", monospace;
        }
        .logo {
            max-width: 90pt;
            max-height: 44pt;
            margin: 0 auto 4pt auto;
            display: block;
        }
        .company-name {
            font-size: 10pt;
            font-weight: bold;
            margin: 0;
        }
        .small {
            font-size: 6.7pt;
            color: #374151;
        }
        .divider {
            border-top: 1px dashed #4B5563;
            margin: 5pt 0;
        }
        .title-box {
            border: 1px solid #111827;
            padding: 4pt;
            text-align: center;
            margin: 4pt 0;
        }
        .order-code {
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.4pt;
        }
        .status-pill {
            display: inline-block;
            margin-top: 2pt;
            padding: 1pt 5pt;
            border: 1px solid #111827;
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
        }
        .contingency-box {
            border: 1px dashed #111827;
            padding: 3pt 4pt;
            margin: 4pt 0;
            background-color: #F3F4F6;
        }
        .section-title {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            background-color: #E5E7EB;
            padding: 2pt 4pt;
            margin: 5pt 0 3pt 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td {
            vertical-align: top;
            padding: 1pt 0;
        }
        .kv-label {
            width: 38%;
            color: #374151;
            font-weight: bold;
        }
        .kv-value {
            width: 62%;
        }
        .checklist-table td {
            border-bottom: 0.5pt dotted #9CA3AF;
            padding: 1.5pt 2pt;
            font-size: 6.9pt;
        }
        .checklist-status {
            width: 28%;
            text-align: right;
            font-weight: bold;
        }
        .status-damaged,
        .status-missing {
            text-decoration: underline;
        }
        .notes-block {
            border: 0.5pt solid #9CA3AF;
            padding: 3pt 4pt;
            margin-top: 2pt;
            font-size: 7pt;
            white-space: pre-wrap;
        }
        .signature-block {
            margin-top: 16pt;
        }
        .sig-line {
            border-top: 1px solid #111827;
            margin: 18pt 10pt 2pt 10pt;
            padding-top: 2pt;
            text-align: center;
            font-size: 6.8pt;
        }
        .footer {
            margin-top: 8pt;
            text-align: center;
            font-size: 6.5pt;
            color: #4B5563;
        }
    </style>
</head>
<body>
    <div class="center">
        @if ($logoDataUri !== null)
            <img src="{{ $logoDataUri }}" alt="{{ $company->trade_name }}" class="logo">
        @endif
        <p class="company-name">{{ $company->trade_name }}</p>
        <div class="small">{{ $company->business_name }}</div>
        <div class="small bold">RUC: {{ $company->ruc }}</div>
        <div class="small">{{ $order->branch->code }} — {{ $order->branch->name }}</div>
        <div class="small">{{ $order->branch->address ?: $company->address }}</div>
        @if ($order->branch->phone || $company->phone)
            <div class="small">Tel.: {{ $order->branch->phone ?: $company->phone }}</div>
        @endif
    </div>

    <div class="title-box">
        <div class="small bold">TICKET DE RECEPCIÓN DE TALLER</div>
        <div class="order-code mono">{{ $order->order_code }}</div>
        <div class="status-pill">{{ $statusLabel }}</div>
    </div>

    @if ($order->is_contingency)
        <div class="contingency-box">
            <div class="bold">REGISTRO EN CONTINGENCIA OFFLINE</div>
            @if ($order->manual_ticket_number)
                <div>Ticket manual: <span class="mono bold">{{ $order->manual_ticket_number }}</span></div>
            @endif
            <div>Recepción real: <span class="mono">{{ $receivedAtFormatted }}</span></div>
            <div>Registro sistema: <span class="mono">{{ $recordedAtFormatted }}</span></div>
        </div>
    @endif

    <table>
        <tr>
            <td class="kv-label">Recepción:</td>
            <td class="kv-value mono">{{ $receivedAtFormatted }}</td>
        </tr>
        @if ($estimatedDeliveryFormatted)
            <tr>
                <td class="kv-label">Entrega est.:</td>
                <td class="kv-value mono">{{ $estimatedDeliveryFormatted }}</td>
            </tr>
        @endif
        <tr>
            <td class="kv-label">Tipo servicio:</td>
            <td class="kv-value">{{ $serviceTypeLabel }}</td>
        </tr>
        <tr>
            <td class="kv-label">Pagador:</td>
            <td class="kv-value">{{ $payerTypeLabel }}</td>
        </tr>
        <tr>
            <td class="kv-label">Mecánico líder:</td>
            <td class="kv-value">{{ $order->leadEmployee?->full_name ?? 'Por asignar' }}</td>
        </tr>
    </table>

    <div class="section-title">Cliente y Chofer</div>
    <table>
        <tr>
            <td class="kv-label">Cliente:</td>
            <td class="kv-value bold">{{ $order->client->full_name }}</td>
        </tr>
        <tr>
            <td class="kv-label">Documento:</td>
            <td class="kv-value mono">{{ strtoupper($order->client->document_type->value) }} {{ $order->client->document_number }}</td>
        </tr>
        @if ($order->client->phone_whatsapp)
            <tr>
                <td class="kv-label">WhatsApp:</td>
                <td class="kv-value mono">{{ $order->client->phone_whatsapp }}</td>
            </tr>
        @endif
        @if ($order->driver_name)
            <tr>
                <td class="kv-label">Chofer:</td>
                <td class="kv-value">{{ $order->driver_name }}@if($order->driver_phone) ({{ $order->driver_phone }})@endif</td>
            </tr>
        @endif
    </table>

    <div class="section-title">Mototaxi Bajaj 3 Ruedas</div>
    <table>
        <tr>
            <td class="kv-label">Placa:</td>
            <td class="kv-value bold mono">{{ $order->vehicle->plate ?? 'SIN PLACA' }}</td>
        </tr>
        <tr>
            <td class="kv-label">Unidad:</td>
            <td class="kv-value">{{ $order->vehicle->brand }} {{ $order->vehicle->model }}@if($order->vehicle->color) ({{ $order->vehicle->color }})@endif</td>
        </tr>
        @if ($order->vehicle->vin)
            <tr>
                <td class="kv-label">VIN/Chasis:</td>
                <td class="kv-value mono">{{ $order->vehicle->vin }}</td>
            </tr>
        @endif
        @if ($order->vehicle->engine_number)
            <tr>
                <td class="kv-label">N° Motor:</td>
                <td class="kv-value mono">{{ $order->vehicle->engine_number }}</td>
            </tr>
        @endif
        <tr>
            <td class="kv-label">Kilometraje:</td>
            <td class="kv-value bold mono">{{ number_format($order->mileage, 0, '.', ',') }} km</td>
        </tr>
        <tr>
            <td class="kv-label">Sistema:</td>
            <td class="kv-value">{{ $fuelTypeLabel }}</td>
        </tr>
        <tr>
            <td class="kv-label">Combustible:</td>
            <td class="kv-value bold">{{ $fuelLevelLabel }}</td>
        </tr>
        @if ($gasLevelLabel)
            <tr>
                <td class="kv-label">Nivel gas:</td>
                <td class="kv-value bold">{{ $gasLevelLabel }}</td>
            </tr>
        @endif
    </table>

    <div class="section-title">Falla Reportada</div>
    <div class="notes-block">{{ $order->reported_issue }}</div>

    @if ($checklistRows !== [])
        <div class="section-title">Inspección Bajaj 3 Ruedas</div>
        <table class="checklist-table">
            @foreach ($checklistRows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="checklist-status status-{{ $row['code'] }}">{{ $row['status'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($exteriorTags !== [])
        <div style="margin-top: 3pt;">
            <span class="bold">Estado exterior:</span> {{ implode(', ', $exteriorTags) }}
        </div>
    @endif

    @if ($exteriorNotes)
        <div style="margin-top: 2pt;">
            <span class="bold">Obs. carrocería:</span> {{ $exteriorNotes }}
        </div>
    @endif

    @if ($valuablesNotes)
        <div style="margin-top: 2pt;">
            <span class="bold">Pertenencias:</span> {{ $valuablesNotes }}
        </div>
    @endif

    <div class="small" style="margin-top: 3pt;">
        Evidencia fotográfica privada registrada: <span class="bold">{{ $photosCount }}/4</span>
    </div>

    <div class="signature-block">
        <div class="sig-line">
            Firma del cliente / chofer<br>
            Nombre y DNI: ___________________________
        </div>
        <div class="sig-line">
            Recibido por: {{ $order->creator->name }}
        </div>
    </div>

    <div class="divider"></div>
    <div class="footer">
        <div>El presente ticket acredita la recepción técnica de la unidad. No es comprobante de pago.</div>
        @if ($company->receipt_footer)
            <div style="margin-top: 3pt;">{{ $company->receipt_footer }}</div>
        @endif
    </div>
</body>
</html>
