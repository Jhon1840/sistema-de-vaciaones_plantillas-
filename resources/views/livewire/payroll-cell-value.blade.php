@php
    $value = $row['cells'][$key] ?? null;
    $editable = $canEdit && \App\Services\GeneratedPayrollWorkbook::isEditable($key);
    if (($editable || in_array($key, ['salary', 'basic', 'extra_pay', 'gross', 'afp', 'absence_discount', 'other', 'deductions', 'net'], true)) && $key !== 'number' && \App\Services\GeneratedPayrollWorkbook::cellInputType($key) === 'number' && is_numeric($value)) {
        $value = (string) \Brick\Math\BigDecimal::of($value)->toScale(2, \Brick\Math\RoundingMode::HalfUp);
    }
    $display = $key === 'seniority_percent' && $value !== null ? $value . ' %' : $value;
@endphp

@if ($editable)
    <button type="button" @class(['workforce-payroll-cell-editor', 'workforce-payroll-cell-manual' => isset($row['inputs'][$key])])
        aria-label="Editar {{ $label }} de {{ $row['cells']['name'] }}"
        wire:click="mountAction('editCell', { employee: {{ $row['employee_id'] }}, field: '{{ $key }}' })">
        {{ $display ?? '—' }}
    </button>
@else
    {{ $display }}
@endif
