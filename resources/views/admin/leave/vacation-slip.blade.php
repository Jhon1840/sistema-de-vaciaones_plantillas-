<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta de vacaciones {{ $record->request_no }}</title>
    <style>
        @page { margin: 7pt 34pt 30pt 20pt; }
        body { margin: 0; color: #000; font: 7.2pt "DejaVu Serif", serif; line-height: 1.16; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { vertical-align: top; }
        h1, h2 { margin: 0; }
        h1 { font-size: 11pt; }
        h2 { font-size: 10.5pt; }
        .masthead { margin-bottom: 19pt; }
        .masthead td { padding: 0; }
        .logo-cell { width: 13%; text-align: center; }
        .company { width: 27%; }
        .company strong { font-size: 8pt; }
        .company p { font-size: 6.5pt; margin: 4pt 0 0; }
        .document { width: 43%; text-align: center; }
        .number { display: block; margin-top: 2pt; font-size: 9pt; overflow-wrap: break-word; }
        .issued { font-size: 6.5pt; padding-left: 3pt; }
        .section { margin-bottom: 9pt; }
        .section h2 { margin-left: 1pt; }
        .box { border: .65pt solid #000; padding: 6pt 12pt; }
        .employee-box { min-height: 81pt; }
        .request-box { min-height: 76pt; margin-bottom: 5pt; }
        .fields { table-layout: auto; }
        .fields th { text-align: left; font-weight: normal; width: 107pt; white-space: nowrap; }
        .fields td, .fields th { padding: 0 2pt .75pt 0; overflow-wrap: break-word; }
        .request-columns > tbody > tr > td { width: 50%; padding: 0; }
        .extended-comment { margin-bottom: 6pt; }
        .extended-comment p { margin: 3pt 0 0; overflow-wrap: break-word; }
        .days { width: 200pt; font-size: 6.8pt; }
        .days th { border: .65pt solid #000; padding: 2pt; }
        .days td { padding: 1pt 2pt; }
        .days td:first-child { text-align: center; }
        .quantity { text-align: right; }
        .total-label { text-align: right; }
        .total-value { border-top: .65pt solid #000; }
        .signatures { margin-top: 61pt; text-align: center; page-break-inside: avoid; }
        .signatures td { width: 33.33%; padding: 0 7pt; }
        .signature-line { width: 108pt; border-top: .65pt dashed #000; margin: 0 auto 3pt; }
        .signatures p { margin: 3pt 0 0; overflow-wrap: break-word; }
        .footer { position: fixed; left: 0; right: 0; bottom: -6pt; font-size: 6pt; }
        .footer td { padding-top: 5pt; border-top: .65pt solid #000; }
        .footer td:last-child { text-align: right; }
    </style>
</head>
<body>
    @php
        $decimal = fn ($value) => $value === null ? '—' : number_format((float) $value, 2, ',', '.');
        $extendedComment = mb_strlen($record->applicant_comment ?? '') > 100;
    @endphp

    <table class="footer">
        <tr><td>Usr: {{ $printedBy }}</td><td>Tx:RH601</td></tr>
    </table>

    <table class="masthead">
        <tr>
            <td class="logo-cell">
                @if ($record->company_code === 'LATCO')
                    <img src="data:image/jpeg;base64,{{ $logo }}" alt="LATCO" width="48pt" height="33pt">
                @endif
            </td>
            <td class="company">
                <strong>{{ $record->company_name }}</strong>
                @if ($record->company_code === 'LATCO')
                    <p>Calle 25 de mayo, Nro. 437, Barrio Los Bosques UV:110 Mza:24</p>
                    <p>357 7732 - 60000307</p>
                @endif
            </td>
            <td class="document">
                <h1>SOLICITUD DE VACACIÓN</h1>
                <strong class="number">Nro. {{ $record->request_no }}</strong>
            </td>
            <td class="issued">
                <strong>Fecha:</strong> {{ $printedAt->format('d/m/Y') }}<br>
                <strong>Hora:</strong> {{ $printedAt->format('H:i') }}
            </td>
        </tr>
    </table>

    <div class="section">
        <h2>Empleado</h2>
        <div class="box employee-box">
            <table class="fields">
                @foreach ([
                    'CÓDIGO' => $record->employee_code,
                    'NOMBRE Y APELLIDOS' => $record->employee_name,
                    'FECHA DE INGRESO' => $formatDate($record->hire_date),
                    'ANTIGÜEDAD' => $seniority,
                    'CARGO' => $record->position_name,
                    'ÁREA' => $record->area_name,
                    'SUCURSAL' => $record->branch_name,
                ] as $label => $value)
                    <tr><th scope="row">{{ $label }}</th><td>{{ $value ?? '—' }}</td></tr>
                @endforeach
            </table>
        </div>
    </div>

    <h2>Solicitud</h2>
    <div class="box request-box">
        <table class="request-columns">
            <tbody><tr>
                <td>
                    <table class="fields">
                        <tr><th scope="row">ESTADO</th><td>Aprobada</td></tr>
                        <tr><th scope="row">FECHA DE SOLICITUD</th><td>{{ $formatDate($record->submitted_at) }}</td></tr>
                        <tr><th scope="row">FECHA DE APROBACIÓN</th><td>{{ $formatDate($record->decided_at) }}</td></tr>
                        <tr><th scope="row">FECHA INICIO</th><td>{{ $formatDate($record->start_date) }}</td></tr>
                        <tr><th scope="row">FECHA FINAL</th><td>{{ $formatDate($record->end_date) }}</td></tr>
                    </table>
                </td>
                <td>
                    <table class="fields">
                        <tr><th scope="row">VACACIÓN GANADA</th><td>{{ $decimal($balances['earned'] ?? null) }}</td></tr>
                        <tr><th scope="row">VACACIÓN TOMADA</th><td>{{ $decimal($balances['used'] ?? null) }}</td></tr>
                        <tr><th scope="row">SALDO VACACIÓN</th><td>{{ $decimal($balances['balance'] ?? null) }}</td></tr>
                        <tr><th scope="row">TIEMPO SOLICITADO</th><td>{{ $decimal($record->requested_days) }} días</td></tr>
                        <tr><th scope="row">COMENTARIO</th><td>{{ $extendedComment ? 'Ver comentario debajo' : ($record->applicant_comment ?? '—') }}</td></tr>
                    </table>
                </td>
            </tr></tbody>
        </table>
    </div>

    @if ($extendedComment)
        <div class="box extended-comment">
            <strong>Comentario</strong>
            <p>{{ $record->applicant_comment }}</p>
        </div>
    @endif

    <table class="days">
        <thead><tr><th scope="col" style="width: 60pt">FECHA</th><th scope="col" style="width: 80pt">DÍA</th><th scope="col">CANTIDAD</th></tr></thead>
        <tbody>
            @foreach ($days as $day)
                <tr><td>{{ $day['date'] }}</td><td>{{ $day['weekday'] }}</td><td class="quantity">{{ $decimal($day['charge']) }}</td></tr>
            @endforeach
            <tr><td colspan="2" class="total-label"><strong>TOTALES</strong></td><td class="quantity total-value">{{ $decimal($record->requested_days) }}</td></tr>
        </tbody>
    </table>

    <table class="signatures">
        <tr>
            <td><div class="signature-line"></div>SOLICITANTE<p>{{ $record->employee_name }}</p></td>
            <td><div class="signature-line"></div>AUTORIZADO POR<p>{{ $record->approver_name ?? '—' }}</p></td>
            <td><div class="signature-line"></div>RECURSOS HUMANOS</td>
        </tr>
    </table>
</body>
</html>
