<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Boleta de Traslado {{ $transfer->transfer_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            margin: 0;
            padding: 24px;
            background: #f8fafc;
            color: #0f172a;
        }
        .sheet {
            max-width: 760px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 28px 32px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }
        .company-name { font-size: 18px; font-weight: 700; margin: 0 0 4px; }
        .company-meta { font-size: 12px; color: #475569; margin: 2px 0; }
        .doc-box {
            border: 2px solid #0f172a;
            border-radius: 6px;
            padding: 10px 16px;
            text-align: center;
            min-width: 210px;
        }
        .doc-title { font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #334155; }
        .doc-number { font-size: 20px; font-weight: 800; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; margin-top: 4px; }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 24px;
            margin-bottom: 22px;
            font-size: 13px;
        }
        .meta-label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 2px; }
        .meta-value { font-weight: 600; color: #0f172a; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            margin-bottom: 20px;
        }
        th {
            text-align: left;
            background: #f1f5f9;
            color: #334155;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 10px 12px;
            border-bottom: 1px solid #cbd5e1;
        }
        td {
            padding: 10px 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .right { text-align: right; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .notes {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 13px;
            margin-bottom: 28px;
        }
        .signatures {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 32px;
            margin-top: 48px;
            font-size: 12px;
            text-align: center;
            color: #475569;
        }
        .sig-line {
            border-top: 1px solid #64748b;
            padding-top: 6px;
        }
        .actions {
            max-width: 760px;
            margin: 0 auto 16px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .btn {
            appearance: none;
            border: 1px solid #0f172a;
            background: #0f172a;
            color: #ffffff;
            padding: 9px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-outline {
            background: #ffffff;
            color: #0f172a;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { border: none; padding: 0; max-width: 100%; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('inventory.index') }}" class="btn btn-outline">Volver a inventario</a>
        <button type="button" class="btn" onclick="window.print()">Imprimir boleta</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <p class="company-name">{{ $company->trade_name }}</p>
                <p class="company-meta">{{ $company->business_name }}</p>
                <p class="company-meta">RUC: {{ $company->ruc }}</p>
                <p class="company-meta">{{ $company->address }}</p>
            </div>
            <div class="doc-box">
                <div class="doc-title">Boleta de Traslado</div>
                <div class="doc-number">#{{ $transfer->transfer_number }}</div>
            </div>
        </div>

        <div class="meta-grid">
            <div>
                <div class="meta-label">Sede origen</div>
                <div class="meta-value">{{ $transfer->sourceBranch->code }} — {{ $transfer->sourceBranch->name }}</div>
            </div>
            <div>
                <div class="meta-label">Sede destino</div>
                <div class="meta-value">{{ $transfer->destinationBranch->code }} — {{ $transfer->destinationBranch->name }}</div>
            </div>
            <div>
                <div class="meta-label">Fecha y hora exacta</div>
                <div class="meta-value mono">{{ $transferredAtFormatted }}</div>
            </div>
            <div>
                <div class="meta-label">Usuario responsable</div>
                <div class="meta-value">{{ $transfer->creator->name }} ({{ $transfer->creator->email }})</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Producto / Repuesto</th>
                    <th class="right">Cantidad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($transfer->items as $item)
                    <tr>
                        <td class="mono">{{ $item->product->sku }}</td>
                        <td>{{ $item->product->name }}</td>
                        <td class="right mono"><strong>{{ rtrim(rtrim($item->quantity, '0'), '.') }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($transfer->notes)
            <div class="notes">
                <strong>Observaciones:</strong> {{ $transfer->notes }}
            </div>
        @endif

        <div class="signatures">
            <div class="sig-line">Entregado por (Sede origen)</div>
            <div class="sig-line">Recibido por (Sede destino)</div>
        </div>
    </div>
</body>
</html>
