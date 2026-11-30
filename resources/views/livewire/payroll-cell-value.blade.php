@php
    $value = $row['cells'][$key] ?? null;
    $display = $key === 'seniority_percent' && $value !== null ? $value . ' %' : $value;
@endphp

@if ($key === 'other_bonuses' && ($row['commission_amount'] ?? null) !== null)
    <span title="Importe del Excel de comisiones">{{ $display }}</span>
@elseif ($canEdit && \App\Services\GeneratedPayrollWorkbook::isEditable($key))
    <button type="button" @class(['workforce-payroll-cell-editor', 'workforce-payroll-cell-manual' => isset($row['inputs'][$key])])
        aria-label="Editar {{ $label }} de {{ $row['cells']['name'] }}"
        wire:click="mountAction('editCell', { employee: {{ $row['employee_id'] }}, field: '{{ $key }}' })">
        {{ $display ?? '—' }}
    </button>
@else
    {{ $display }}
@endif
