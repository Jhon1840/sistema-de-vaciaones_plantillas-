<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Leave = {
    id: number;
    request_no: string;
    employee_name: string;
    branch_name: string;
    type_name: string;
    reason_name: string;
    state: 'requested' | 'approved' | 'denied';
    submitted_at: string;
    requested_days: number | string;
};
type Props = {
    requests: {
        data: Leave[];
        links: {
            label: string;
            url: string | null;
            page?: number;
            active: boolean;
        }[];
    };
    branches: { id: number; name: string }[];
    types: {
        id: number;
        name: string;
        reasons: { id: number; name: string }[];
    }[];
    filters: {
        q?: string;
        branch?: number | string;
        type?: number | string;
        state?: string;
    };
    canCreate: boolean;
};
const props = defineProps<Props>();
const filters = reactive({
    q: props.filters.q ?? '',
    branch: props.filters.branch ?? '',
    type: props.filters.type ?? '',
    state: props.filters.state ?? '',
});
const labels: Record<string, string> = {
    requested: 'Solicitada',
    approved: 'Aprobada',
    denied: 'Denegada',
};
function search() {
    router.get('/admin/leave', filters, { preserveState: true, replace: true });
}
</script>
<template>
    <Head title="Solicitudes de ausencia" />
    <main class="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6 lg:p-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Administración · Talento Humano
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Solicitudes de ausencia
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Consulta y seguimiento de solicitudes del personal.
                </p>
            </div>
            <Link
                v-if="canCreate"
                href="/admin/leave/create"
                class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 font-medium text-primary-foreground"
                >Nueva solicitud</Link
            >
        </header>
        <form
            class="grid gap-3 rounded-xl border bg-card p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5"
            @submit.prevent="search"
        >
            <label class="lg:col-span-2"
                >Buscar solicitud o empleado<input
                    v-model="filters.q"
                    type="search"
                    class="mt-1 block min-h-11 w-full rounded-md border bg-background px-3" /></label
            ><label
                >Sucursal<select
                    v-model="filters.branch"
                    class="mt-1 block min-h-11 w-full rounded-md border bg-background px-3"
                >
                    <option value="">Todas</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">
                        {{ b.name }}
                    </option>
                </select></label
            ><label
                >Tipo<select
                    v-model="filters.type"
                    class="mt-1 block min-h-11 w-full rounded-md border bg-background px-3"
                >
                    <option value="">Todos</option>
                    <option v-for="t in types" :key="t.id" :value="t.id">
                        {{ t.name }}
                    </option>
                </select></label
            ><label
                >Estado<select
                    v-model="filters.state"
                    class="mt-1 block min-h-11 w-full rounded-md border bg-background px-3"
                >
                    <option value="">Todos</option>
                    <option value="requested">Solicitada</option>
                    <option value="approved">Aprobada</option>
                    <option value="denied">Denegada</option>
                </select></label
            >
            <div class="flex items-end">
                <button class="min-h-11 rounded-md border px-4 font-medium">
                    Aplicar filtros
                </button>
            </div>
        </form>
        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="p-3 font-medium">Solicitud</th>
                            <th class="p-3 font-medium">Colaborador</th>
                            <th class="p-3 font-medium">Sucursal</th>
                            <th class="p-3 font-medium">Tipo / motivo</th>
                            <th class="p-3 font-medium">Días</th>
                            <th class="p-3 font-medium">Enviada</th>
                            <th class="p-3 font-medium">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="r in requests.data"
                            :key="r.id"
                            class="hover:bg-muted/30"
                        >
                            <td class="p-3">
                                <Link
                                    :href="`/admin/leave/${r.id}`"
                                    class="font-semibold text-primary underline-offset-4 hover:underline"
                                    >{{ r.request_no }}</Link
                                >
                            </td>
                            <td class="p-3 font-medium">
                                {{ r.employee_name }}
                            </td>
                            <td class="p-3">{{ r.branch_name }}</td>
                            <td class="p-3">
                                {{ r.type_name
                                }}<span class="block text-muted-foreground">{{
                                    r.reason_name
                                }}</span>
                            </td>
                            <td class="p-3 tabular-nums">
                                {{ r.requested_days }}
                            </td>
                            <td class="p-3">{{ r.submitted_at }}</td>
                            <td class="p-3">
                                <span
                                    class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium"
                                    >{{ labels[r.state] ?? r.state }}</span
                                >
                            </td>
                        </tr>
                        <tr v-if="requests.data.length === 0">
                            <td colspan="7" class="p-10 text-center">
                                <p class="font-medium">
                                    No hay solicitudes para mostrar
                                </p>
                                <p class="mt-1 text-muted-foreground">
                                    Probá ajustar los filtros de búsqueda.
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav
                v-if="requests.links.length"
                aria-label="Paginación"
                class="flex flex-wrap gap-2 border-t p-3"
            >
                <Link
                    v-for="l in requests.links"
                    :key="l.label"
                    :href="l.url ?? '# '"
                    :class="[
                        'inline-flex min-h-10 items-center rounded-md border px-3 text-sm',
                        l.active
                            ? 'bg-primary text-primary-foreground'
                            : 'bg-background',
                        !l.url && 'pointer-events-none opacity-50',
                    ]"
                    v-html="l.label"
                />
            </nav>
        </section>
    </main>
</template>
