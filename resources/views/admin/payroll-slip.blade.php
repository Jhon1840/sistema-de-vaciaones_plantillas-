<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boletas de pago {{ $period }}</title>
    <style>
        @page { margin: 12mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; font-style: italic; color: #000; }
        .slip + .slip { page-break-before: always; }
        .brand { height: 70pt; padding-left: 12pt; }
        .brand img { width: 82pt; }
        h1 { margin: 0; border: .75pt solid #000; background: #f2dddd; text-align: center; font-size: 11pt; line-height: 15pt; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; }
        th, td { padding: 1pt 2pt; line-height: 13pt; vertical-align: top; }
        .column-widths td { padding: 0; height: 0; line-height: 0; }
        th { text-align: left; }
        .period { text-align: center; font-size: 10pt; }
        .period-title { text-decoration: underline; }
        .identity { margin-bottom: 13pt; }
        .money { text-align: right; white-space: nowrap; padding-right: 4pt; }
        .amounts, .signatures { border: .75pt solid #000; }
        .section-title { text-decoration: underline; font-weight: normal; }
        .net { border-top: .75pt solid #000; border-left: .75pt solid #000; }
        .signatures { margin-top: 14pt; text-align: center; }
        .signatures td { width: 50%; padding-top: 23pt; }
        .signature-line { width: 60%; border-top: .75pt dotted #000; margin: 0 auto 4pt; }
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
    <section class="slip">
        <div class="brand"><img src="data:image/jpeg;base64,{{ $logo }}" alt="LATCO Universal"></div>
        <h1>BOLETA DE PAGO DE SUELDOS Y SALARIOS</h1>
        <table class="identity">
            <tr class="column-widths" aria-hidden="true">
                <td style="width:20%"></td><td style="width:13%"></td><td style="width:34%"></td><td style="width:19%"></td><td style="width:14%"></td>
            </tr>
            <tr><td class="period period-title" colspan="5">MES {{ mb_strtoupper($period) }}</td></tr>
            <tr>
                <td></td><td>{{ $cells['number'] ?? $cells['code'] ?? '—' }}</td>
                <td class="period">(En Bolivianos)</td><td colspan="2"></td>
            </tr>
            <tr><th>NOMBRE</th><td colspan="2">{{ $cells['name'] }}</td><th>HABER BÁSICO</th><td class="money">{{ $money($cells['salary'] ?? null) }}</td></tr>
            <tr><th>C. I.</th><td colspan="2">{{ $cells['document'] ?? '—' }}</td><th>DÍAS TRABAJADOS</th><td class="money">{{ $cells['worked_days'] ?? '—' }}</td></tr>
            <tr><th>CARGO</th><td colspan="2">{{ $cells['position'] ?? '—' }}</td><th>CÓDIGO RC-IVA</th><td class="money">{{ $cells['tax_code'] ?? '—' }}</td></tr>
            <tr><th>FECHA DE INGRESO</th><td colspan="2">{{ $date($cells['hire_date'] ?? null) }}</td><th>CR. FISCAL</th><td class="money">{{ $money($cells['tax_credit'] ?? null) }}</td></tr>
        </table>
        <table class="amounts">
            <tr class="column-widths" aria-hidden="true">
                <td style="width:29%"></td><td style="width:12%"></td><td style="width:5%"></td><td style="width:21%"></td><td style="width:19%"></td><td style="width:14%"></td>
            </tr>
            <tr><th>DÍAS PAGADOS</th><td class="money">{{ $cells['paid_days'] ?? '—' }}</td><td colspan="4"></td></tr>
            <tr><td colspan="3"></td><th class="section-title" colspan="3">RETENCIONES</th></tr>
            @foreach ($earnings as $label => $field)
                <tr>
                    <th>{{ $label }}</th><td class="money">{{ $money($cells[$field] ?? null) }}</td><td></td>
                    @if (isset($withholding[$label]))
                        <th>{{ $withholding[$label][0] }}</th><td class="money">{{ $money($cells[$withholding[$label][1]] ?? null) }}</td><td></td>
                    @elseif ($field === 'extra_pay')
                        <th class="section-title" colspan="3">DESCUENTOS</th>
                    @else
                        <td colspan="3"></td>
                    @endif
                </tr>
            @endforeach
            @foreach (['BONO DE PRODUCCIÓN' => 'production_bonus', 'DOMINICALES' => 'sunday_pay'] as $label => $field)
                @if (is_numeric($cells[$field] ?? null) && (float) $cells[$field] !== 0.0)
                    <tr><th>{{ $label }}</th><td class="money">{{ $money($cells[$field]) }}</td><td colspan="4"></td></tr>
                @endif
            @endforeach
            @if (is_numeric($cells['absence_discount'] ?? null) && (float) $cells['absence_discount'] !== 0.0)
                <tr><td colspan="3"></td><th>DESCUENTO POR FALTAS</th><td class="money">{{ $money($cells['absence_discount']) }}</td><td></td></tr>
            @endif
            <tr><td colspan="6">&nbsp;</td></tr>
            <tr><th>TOTAL GANADO</th><td class="money">{{ $money($cells['gross']) }}</td><td></td><th>TOTAL DESCUENTOS</th><td class="money">{{ $money($cells['deductions']) }}</td><td></td></tr>
            <tr><td colspan="4"></td><th>TOTAL A PAGAR</th><td class="money net">{{ $money($cells['net']) }}</td></tr>
        </table>
        <table class="signatures">
            <tr><td><div class="signature-line"></div>DPTO RRHH</td><td><div class="signature-line"></div>RECIBÍ CONFORME</td></tr>
        </table>
    </section>
@endforeach
</body>
</html>
