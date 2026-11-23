<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Run = {
    id: number;
    period_id: number;
    company_id: number;
    legal_name: string;
    run_version: number;
    status: string;
    period_status: string;
    year: number;
    month: number;
};

const props = defineProps<{
    companies: { id: number; legal_name: string }[];
    branches: { id: number; company_id: number; name: string }[];
    runs: Run[];
}>();

const page = usePage<{ flash: { success?: string | null }; auth: { permissions: string[] } }>();
const can = (permission: string) => page.props.auth.permissions.includes(permission);
const form = useForm({
    company_id: props.companies.length === 1 ? props.companies[0].id : '',
    period: '',
    file: null as File | null,
});
const closure = useForm({ run_id: 0 });
const branchByRun = ref<Record<number, string>>({});
const closing = ref<number | null>(null);
const latestRunIds = computed(() => {
    const periods = new Map<number, number>();
    for (const run of props.runs) {
        if (!periods.has(run.period_id)) {
            periods.set(run.period_id, run.id);
        }
    }
    return new Set(periods.values());
});

function close(run: Run): void {
    closure.run_id = run.id;
    closure.post(`/admin/payroll/${run.period_id}/close`, {
        preserveScroll: true,
        onSuccess: () => (closing.value = null),
    });
}

function reportLink(run: Run): string {
    const branch = branchByRun.value[run.id];
    return `/admin/payroll/${run.id}/report${branch ? `?branch=${encodeURIComponent(branch)}` : ''}`;
}

function monthLabel(run: Run): string {
    return new Intl.DateTimeFormat('es-BO', {
        year: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(run.year, run.month - 1, 1)));
}

function upload(event: SubmitEvent): void {
    const target = event.currentTarget as HTMLFormElement;
    form.post('/admin/payroll', {
        onSuccess: () => {
            form.reset('file');
            const input =
                target.querySelector<HTMLInputElement>('input[type=file]');
            if (input) {
                input.value = '';
            }
        },
    });
}
</script>

<template>
    <Head title="Planillas mensuales" />
    <main
        class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-7 sm:px-6 lg:px-8"
    >
        <header>
            <p class="mb-2 text-sm font-medium text-muted-foreground">Nómina</p>
            <h1 class="text-2xl font-semibold tracking-tight">
                Planillas mensuales
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Importe una planilla XLSX por período, sin modificar la hoja
                PLANILLA TOTAL.
            </p>
        </header>

        <p
            v-if="page.props.flash?.success"
            role="status"
            class="rounded-md bg-success px-4 py-3 text-sm text-success-foreground"
        >
            {{ page.props.flash.success }}
        </p>

        <form
            v-if="can('payroll.import')"
            class="grid gap-5 rounded-xl border bg-card p-5 shadow-surface sm:p-6"
            @submit.prevent="upload"
        >
            <div class="grid gap-2">
                <Label for="payroll-company">Empresa</Label>
                <select
                    id="payroll-company"
                    v-model="form.company_id"
                    required
                    class="h-10 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option disabled value="">Seleccione la empresa</option>
                    <option
                        v-for="company in companies"
                        :key="company.id"
                        :value="company.id"
                    >
                        {{ company.legal_name }}
                    </option>
                </select>
                <p
                    v-if="form.errors.company_id"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.company_id }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="payroll-period">Mes de la planilla</Label>
                <Input
                    id="payroll-period"
                    v-model="form.period"
                    type="month"
                    required
                />
                <p
                    v-if="form.errors.period"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.period }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="payroll-file">Archivo Excel</Label>
                <Input
                    id="payroll-file"
                    type="file"
                    accept=".xlsx"
                    required
                    @change="
                        form.file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <p
                    v-if="form.errors.file"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ form.errors.file }}
                </p>
            </div>
            <div>
                <Button type="submit" :disabled="form.processing || !form.file">
                    <FileSpreadsheet aria-hidden="true" />
                    {{ form.processing ? 'Importando…' : 'Importar planilla' }}
                </Button>
            </div>
        </form>

        <section aria-labelledby="payroll-history" class="grid gap-4">
            <h2 id="payroll-history" class="text-lg font-semibold">
                Historial de planillas
            </h2>
            <p
                v-if="runs.length === 0"
                class="rounded-xl border bg-card p-5 text-sm text-muted-foreground"
            >
                Todavía no hay planillas importadas.
            </p>
            <article
                v-for="run in runs"
                :key="run.id"
                class="grid gap-4 rounded-xl border bg-card p-5 shadow-surface sm:grid-cols-[1fr_auto]"
            >
                <div>
                    <h3 class="font-semibold">
                        {{ monthLabel(run) }} · Versión {{ run.run_version }}
                    </h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ run.legal_name }} ·
                        {{ run.status === 'CLOSED' ? 'Cerrada' : 'Borrador' }}
                    </p>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <div v-if="can('payroll.report')" class="grid gap-2">
                        <Label :for="`payroll-branch-${run.id}`"
                            >Sucursal del reporte</Label
                        >
                        <select
                            :id="`payroll-branch-${run.id}`"
                            v-model="branchByRun[run.id]"
                            class="h-9 rounded-md border border-input bg-background px-2 text-sm"
                        >
                            <option :value="undefined">Todas</option>
                            <option
                                v-for="branch in branches.filter(
                                    (item) =>
                                        item.company_id === run.company_id,
                                )"
                                :key="branch.id"
                                :value="String(branch.id)"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                    </div>
                    <Button v-if="can('payroll.report')" as-child variant="outline"
                        ><a :href="reportLink(run)">Descargar CSV</a></Button
                    >
                    <Button
                        v-if="
                            can('payroll.close') && run.period_status === 'OPEN' &&
                            latestRunIds.has(run.id)
                        "
                        type="button"
                        variant="outline"
                        @click="closing = run.id"
                    >
                        Cerrar período
                    </Button>
                </div>
                <div
                    v-if="closing === run.id"
                    class="grid gap-2 rounded-md bg-info p-3 text-sm text-info-foreground sm:col-span-2"
                >
                    <p>
                        Al cerrar este período se bloquearán nuevas cargas para
                        ese mes.
                    </p>
                    <p v-if="closure.errors.run_id" role="alert">
                        {{ closure.errors.run_id }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            :disabled="closure.processing"
                            @click="close(run)"
                            >Confirmar cierre</Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="closure.processing"
                            @click="closing = null"
                            >Cancelar</Button
                        >
                    </div>
                </div>
            </article>
        </section>
    </main>
</template>
