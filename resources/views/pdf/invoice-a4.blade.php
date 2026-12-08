<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $documentTitle }} {{ $invoice->full_number }}</title>
    <style>
        @page {
            margin: 16mm 14mm 18mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            line-height: 1.38;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14pt;
        }
        .header-table td {
            vertical-align: top;
        }
        .logo {
            max-width: 130pt;
            max-height: 55pt;
            margin-bottom: 6pt;
            display: block;
        }
        .company-trade {
            font-size: 13pt;
            font-weight: bold;
            margin: 0 0 2pt 0;
            color: #0F172A;
        }
        .company-meta {
            font-size: 8pt;
            color: #4B5563;
            margin: 0;
        }
        .doc-box {
            border: 1.5pt solid #1E293B;
            padding: 8pt 10pt;
            text-align: center;
            border-radius: 3pt;
        }
        .doc-ruc {
            font-size: 9.5pt;
            font-weight: bold;
            margin-bottom: 4pt;
        }
        .doc-title {
            font-size: 9.5pt;
            font-weight: bold;
            background-color: #1E293B;
            color: #FFFFFF;
            padding: 3pt 6pt;
            margin: 3pt 0;
        }
        .doc-number {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 11pt;
            font-weight: bold;
            margin-top: 4pt;
        }
        .info-box {
            width: 100%;
            border: 0.75pt solid #CBD5E1;
            border-collapse: collapse;
            margin-bottom: 12pt;
        }
        .info-box td {
            padding: 4pt 7pt;
            font-size: 8.5pt;
            vertical-align: top;
        }
        .info-label {
            color: #475569;
            font-weight: bold;
            width: 17%;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12pt;
        }
        .items-table th {
            background-color: #F1F5F9;
            border: 0.75pt solid #CBD5E1;
            padding: 5pt 6pt;
            font-size: 8pt;
            text-align: left;
            text-transform: uppercase;
            color: #334155;
        }
        .items-table td {
            border: 0.5pt solid #E2E8F0;
            padding: 5pt 6pt;
            font-size: 8.3pt;
            vertical-align: top;
        }
        .right {
            text-align: right;
        }
        .center {
            text-align: center;
        }
        .mono {
            font-family: "DejaVu Sans Mono", monospace;
        }
        .bold {
            font-weight: bold;
        }
        .warranty-badge {
            display: inline-block;
            border: 0.75pt solid #0F766E;
            color: #0F766E;
            font-size: 7pt;
            font-weight: bold;
            padding: 0.5pt 4pt;
            margin-left: 4pt;
        }
        .totals-wrap {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-wrap td {
            vertical-align: top;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 3.5pt 6pt;
            font-size: 8.7pt;
            border-bottom: 0.5pt solid #E2E8F0;
        }
        .grand-total td {
            background-color: #F1F5F9;
            font-size: 10.5pt;
            font-weight: bold;
            border-top: 1.5pt solid #1E293B;
            border-bottom: 1.5pt solid #1E293B;
        }
        .notes-box {
            border: 0.75pt solid #CBD5E1;
            padding: 6pt 8pt;
            font-size: 8pt;
            color: #334155;
        }
        .footer {
            margin-top: 18pt;
            border-top: 0.75pt dashed #94A3B8;
            padding-top: 8pt;
            text-align: center;
            font-size: 7.5pt;
            color: #475569;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 60%; padding-right: 12pt;">
                @if ($logoDataUri !== null)
                    <img src="{{ $logoDataUri }}" alt="{{ $company->trade_name }}" class="logo">
                @endif
                <p class="company-trade">{{ $company->trade_name }}</p>
                <p class="company-meta bold">{{ $company->business_name }}</p>
                <p class="company-meta">{{ $invoice->branch->code }} — {{ $invoice->branch->name }}</p>
                <p class="company-meta">{{ $invoice->branch->address ?: $company->address }}</p>
                @if ($invoice->branch->phone || $company->phone)
                    <p class="company-meta">Tel.: {{ $invoice->branch->phone ?: $company->phone }} @if($company->email) · {{ $company->email }} @endif</p>
                @endif
            </td>
            <td style="width: 40%;">
                <div class="doc-box">
                    <div class="doc-ruc">RUC: {{ $company->ruc }}</div>
                    <div class="doc-title">{{ $documentTitle }}</div>
                    <div class="doc-number">{{ $invoice->full_number }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="info-box">
        <tr>
            <td class="info-label">Cliente:</td>
            <td class="bold" style="width: 41%;">{{ $invoice->client_name }}</td>
            <td class="info-label">Fecha emisión:</td>
            <td class="mono">{{ $issuedAtFormatted }}</td>
        </tr>
        <tr>
            <td class="info-label">Documento:</td>
            <td class="mono">{{ strtoupper($invoice->client_document_type->value) }} {{ $invoice->client_document_number }}</td>
            <td class="info-label">Moneda:</td>
            <td>{{ $invoice->currency_code->value }} ({{ $currencySymbol }})</td>
        </tr>
        <tr>
            <td class="info-label">Dirección:</td>
            <td>{{ $invoice->client_address ?: '—' }}</td>
            <td class="info-label">Estado pago:</td>
            <td class="bold">{{ $paymentStatusLabel }}</td>
        </tr>
        @if ($invoice->serviceOrder)
            <tr>
                <td class="info-label">Orden taller:</td>
                <td class="mono bold">{{ $invoice->serviceOrder->order_code }}</td>
                <td class="info-label">Mototaxi:</td>
                <td class="mono">{{ $invoice->serviceOrder->vehicle->plate ?? 'SIN PLACA' }} ({{ $invoice->serviceOrder->vehicle->brand }} {{ $invoice->serviceOrder->vehicle->model }})</td>
            </tr>
        @endif
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 10%;" class="center">Cant.</th>
                <th style="width: 8%;" class="center">Und.</th>
                <th style="width: 48%;">Descripción</th>
                <th style="width: 12%;" class="right">P. Unit.</th>
                <th style="width: 10%;" class="right">Desc.</th>
                <th style="width: 12%;" class="right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoice->items as $item)
                <tr>
                    <td class="center mono">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
                    <td class="center mono">{{ $item->sunat_unit_code->value }}</td>
                    <td>
                        @if ($item->code)
                            <span class="mono bold">{{ $item->code }}</span> —
                        @endif
                        {{ $item->description }}
                        @if ($item->is_warranty_covered)
                            <span class="warranty-badge">CUBIERTO POR GARANTÍA / SEGURO</span>
                        @endif
                    </td>
                    <td class="right mono">{{ substr($item->unit_price, 0, -2) }}</td>
                    <td class="right mono">{{ $item->discount_amount }}</td>
                    <td class="right mono bold">{{ $item->line_total }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="center">Orden liquidada sin conceptos facturables (ítems suministrados por el cliente).</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals-wrap">
        <tr>
            <td style="width: 56%; padding-right: 12pt;">
                <div class="notes-box">
                    <div class="bold" style="margin-bottom: 3pt;">Observaciones</div>
                    <div>{{ $invoice->notes ?: 'Atención técnica registrada en taller.' }}</div>
                    @if ($relatedFullNumber)
                        <div style="margin-top: 4pt; font-size: 7.8pt;">
                            <span class="bold">Doc. modificado:</span> <span class="mono">{{ $relatedFullNumber }}</span>
                            @if ($invoice->sunat_note_reason_code)
                                (Motivo SUNAT {{ $invoice->sunat_note_reason_code }}: {{ $invoice->sunat_note_reason_description }})
                            @endif
                        </div>
                    @endif
                    <div style="margin-top: 6pt; font-size: 7.5pt; color: #475569;">
                        Emitido por: {{ $invoice->issuer->name }}
                        @if ($isInternalNote)
                            <br>Documento interno de control de taller — no tiene validez tributaria SUNAT.
                        @elseif ($isElectronic)
                            <br>Representación impresa de {{ $documentTitle }} — consulte su validez en SUNAT.
                        @endif
                    </div>
                    @if ($isElectronic && ($qrDataUri !== null || $digestHash !== null))
                        <table style="margin-top: 8pt; width: 100%; border-collapse: collapse;">
                            <tr>
                                @if ($qrDataUri !== null)
                                    <td style="width: 72pt; vertical-align: middle;">
                                        <img src="{{ $qrDataUri }}" alt="QR SUNAT" style="width: 66pt; height: 66pt;">
                                    </td>
                                @endif
                                <td style="vertical-align: middle; font-size: 7pt; color: #334155;">
                                    <div class="bold">Resumen / Hash SUNAT:</div>
                                    <div class="mono" style="word-break: break-all;">{{ $digestHash ?: 'Pendiente de firma/aceptación SUNAT' }}</div>
                                </td>
                            </tr>
                        </table>
                    @endif
                </div>
            </td>
            <td style="width: 44%;">
                <table class="totals-table">
                    @if ($invoice->discount_total !== '0.00')
                        <tr>
                            <td>Descuentos:</td>
                            <td class="right mono">{{ $currencySymbol }} {{ $invoice->discount_total }}</td>
                        </tr>
                    @endif
                    @if ($discriminatesIgv)
                        <tr>
                            <td>Op. Gravada:</td>
                            <td class="right mono">{{ $currencySymbol }} {{ $invoice->taxable_amount }}</td>
                        </tr>
                        @if ($invoice->exempt_amount !== '0.00')
                            <tr>
                                <td>Op. Exonerada:</td>
                                <td class="right mono">{{ $currencySymbol }} {{ $invoice->exempt_amount }}</td>
                            </tr>
                        @endif
                        @if ($invoice->unaffected_amount !== '0.00')
                            <tr>
                                <td>Op. Inafecta:</td>
                                <td class="right mono">{{ $currencySymbol }} {{ $invoice->unaffected_amount }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td>IGV ({{ rtrim(rtrim($invoice->tax_rate_percent, '0'), '.') }}%):</td>
                            <td class="right mono">{{ $currencySymbol }} {{ $invoice->tax_amount }}</td>
                        </tr>
                    @endif
                    <tr class="grand-total">
                        <td>TOTAL A PAGAR:</td>
                        <td class="right mono">{{ $currencySymbol }} {{ $invoice->total }}</td>
                    </tr>
                    <tr>
                        <td>Abonado:</td>
                        <td class="right mono">{{ $currencySymbol }} {{ $derivedPaidAmount }}</td>
                    </tr>
                    <tr>
                        <td class="bold">Saldo pendiente:</td>
                        <td class="right mono bold">{{ $currencySymbol }} {{ $derivedBalanceDue }}</td>
                    </tr>
                    @if ($creditDueLabel)
                        <tr>
                            <td colspan="2" class="right bold" style="color: #b45309;">{{ $creditDueLabel }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        @if ($company->receipt_footer)
            <div>{{ $company->receipt_footer }}</div>
        @endif
        <div style="margin-top: 3pt;">Gracias por confiar su mototaxi Bajaj a {{ $company->trade_name }}.</div>
    </div>
</body>
</html>
