<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boletas de pago {{ $period }}</title>
    <style>
        @page { margin: 9mm; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5pt; font-style: italic; color: #000; }
        .slip + .slip { page-break-before: always; }
        .brand { height: 55pt; padding-left: 8pt; }
        .brand img { width: 72pt; }
        h1 { margin: 0; border: .75pt solid #000; background: #f2dddd; text-align: center; font-size: 10pt; line-height: 15pt; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; }
        th, td { padding: 1pt 3pt; line-height: 10pt; vertical-align: top; }
        .column-widths td { padding: 0; height: 0; line-height: 0; }
        th { text-align: left; }
        .period { text-align: center; font-size: 10pt; }
        .period-title { text-decoration: underline; }
        .identity { margin-bottom: 9pt; }
        .identity-text { word-wrap: break-word; }
        .identity-text-long { font-size: 7.5pt; line-height: 9pt; }
        .money { text-align: right; white-space: nowrap; padding-right: 4pt; }
        .amounts, .signatures { border: .75pt solid #000; }
        .section-title { text-decoration: underline; font-weight: normal; }
        .totals { border-top: .75pt solid #000; }
        .net { border-top: .75pt solid #000; border-left: .75pt solid #000; }
        .signatures { margin-top: 12pt; text-align: center; }
        .signatures td { width: 50%; padding-top: 18pt; }
        .signature-line { width: 60%; border-top: .75pt dotted #000; margin: 0 auto 4pt; }
        .slip-compact .brand { height: 44pt; }
        .slip-compact .brand img { width: 55pt; }
        .slip-compact .identity { margin-bottom: 5pt; }
        .slip-compact th, .slip-compact td { padding-top: .5pt; padding-bottom: .5pt; }
        .slip-compact .signatures { margin-top: 7pt; }
        .slip-compact .signatures td { padding-top: 11pt; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => is_numeric($value) ? number_format((float) $value, 2, '.', ',') : '—';
    $date = fn ($value) => filled($value) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $value)?->format('d/m/Y') : '—';
    $earnings = [
        'SUELDO BÁSICO' => 'basic', 'BONO DE ANTIGÜEDAD' => 'seniority', 'HORAS EXTRAS' => 'extra_pay',
        'COMISIONES' => 'commissions', 'OTROS BONOS' => 'other_bonuses', 'REINTEGRO' => 'refund',
    ];
    $withholding = [
        'SUELDO BÁSICO' => ['APORTE AFP’S', 'afp'], 'BONO DE ANTIGÜEDAD' => ['RC-IVA', 'rc_iva'],
        'OTROS BONOS' => ['OTROS DESCUENTOS', 'other'], 'REINTEGRO' => ['ANTICIPO', 'advance'],
    ];
@endphp
@foreach ($rows as $cells)
    @php
        $longName = mb_strlen($cells['name']) > 120;
        $longPosition = mb_strlen($cells['position'] ?? '') > 120;
    @endphp
    <section @class(['slip', 'slip-compact' => $longName || $longPosition])>
        <div class="brand"><img src="data:image/jpeg;base64,{{ $logo }}" alt="LATCO Universal"></div>
        <h1>BOLETA DE PAGO DE SUELDOS Y SALARIOS</h1>
        <table class="identity">
            <tr class="column-widths" aria-hidden="true">
                <td style="width:23%"></td><td style="width:12%"></td><td style="width:26%"></td><td style="width:22%"></td><td style="width:17%"></td>
            </tr>
            <tr><td class="period period-title" colspan="5">MES {{ mb_strtoupper($period) }}</td></tr>
            <tr>
                <td></td><td>{{ $cells['number'] ?? $cells['code'] ?? '—' }}</td>
                <td class="period">(En Bolivianos)</td><td colspan="2"></td>
            </tr>
            <tr><th>NOMBRE</th><td colspan="4" @class(['identity-text', 'identity-text-long' => $longName])>{{ $cells['name'] }}</td></tr>
            <tr><th>CARGO</th><td colspan="4" @class(['identity-text', 'identity-text-long' => $longPosition])>{{ $cells['position'] ?? '—' }}</td></tr>
            <tr><th>C. I.</th><td colspan="2">{{ $cells['document'] ?? '—' }}</td><th>HABER BÁSICO</th><td class="money">{{ $money($cells['salary'] ?? null) }}</td></tr>
            <tr><th>FECHA DE INGRESO</th><td colspan="2">{{ $date($cells['hire_date'] ?? null) }}</td><th>DÍAS TRABAJADOS</th><td class="money">{{ $cells['worked_days'] ?? '—' }}</td></tr>
            <tr><th>CÓDIGO RC-IVA</th><td colspan="2">{{ $cells['tax_code'] ?? '—' }}</td><th>CR. FISCAL</th><td class="money">{{ $money($cells['tax_credit'] ?? null) }}</td></tr>
        </table>
        <table class="amounts">
            <tr class="column-widths" aria-hidden="true">
                <td style="width:32%"></td><td style="width:18%"></td><td style="width:32%"></td><td style="width:18%"></td>
            </tr>
            <tr><th>DÍAS PAGADOS</th><td class="money">{{ $cells['paid_days'] ?? '—' }}</td><td colspan="2"></td></tr>
            <tr><td colspan="2"></td><th class="section-title" colspan="2">RETENCIONES</th></tr>
            @foreach ($earnings as $label => $field)
                <tr>
                    <th>{{ $label }}</th><td class="money">{{ $money($cells[$field] ?? null) }}</td>
                    @if (isset($withholding[$label]))
                        <th>{{ $withholding[$label][0] }}</th><td class="money">{{ $money($cells[$withholding[$label][1]] ?? null) }}</td>
                    @elseif ($field === 'extra_pay')
                        <th class="section-title" colspan="2">DESCUENTOS</th>
                    @else
                        <td colspan="2"></td>
                    @endif
                </tr>
            @endforeach
            @foreach (['BONO DE PRODUCCIÓN' => 'production_bonus', 'DOMINICALES' => 'sunday_pay'] as $label => $field)
                @if (is_numeric($cells[$field] ?? null) && (float) $cells[$field] !== 0.0)
                    <tr><th>{{ $label }}</th><td class="money">{{ $money($cells[$field]) }}</td><td colspan="2"></td></tr>
                @endif
            @endforeach
            @if (is_numeric($cells['absence_discount'] ?? null) && (float) $cells['absence_discount'] !== 0.0)
                <tr><td colspan="2"></td><th>DESCUENTO POR FALTAS</th><td class="money">{{ $money($cells['absence_discount']) }}</td></tr>
            @endif
            <tr class="totals"><th>TOTAL GANADO</th><td class="money">{{ $money($cells['gross']) }}</td><th>TOTAL DESCUENTOS</th><td class="money">{{ $money($cells['deductions']) }}</td></tr>
            <tr><td colspan="2"></td><th>TOTAL A PAGAR</th><td class="money net">{{ $money($cells['net']) }}</td></tr>
        </table>
        <table class="signatures">
            <tr><td><div class="signature-line"></div>DPTO TTHH</td><td><div class="signature-line"></div>RECIBÍ CONFORME</td></tr>
        </table>
    </section>
@endforeach
</body>
</html>
