<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $documentTitle }} {{ $invoice->full_number }}</title>
    <style>
        @page {
            margin: 6pt 7pt 10pt 7pt;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 7.4pt;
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
            max-width: 85pt;
            max-height: 40pt;
            margin: 0 auto 4pt auto;
            display: block;
        }
        .company-name {
            font-size: 9.5pt;
            font-weight: bold;
            margin: 0;
        }
        .small {
            font-size: 6.6pt;
            color: #374151;
        }
        .divider {
            border-top: 1px dashed #4B5563;
            margin: 5pt 0;
        }
        .title-box {
            border: 1px solid #111827;
            padding: 3.5pt;
            text-align: center;
            margin: 4pt 0;
        }
        .doc-number {
            font-size: 10pt;
            font-weight: bold;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td {
            vertical-align: top;
            padding: 1pt 0;
        }
        .items-table th {
            border-top: 1px solid #111827;
            border-bottom: 1px solid #111827;
            padding: 2pt 1pt;
            font-size: 6.7pt;
            text-align: left;
        }
        .items-table td {
            border-bottom: 0.5pt dotted #9CA3AF;
            padding: 2pt 1pt;
            font-size: 6.9pt;
        }
        .total-row td {
            padding-top: 3pt;
            font-size: 8.6pt;
            font-weight: bold;
            border-top: 1px solid #111827;
        }
        .footer {
            margin-top: 7pt;
            text-align: center;
            font-size: 6.4pt;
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
        <div class="small">{{ $invoice->branch->code }} — {{ $invoice->branch->name }}</div>
        <div class="small">{{ $invoice->branch->address ?: $company->address }}</div>
        @if ($invoice->branch->phone || $company->phone)
            <div class="small">Tel.: {{ $invoice->branch->phone ?: $company->phone }}</div>
        @endif
    </div>

    <div class="title-box">
        <div class="small bold">{{ $documentTitle }}</div>
        <div class="doc-number mono">{{ $invoice->full_number }}</div>
    </div>

    <table>
        <tr>
            <td class="bold" style="width: 34%;">Emisión:</td>
            <td class="mono">{{ $issuedAtFormatted }}</td>
        </tr>
        <tr>
            <td class="bold">Cliente:</td>
            <td>{{ $invoice->client_name }}</td>
        </tr>
        <tr>
            <td class="bold">Doc.:</td>
            <td class="mono">{{ strtoupper($invoice->client_document_type->value) }} {{ $invoice->client_document_number }}</td>
        </tr>
        @if ($invoice->serviceOrder)
            <tr>
                <td class="bold">Orden:</td>
                <td class="mono">{{ $invoice->serviceOrder->order_code }}</td>
            </tr>
            <tr>
                <td class="bold">Placa:</td>
                <td class="mono">{{ $invoice->serviceOrder->vehicle->plate ?? 'SIN PLACA' }}</td>
            </tr>
        @endif
        <tr>
            <td class="bold">Pago:</td>
            <td>
                {{ $paymentStatusLabel }}
                @if ($creditDueLabel)
                    <br><span class="bold">{{ $creditDueLabel }}</span>
                @endif
            </td>
        </tr>
    </table>

    <div class="divider"></div>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 18%;">Cant.</th>
                <th style="width: 56%;">Descripción</th>
                <th style="width: 26%;" class="right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoice->items as $item)
                <tr>
                    <td class="mono">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
                    <td>
                        {{ $item->description }}
                        @if ($item->is_warranty_covered)
                            <div class="small bold">[GARANTÍA / SEGURO]</div>
                        @endif
                    </td>
                    <td class="right mono">{{ $item->line_total }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="center small">Sin conceptos facturables</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table style="margin-top: 4pt;">
        @if ($invoice->discount_total !== '0.00')
            <tr>
                <td>Descuento:</td>
                <td class="right mono">{{ $currencySymbol }} {{ $invoice->discount_total }}</td>
            </tr>
        @endif
        @if ($discriminatesIgv)
            <tr>
                <td>Op. Gravada:</td>
                <td class="right mono">{{ $currencySymbol }} {{ $invoice->taxable_amount }}</td>
            </tr>
            <tr>
                <td>IGV ({{ rtrim(rtrim($invoice->tax_rate_percent, '0'), '.') }}%):</td>
                <td class="right mono">{{ $currencySymbol }} {{ $invoice->tax_amount }}</td>
            </tr>
        @endif
        <tr class="total-row">
            <td>TOTAL:</td>
            <td class="right mono">{{ $currencySymbol }} {{ $invoice->total }}</td>
        </tr>
    </table>

    <div class="divider"></div>

    <div class="footer">
        @if ($relatedFullNumber)
            <div class="bold">Ref.: {{ $relatedFullNumber }} (Mot. {{ $invoice->sunat_note_reason_code }})</div>
        @endif
        @if ($isInternalNote)
            <div>Documento interno de taller. No válido para crédito fiscal SUNAT.</div>
        @elseif ($isElectronic)
            @if ($qrDataUri !== null)
                <div style="margin: 5pt auto;">
                    <img src="{{ $qrDataUri }}" alt="QR SUNAT" style="width: 74pt; height: 74pt; display: block; margin: 0 auto;">
                </div>
            @endif
            @if ($digestHash)
                <div class="mono" style="font-size: 5.8pt; word-break: break-all;">Hash: {{ $digestHash }}</div>
            @endif
            <div style="margin-top: 2pt;">Representación impresa de {{ $documentTitle }}.</div>
        @endif
        @if ($company->receipt_footer)
            <div style="margin-top: 3pt;">{{ $company->receipt_footer }}</div>
        @endif
        <div style="margin-top: 3pt;">Atendido por: {{ $invoice->issuer->name }}</div>
    </div>
</body>
</html>
