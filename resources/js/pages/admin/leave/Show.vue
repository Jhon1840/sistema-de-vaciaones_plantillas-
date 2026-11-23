<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
type Day = {
    date: string;
    portion: string;
    charge: number | string;
    reason: string;
};
type Request = {
    id: number;
    request_no: string;
    employee_name: string;
    position_name: string;
    area_name: string;
    branch_name: string;
    type_name: string;
    reason_name: string;
    approver_name: string;
    state: 'requested' | 'approved' | 'denied';
    submitted_at: string;
    requested_days: number | string;
    start_date: string;
    end_date: string;
    start_time: string | null;
    end_time: string | null;
    applicant_comment: string | null;
    approver_comment: string | null;
    missing_years: number[];
    days: Day[];
};
const props = defineProps<{ request: Request; canDecide: boolean }>();
const labels = {
    requested: 'Solicitada',
    approved: 'Aprobada',
    denied: 'Denegada',
};
const comment = ref(props.request.approver_comment ?? '');
const deciding = ref(false);
const error = ref('');
function decide(state: 'approved' | 'denied') {
    const action = state === 'approved' ? 'aprobar' : 'denegar';
    if (
        !window.confirm(
            `¿Desea ${action} la solicitud ${props.request.request_no}?`,
        )
    )
        return;
    deciding.value = true;
    error.value = '';
    router.post(
        `/admin/leave/${props.request.id}/decision`,
        {
            state,
            approver_comment:
                state === 'approved' ? comment.value || undefined : undefined,
        },
        {
            onError: (errors) =>
                (error.value =
                    errors.state ||
                    errors.approver_comment ||
                    'No se pudo registrar la decisión. Revise los datos e intente nuevamente.'),
            onFinish: () => (deciding.value = false),
        },
    );
}
</script>
<template>
    <Head :title="`Solicitud ${request.request_no}`" />
    <main class="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6 lg:p-8">
        <header>
            <Link
                href="/admin/leave"
                class="text-sm text-muted-foreground underline"
                >← Solicitudes</Link
            >
            <div class="mt-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">
                        Detalle de solicitud
                    </p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                        {{ request.request_no }}
                    </h1>
                </div>
                <span
                    class="rounded-full bg-muted px-3 py-1.5 text-sm font-semibold"
                    >{{ labels[request.state] }}</span
                >
            </div>
        </header>
        <section
            class="grid gap-5 rounded-xl border bg-card p-5 sm:grid-cols-2 lg:grid-cols-3"
        >
            <div>
                <p class="text-sm text-muted-foreground">Colaborador</p>
                <p class="mt-1 font-medium">{{ request.employee_name }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ request.position_name }} · {{ request.area_name }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Sucursal</p>
                <p class="mt-1 font-medium">{{ request.branch_name }}</p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Tipo y motivo</p>
                <p class="mt-1 font-medium">
                    {{ request.type_name }} · {{ request.reason_name }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Registrada</p>
                <p class="mt-1 font-medium">{{ request.submitted_at }}</p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Período</p>
                <p class="mt-1 font-medium">
                    {{ request.start_date }} — {{ request.end_date }}
                </p>
                <p
                    v-if="request.start_time || request.end_time"
                    class="text-sm text-muted-foreground"
                >
                    {{ request.start_time }} — {{ request.end_time }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Días solicitados</p>
                <p class="mt-1 font-medium tabular-nums">
                    {{ request.requested_days }}
                </p>
            </div>
            <div>
                <p class="text-sm text-muted-foreground">Aprobador</p>
                <p class="mt-1 font-medium">{{ request.approver_name }}</p>
            </div>
            <div class="sm:col-span-2">
                <p class="text-sm text-muted-foreground">
                    Comentario del solicitante
                </p>
                <p class="mt-1 whitespace-pre-wrap">
                    {{ request.applicant_comment || 'Sin comentario' }}
                </p>
            </div>
            <div v-if="request.approver_comment" class="sm:col-span-2">
                <p class="text-sm text-muted-foreground">
                    Comentario de decisión
                </p>
                <p class="mt-1 whitespace-pre-wrap">
                    {{ request.approver_comment }}
                </p>
            </div>
        </section>
        <section class="rounded-xl border bg-card p-5">
            <h2 class="font-semibold">Detalle del calendario</h2>
            <div
                v-if="request.missing_years.length"
                class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"
            >
                Calendario no disponible para
                {{ request.missing_years.join(', ') }}; solicitud registrada con
                aviso.
            </div>
            <div class="mt-3 divide-y">
                <div
                    v-for="day in request.days"
                    :key="day.date"
                    class="flex flex-wrap justify-between gap-2 py-3 text-sm"
                >
                    <span
                        ><strong>{{ day.date }}</strong
                        ><span class="ml-2 text-muted-foreground">{{
                            day.reason || day.portion
                        }}</span></span
                    ><span class="tabular-nums">{{ day.charge }} días</span>
                </div>
            </div>
            <p class="mt-3 border-t pt-3 text-right font-semibold">
                Total: {{ request.requested_days }} días
            </p>
        </section>
        <section
            v-if="canDecide && request.state === 'requested'"
            class="space-y-4 rounded-xl border border-primary/20 bg-card p-5"
        >
            <div>
                <h2 class="font-semibold">Revisar solicitud</h2>
                <p class="text-sm text-muted-foreground">
                    La decisión queda registrada en el historial de la
                    solicitud.
                </p>
            </div>
            <label class="block"
                >Comentario para el colaborador<textarea
                    v-model="comment"
                    rows="3"
                    maxlength="2000"
                    class="mt-1 w-full rounded-md border bg-background p-3"
                />
            </label>
            <p v-if="error" role="alert" class="text-sm text-destructive">
                {{ error }}
            </p>
            <div class="flex flex-wrap justify-end gap-3">
                <button
                    :disabled="deciding"
                    class="min-h-11 rounded-md border border-destructive px-4 font-medium text-destructive disabled:opacity-50"
                    @click="decide('denied')"
                >
                    Denegar</button
                ><button
                    :disabled="deciding"
                    class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground disabled:opacity-50"
                    @click="decide('approved')"
                >
                    Aprobar
                </button>
            </div>
        </section>
    </main>
</template>
