<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

defineOptions({
    layout: ({
        employee,
    }: {
        employee: { id: number; full_name: string };
    }) => ({
        breadcrumbs: [
            { title: 'Empleados', href: '/admin/employees' },
            {
                title: employee.full_name,
                href: `/admin/employees/${employee.id}`,
            },
        ],
    }),
});

type Value = string | number | null;
type PageLink = {
    label: string;
    url: string | null;
    page?: number;
    active: boolean;
};
type Pagination<T> = { data: T[]; links: PageLink[] };
type Movement = {
    id: number;
    entry_date: string;
    entry_type: string;
    delta_days: string;
    note: string | null;
};
type Audit = {
    id: number;
    actor: string | null;
    actor_user_id: number | null;
    action: string;
    created_at: string;
    before: Record<string, Value> | null;
    after: Record<string, Value> | null;
};
const props = defineProps<{
    employee: Record<string, Value> & { id: number; full_name: string };
    vacation: {
        balance: string | null;
        movements: Pagination<Movement>;
    } | null;
    history: Pagination<Audit> | null;
}>();
const page = usePage<{ auth: { permissions: string[] } }>();
const can = (permission: string) =>
    page.props.auth.permissions.includes(permission);
const adjustment = useForm({
    balance: props.vacation?.balance ?? '',
    reason: '',
});
const archive = useForm({});
const confirmation = ref<HTMLDialogElement | null>(null);
const labels: Record<string, string> = {
    employee_code: 'Código',
    company: 'Empresa',
    company_id: 'Empresa',
    full_name: 'Nombre',
    branch: 'Sucursal',
    branch_id: 'Sucursal',
    position: 'Cargo',
    position_id: 'Cargo',
    status: 'Estado',
    sex: 'Sexo',
    date_of_birth: 'Fecha de nacimiento',
    hire_date: 'Fecha de ingreso',
    seniority_date: 'Fecha de antigüedad',
    termination_date: 'Fecha de retiro',
    identity_document: 'CI',
    identity_complement: 'Complemento del CI',
    phone: 'Teléfono',
    email: 'Correo',
    address: 'Dirección',
    reported_salary: 'Salario de referencia',
    archived_at: 'Fecha de archivo',
    balance: 'Saldo de vacaciones',
    reason: 'Motivo',
};
const actions: Record<string, string> = {
    created: 'Alta de empleado',
    updated: 'Edición de ficha',
    archived: 'Archivo de ficha',
    vacation_adjusted: 'Ajuste de vacaciones',
};
const detailFields = Object.keys(labels).filter(
    (key) =>
        ![
            'full_name',
            'branch_id',
            'position_id',
            'company_id',
            'balance',
            'reason',
        ].includes(key),
);
const show = (value: Value | undefined) =>
    value === 'ACTIVE'
        ? 'Activo'
        : value === 'INACTIVE'
          ? 'Inactivo'
          : (value ?? 'Sin informar');
</script>

<template>
    <Head :title="employee.full_name" />
    <main class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-6 lg:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="mb-1 text-sm font-medium text-muted-foreground">
                    Ficha de empleado
                </p>
                <h1 class="text-2xl font-semibold tracking-tight break-words">
                    {{ employee.full_name }}
                </h1>
                <p v-if="employee.archived_at" class="text-muted-foreground">
                    Ficha archivada
                </p>
            </div>
            <div v-if="!employee.archived_at" class="flex flex-wrap gap-3">
                <Link
                    v-if="can('employees.update')"
                    :href="`/admin/employees/${employee.id}/edit`"
                    class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-primary-foreground"
                    >Editar ficha</Link
                >
                <button
                    v-if="can('employees.archive')"
                    type="button"
                    class="min-h-11 rounded-md border border-destructive px-4 text-destructive"
                    @click="confirmation?.showModal()"
                >
                    Archivar ficha
                </button>
            </div>
        </header>
        <section
            aria-labelledby="employee-details-heading"
            class="rounded-xl border border-border bg-card shadow-surface"
        >
            <header class="border-b border-border px-4 py-3 sm:px-5">
                <h2
                    id="employee-details-heading"
                    class="font-semibold text-card-foreground"
                >
                    Datos del empleado
                </h2>
            </header>
            <dl
                class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,11rem),1fr))] gap-x-6 gap-y-4 p-4 sm:p-5"
            >
                <template v-for="key in detailFields" :key="key">
                    <div
                        v-if="
                            key in employee &&
                            (key !== 'archived_at' || employee.archived_at)
                        "
                        class="min-w-0 break-words"
                    >
                        <dt class="text-sm text-muted-foreground">
                            {{ labels[key] }}
                        </dt>
                        <dd class="mt-0.5 font-medium text-card-foreground">
                            {{ show(employee[key]) }}
                        </dd>
                    </div>
                </template>
            </dl>
        </section>
        <section
            v-if="
                vacation || (can('vacations.adjust') && !employee.archived_at)
            "
            class="space-y-4 rounded-xl border border-border bg-card p-4 shadow-surface sm:p-5"
        >
            <h2 class="text-lg font-semibold">Vacaciones</h2>
            <p v-if="vacation">
                <strong>Saldo:</strong>
                {{
                    vacation.balance === null
                        ? 'Sin saldo informado'
                        : `${vacation.balance} días`
                }}
            </p>
            <form
                v-if="can('vacations.adjust') && !employee.archived_at"
                class="space-y-3"
                @submit.prevent="
                    adjustment.post(
                        `/admin/employees/${employee.id}/vacations`,
                        {
                            preserveScroll: true,
                            onSuccess: () => adjustment.reset('reason'),
                        },
                    )
                "
            >
                <label class="block"
                    >Nuevo saldo en días
                    <input
                        v-model="adjustment.balance"
                        required
                        type="number"
                        step="0.01"
                        class="block min-h-11 w-full rounded-md border bg-background px-3 sm:max-w-xs"
                    />
                </label>
                <label class="block"
                    >Motivo del ajuste
                    <textarea
                        v-model="adjustment.reason"
                        required
                        maxlength="500"
                        class="block min-h-24 w-full rounded-md border bg-background p-3"
                    />
                </label>
                <p
                    v-for="(error, key) in adjustment.errors"
                    :key="key"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <button
                    class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground"
                    :disabled="adjustment.processing"
                >
                    Guardar ajuste
                </button>
            </form>
            <ul
                v-if="vacation?.movements.data.length"
                class="divide-y divide-border"
            >
                <li
                    v-for="movement in vacation.movements.data"
                    :key="movement.id"
                    class="space-y-1 py-3"
                >
                    <p>
                        <time :datetime="movement.entry_date">{{
                            movement.entry_date
                        }}</time>
                        ·
                        {{
                            movement.entry_type === 'OPENING_BALANCE'
                                ? 'Saldo inicial'
                                : movement.entry_type === 'MANUAL_ADJUSTMENT'
                                  ? 'Ajuste manual'
                                  : movement.entry_type
                        }}: {{ movement.delta_days }} días
                    </p>
                    <p
                        v-if="movement.note"
                        class="text-sm break-words text-muted-foreground"
                    >
                        {{ movement.note }}
                    </p>
                </li>
            </ul>
            <nav
                v-if="vacation"
                class="flex flex-wrap gap-2"
                aria-label="Páginas de movimientos"
            >
                <Link
                    v-for="link in vacation.movements.links.filter(
                        (item) => item.url && item.page,
                    )"
                    :key="link.label"
                    :href="link.url!"
                    :aria-current="link.active ? 'page' : undefined"
                    class="rounded-md border px-3 py-2"
                    >{{ link.page }}</Link
                >
            </nav>
        </section>
        <section v-if="history" class="space-y-3 rounded-lg border bg-card p-4">
            <h2 class="text-lg font-semibold">Historial de cambios</h2>
            <p v-if="!history.data.length">
                Todavía no hay cambios registrados.
            </p>
            <article
                v-for="entry in history.data"
                :key="entry.id"
                class="space-y-2 border-t py-3"
            >
                <h3 class="font-medium">
                    {{ actions[entry.action] ?? entry.action }} ·
                    {{
                        entry.actor ??
                        (entry.actor_user_id
                            ? `Usuario #${entry.actor_user_id}`
                            : 'Sistema')
                    }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ entry.created_at }} UTC
                </p>
                <dl class="grid gap-2 sm:grid-cols-2">
                    <div
                        v-for="key in Array.from(
                            new Set([
                                ...Object.keys(entry.before ?? {}),
                                ...Object.keys(entry.after ?? {}),
                            ]),
                        )"
                        :key="key"
                        class="break-words"
                    >
                        <dt class="font-medium">
                            {{ labels[key] ?? key }}
                        </dt>
                        <dd>
                            Antes: {{ show(entry.before?.[key]) }}<br />Después:
                            {{ show(entry.after?.[key]) }}
                        </dd>
                    </div>
                </dl>
            </article>
            <nav
                class="flex flex-wrap gap-2"
                aria-label="Páginas del historial"
            >
                <Link
                    v-for="link in history.links.filter(
                        (item) => item.url && item.page,
                    )"
                    :key="link.label"
                    :href="link.url!"
                    :aria-current="link.active ? 'page' : undefined"
                    class="rounded-md border px-3 py-2"
                    >{{ link.page }}</Link
                >
            </nav>
        </section>
    </main>
    <dialog
        ref="confirmation"
        aria-labelledby="archive-title"
        class="m-auto w-[min(90vw,28rem)] rounded-lg border bg-card p-5 text-foreground backdrop:bg-black/40"
    >
        <h2 id="archive-title" class="text-lg font-semibold">Archivar ficha</h2>
        <p class="mt-2">
            La ficha dejará de aparecer en el listado activo. El código, las
            planillas y el historial se conservan.
        </p>
        <div class="mt-4 flex flex-wrap gap-2">
            <button
                type="button"
                autofocus
                class="min-h-11 rounded-md border px-4"
                @click="confirmation?.close()"
            >
                Cancelar
            </button>
            <button
                type="button"
                class="min-h-11 rounded-md bg-destructive px-4 text-white"
                :disabled="archive.processing"
                @click="archive.delete(`/admin/employees/${employee.id}`)"
            >
                Confirmar archivo
            </button>
        </div>
    </dialog>
</template>
