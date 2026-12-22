const form = document.querySelector('#leave-form');
const field = (name) => form.elements.namedItem(name);
const employeeResults = document.querySelector('#leave-employee-results');
const employeeSelected = document.querySelector('#leave-employee-selected');
const previewStatus = document.querySelector('#leave-preview-status');
const previewTable = document.querySelector('#leave-preview-table');
const previewDays = document.querySelector('#leave-preview-days');
const submit = document.querySelector('#leave-submit');
const halfDays = new Set([...form.querySelectorAll('[data-initial-half-day]')].map((input) => {
    input.remove();
    return input.value;
}));
let employeeSearch;
let previewRequest;
let searchTimer;

async function get(url, params, signal) {
    const target = new URL(url, window.location.origin);
    target.search = params;
    const response = await fetch(target, {signal, headers: {Accept: 'application/json'}});
    const data = await response.json();
    if (!response.ok) {
        throw new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message);
    }
    return data;
}

function setReasons(selected) {
    const type = window.leaveFormData.types.find((item) => String(item.id) === field('request_type_id').value);
    field('reason_id').replaceChildren(new Option('Seleccionar', ''));
    for (const reason of (type?.reasons ?? [])) {
        field('reason_id').add(new Option(reason.name, reason.id, false, String(reason.id) === String(selected)));
    }
}

function setSubmitDisabled(disabled) {
    submit.disabled = disabled;
    submit.classList.toggle('fi-disabled', disabled);
    if (disabled) submit.setAttribute('aria-disabled', 'true');
    else submit.removeAttribute('aria-disabled');
}

async function preview() {
    previewRequest?.abort();
    const controller = new AbortController();
    previewRequest = controller;
    const start = field('start_date').value;
    const end = field('end_date').value;
    const employee = field('employee_id').value;
    setSubmitDisabled(true);
    previewTable.hidden = true;
    previewDays.replaceChildren();
    if (!employee || !start || !end) {
        previewStatus.textContent = 'Selecciona un empleado y las fechas para calcular los días.';
        return;
    }
    previewStatus.textContent = 'Calculando días…';
    const parameters = new URLSearchParams({employee_id: employee, start_date: start, end_date: end});
    for (const day of halfDays) {
        if (day < start || day > end) halfDays.delete(day);
        else parameters.append('half_days[]', day);
    }
    try {
        const result = await get(form.dataset.preview, parameters, controller.signal);
        if (controller.signal.aborted) return;
        const portions = {full: 'Día completo', half: 'Medio día', excluded: 'Excluido'};
        for (const day of result.days) {
            const row = previewDays.insertRow();
            for (const text of [day.date, ({holiday: 'Feriado', sunday: 'Domingo'})[day.reason] ?? portions[day.portion], day.charge]) {
                row.insertCell().textContent = text;
            }
            const adjustment = row.insertCell();
            if (day.portion !== 'excluded' && ![0, 6].includes(new Date(day.date + 'T12:00:00').getDay())) {
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.name = 'half_days[]';
                checkbox.value = day.date;
                checkbox.checked = halfDays.has(day.date);
                checkbox.setAttribute('aria-label', 'Medio día el ' + day.date);
                checkbox.addEventListener('change', () => {
                    if (checkbox.checked) halfDays.add(day.date);
                    else halfDays.delete(day.date);
                    preview();
                });
                adjustment.append(checkbox);
            }
        }
        previewTable.hidden = false;
        const missing = result.missing_years ?? [];
        previewStatus.textContent = result.total + ' días solicitados.' +
            (missing.length ? ' Sin calendario de feriados para ' + missing.join(', ') + '.' : '');
        setSubmitDisabled(false);
    } catch (error) {
        if (error.name !== 'AbortError') previewStatus.textContent = error.message || 'No se pudo calcular el resumen.';
    }
}

field('employee_search').addEventListener('input', () => {
    clearTimeout(searchTimer);
    employeeSearch?.abort();
    employeeResults.replaceChildren();
    field('employee_id').value = '';
    employeeSelected.textContent = '';
    halfDays.clear();
    preview();
    const query = field('employee_search').value.trim();
    if (query.length < 2) return;
    searchTimer = setTimeout(async () => {
        const controller = new AbortController();
        employeeSearch = controller;
        try {
            const employees = await get(form.dataset.employees, new URLSearchParams({q: query}), controller.signal);
            if (controller.signal.aborted) return;
            for (const employee of employees) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'workforce-link';
                button.textContent = employee.code + ' · ' + employee.name;
                button.addEventListener('click', () => {
                    field('employee_id').value = employee.id;
                    field('employee_search').value = employee.name;
                    employeeSelected.textContent = [employee.name, employee.position, employee.area, employee.branch].filter(Boolean).join(' · ');
                    employeeResults.replaceChildren();
                    preview();
                });
                employeeResults.append(button);
            }
            if (!employees.length) employeeSelected.textContent = 'No se encontraron empleados.';
        } catch (error) {
            if (error.name !== 'AbortError') employeeSelected.textContent = error.message || 'No se pudo buscar.';
        }
    }, 250);
});
field('request_type_id').addEventListener('change', () => setReasons(null));
field('start_date').addEventListener('change', () => {
    if (field('end_date').value < field('start_date').value) {
        field('end_date').value = field('start_date').value;
        field('end_date').dispatchEvent(new Event('input', { bubbles: true }));
    }
    preview();
});
field('end_date').addEventListener('change', preview);
form.addEventListener('submit', (event) => {
    if (submit.disabled || !window.confirm(form.dataset.confirm)) event.preventDefault();
});
setReasons(window.leaveFormData.reason);
preview();
