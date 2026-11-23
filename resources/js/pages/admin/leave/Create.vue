<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DatePickerField from '@/components/form/DatePickerField.vue';
import TimePickerField from '@/components/form/TimePickerField.vue';

type Employee = {
    id: number;
    name: string;
    code: string;
    position: string;
    area: string;
    branch: string;
};
type PreviewDay = {
    date: string;
    portion: string;
    charge: number | string;
    reason: string;
};
const props = defineProps<{
    types: {
        id: number;
        name: string;
        reasons: { id: number; name: string }[];
    }[];
    approvers: { id: number; name: string }[];
    today: string;
}>();
const form = useForm({
    employee_id: '',
    request_type_id: '',
    reason_id: '',
    approver_user_id: '',
    start_date: props.today,
    end_date: props.today,
    start_time: '',
    end_time: '',
    half_days: [] as string[],
    applicant_comment: '',
});
const employees = ref<Employee[]>([]);
const selected = ref<Employee | null>(null);
const query = ref('');
const preview = ref<PreviewDay[]>([]);
const total = ref(0);
const missingYears = ref<number[]>([]);
const lookupError = ref('');
const previewError = ref('');
const lookupLoading = ref(false);
const previewLoading = ref(false);
const warning = ref(false);
const errors = ref<Record<string, string>>({});
let lookupSequence = 0,
    previewSequence = 0;
let lookupTimer: ReturnType<typeof setTimeout> | undefined;
const reasons = computed(
    () =>
        props.types.find((t) => String(t.id) === form.request_type_id)
            ?.reasons ?? [],
);
const eligibleDates = computed(() =>
    preview.value.filter((d) => {
        const weekday = new Date(`${d.date}T12:00:00`).getDay();
        return weekday >= 1 && weekday <= 6 && weekday !== 0;
    }),
);
watch(query, (value) => {
    clearTimeout(lookupTimer);
    const seq = ++lookupSequence;
    employees.value = [];
    lookupError.value = '';
    if (value.trim().length < 2) return;
    lookupTimer = setTimeout(async () => {
        lookupLoading.value = true;
        try {
            const response = await fetch(
                `/admin/leave/employees?q=${encodeURIComponent(value.trim())}`,
                { headers: { Accept: 'application/json' } },
            );
            if (!response.ok)
                throw new Error('No se pudo buscar colaboradores.');
            const rows = (await response.json()) as Employee[];
            if (seq === lookupSequence) employees.value = rows;
        } catch (e) {
            if (seq === lookupSequence)
                lookupError.value =
                    e instanceof Error ? e.message : 'Error de búsqueda.';
        } finally {
            if (seq === lookupSequence) lookupLoading.value = false;
        }
    }, 250);
});
watch(
    () => [form.start_date, form.end_date],
    () => {
        form.half_days = form.half_days.filter(
            (date) => date >= form.start_date && date <= form.end_date,
        );
    },
    { flush: 'sync' },
);
watch(
    () => [
        form.employee_id,
        form.start_date,
        form.end_date,
        form.half_days.join(','),
        form.request_type_id,
        form.reason_id,
    ],
    async () => {
        const seq = ++previewSequence;
        preview.value = [];
        total.value = 0;
        missingYears.value = [];
        previewError.value = '';
        if (
            !form.employee_id ||
            !form.start_date ||
            !form.end_date ||
            !form.reason_id
        ) {
            previewLoading.value = false;
            return;
        }
        previewLoading.value = true;
        try {
            const params = new URLSearchParams({
                employee_id: form.employee_id,
                start_date: form.start_date,
                end_date: form.end_date,
            });
            form.half_days.forEach((date) =>
                params.append('half_days[]', date),
            );
            const response = await fetch(`/admin/leave/preview?${params}`, {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                const problem = (await response.json().catch(() => null)) as {
                    errors?: Record<string, string[]>;
                } | null;
                throw new Error(
                    Object.values(problem?.errors ?? {}).flat()[0] ||
                        'No se pudo calcular el resumen. Revise las fechas.',
                );
            }
            const result = (await response.json()) as {
                days: PreviewDay[];
                total: number;
                missing_years: number[];
            };
            if (seq === previewSequence) {
                preview.value = result.days;
                total.value = Number(result.total);
                missingYears.value = result.missing_years ?? [];
            }
        } catch (e) {
            if (seq === previewSequence)
                previewError.value =
                    e instanceof Error ? e.message : 'Error al calcular días.';
        } finally {
            if (seq === previewSequence) previewLoading.value = false;
        }
    },
);
function choose(employee: Employee) {
    if (form.employee_id !== String(employee.id)) form.half_days = [];
    selected.value = employee;
    form.employee_id = String(employee.id);
    query.value = employee.name;
    employees.value = [];
}
function toggleHalf(date: string, checked: boolean) {
    form.half_days = checked
        ? [...form.half_days, date]
        : form.half_days.filter((d) => d !== date);
}
function setStartDate(date: string) {
    form.start_date = date;
    if (form.end_date < date) form.end_date = date;
}
function submit() {
    warning.value = true;
}
function confirmSubmit() {
    warning.value = false;
    form.post('/admin/leave', { onError: (value) => (errors.value = value) });
}
</script>
<template>
    <Head title="Nueva solicitud de ausencia" />
    <main class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6 lg:p-8">
        <header>
            <Link
                href="/admin/leave"
                class="text-sm text-muted-foreground underline"
                >← Solicitudes</Link
            >
            <p class="mt-4 text-sm font-medium text-muted-foreground">
                Talento Humano
            </p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                Nueva solicitud
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                La fecha de registro se asigna automáticamente: {{ today }}.
            </p>
        </header>
        <form class="space-y-5" @submit.prevent="submit">
            <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-6">
                <h2 class="font-semibold">Colaborador y solicitud</h2>
                <label class="block"
                    >Buscar empleado<input
                        v-model="query"
                        autocomplete="off"
                        class="mt-1 min-h-11 w-full rounded-md border bg-background px-3"
                        placeholder="Nombre o código"
                    /><span
                        v-if="lookupLoading"
                        class="text-sm text-muted-foreground"
                        >Buscando…</span
                    ><span
                        v-if="lookupError"
                        class="text-sm text-destructive"
                        >{{ lookupError }}</span
                    >
                    <ul
                        v-if="employees.length"
                        class="mt-2 divide-y rounded-md border"
                    >
                        <li v-for="e in employees" :key="e.id">
                            <button
                                type="button"
                                class="min-h-12 w-full px-3 text-left hover:bg-muted"
                                @click="choose(e)"
                            >
                                <span class="font-medium">{{ e.name }}</span
                                ><span
                                    class="ml-2 text-sm text-muted-foreground"
                                    >{{ e.code }} · {{ e.position }} ·
                                    {{ e.area }} · {{ e.branch }}</span
                                >
                            </button>
                        </li>
                    </ul></label
                >
                <div v-if="selected" class="rounded-lg bg-muted/60 p-3 text-sm">
                    <span class="font-medium">Seleccionado:</span>
                    {{ selected.name }} · {{ selected.position }} ·
                    {{ selected.area }} · {{ selected.branch }}
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label
                        >Tipo<select
                            v-model="form.request_type_id"
                            required
                            class="mt-1 min-h-11 w-full rounded-md border bg-background px-3"
                        >
                            <option value="">Seleccione un tipo</option>
                            <option
                                v-for="t in types"
                                :key="t.id"
                                :value="String(t.id)"
                            >
                                {{ t.name }}
                            </option></select
                        ><span class="text-sm text-destructive">{{
                            errors.request_type_id
                        }}</span></label
                    ><label
                        >Motivo<select
                            v-model="form.reason_id"
                            required
                            class="mt-1 min-h-11 w-full rounded-md border bg-background px-3"
                        >
                            <option value="">Seleccione un motivo</option>
                            <option
                                v-for="r in reasons"
                                :key="r.id"
                                :value="String(r.id)"
                            >
                                {{ r.name }}
                            </option>
                        </select></label
                    ><label
                        >Aprobador<select
                            v-model="form.approver_user_id"
                            required
                            class="mt-1 min-h-11 w-full rounded-md border bg-background px-3"
                        >
                            <option value="">Seleccione un aprobador</option>
                            <option
                                v-for="a in approvers"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.name }}
                            </option>
                        </select>
                    </label>
                    <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                        <DatePickerField
                            :model-value="form.start_date"
                            label="Fecha de inicio"
                            :error="errors.start_date"
                            @update:model-value="setStartDate"
                        />
                        <DatePickerField
                            v-model="form.end_date"
                            label="Fecha de fin"
                            :min="form.start_date"
                            :error="errors.end_date"
                        />
                    </div>
                    <fieldset
                        v-if="form.request_type_id"
                        class="min-w-0 sm:col-span-2"
                    >
                        <legend
                            class="mb-2 text-sm font-medium text-muted-foreground"
                        >
                            Horario (si aplica)
                        </legend>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <TimePickerField
                                v-model="form.start_time"
                                label="Hora de inicio"
                                :error="errors.start_time"
                            />
                            <TimePickerField
                                v-model="form.end_time"
                                label="Hora de fin"
                                :error="errors.end_time"
                            />
                        </div>
                    </fieldset>
                </div>
                <label class="block"
                    >Comentario del solicitante<textarea
                        v-model="form.applicant_comment"
                        rows="3"
                        maxlength="2000"
                        class="mt-1 w-full rounded-md border bg-background p-3"
                    />
                </label>
            </section>
            <section class="rounded-xl border bg-card p-4 sm:p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="font-semibold">Resumen de días</h2>
                        <p class="text-sm text-muted-foreground">
                            Las fracciones solo se habilitan para días
                            laborables incluidos en el cálculo.
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-muted px-3 py-1 text-sm font-semibold"
                        >{{ total }} días</span
                    >
                </div>
                <p
                    v-if="previewLoading"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    Calculando…
                </p>
                <p v-if="previewError" class="mt-3 text-sm text-destructive">
                    {{ previewError }}
                </p>
                <div
                    v-if="missingYears.length"
                    class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
                >
                    No hay calendario cargado para
                    {{ missingYears.join(', ') }}. Se permitirá continuar con
                    aviso para estos años.
                </div>
                <ul v-if="preview.length" class="mt-4 divide-y">
                    <li
                        v-for="d in preview"
                        :key="d.date"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
                    >
                        <span
                            ><strong>{{ d.date }}</strong
                            ><span class="ml-2 text-muted-foreground">{{
                                d.reason || d.portion
                            }}</span></span
                        ><label
                            v-if="
                                eligibleDates.some(
                                    (item) => item.date === d.date,
                                )
                            "
                            class="flex min-h-11 items-center gap-2"
                            ><input
                                type="checkbox"
                                :checked="form.half_days.includes(d.date)"
                                @change="
                                    toggleHalf(
                                        d.date,
                                        ($event.target as HTMLInputElement)
                                            .checked,
                                    )
                                "
                            />
                            Medio día</label
                        ><span class="tabular-nums">{{ d.charge }} días</span>
                    </li>
                </ul>
                <p
                    v-else-if="!previewLoading"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    Seleccione colaborador, motivo y fechas para ver el cálculo.
                </p>
            </section>
            <div class="flex flex-wrap justify-end gap-3">
                <Link
                    href="/admin/leave"
                    class="inline-flex min-h-11 items-center rounded-md border px-4"
                    >Cancelar</Link
                ><button
                    :disabled="
                        form.processing || !preview.length || !!previewError
                    "
                    class="min-h-11 rounded-md bg-primary px-5 font-medium text-primary-foreground disabled:opacity-50"
                >
                    {{ form.processing ? 'Enviando…' : 'Enviar solicitud' }}
                </button>
            </div>
        </form>
        <div
            v-if="warning"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            role="presentation"
            @click.self="warning = false"
        >
            <section
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="confirm-title"
                class="w-full max-w-md space-y-4 rounded-xl bg-card p-6 shadow-xl"
            >
                <h2 id="confirm-title" class="text-lg font-semibold">
                    Confirmar solicitud
                </h2>
                <p>
                    Revise el resumen de {{ total }} días y las fechas antes de
                    enviar. El cálculo queda registrado con la solicitud.
                </p>
                <div class="flex justify-end gap-3">
                    <button
                        class="min-h-11 rounded-md border px-4"
                        @click="warning = false"
                    >
                        Volver</button
                    ><button
                        class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground"
                        @click="confirmSubmit"
                    >
                        Confirmar y enviar
                    </button>
                </div>
            </section>
        </div>
    </main>
</template>
