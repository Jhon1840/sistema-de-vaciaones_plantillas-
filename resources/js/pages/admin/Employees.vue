<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import SortableTableHeader from '@/components/data-table/SortableTableHeader.vue';
import TablePagination from '@/components/data-table/TablePagination.vue';
import type { TablePage } from '@/components/data-table/pagination';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Empleados', href: '/admin/employees' }] },
});

type Employee = {
    id: number;
    employee_code: string;
    full_name: string;
    status: string;
    archived_at: string | null;
    branch: string | null;
    position: string | null;
};
const columns = [
    { key: 'code', label: 'Código de empleado' },
    { key: 'name', label: 'Nombre' },
    { key: 'branch', label: 'Sucursal' },
    { key: 'position', label: 'Cargo' },
    { key: 'status', label: 'Estado' },
] as const;
type SortKey = (typeof columns)[number]['key'];
type Direction = 'asc' | 'desc';

const props = defineProps<{
    employees: TablePage & { data: Employee[] };
    filters: {
        q?: string | null;
        branch?: number | string | null;
        state: string;
        sort: SortKey;
        direction: Direction;
    };
    pageSizes: number[];
    branches: { id: number; name: string }[];
}>();

const indexUrl = '/admin/employees';
const appliedFilters = () => ({
    q: props.filters.q ?? '',
    branch: String(props.filters.branch ?? ''),
    state: props.filters.state,
});
const filters = reactive(appliedFilters());
watch(
    () => props.filters,
    () => Object.assign(filters, appliedFilters()),
);

function tableHref(overrides: Record<string, string> = {}): string {
    const query = new URLSearchParams({
        ...appliedFilters(),
        sort: props.filters.sort,
        direction: props.filters.direction,
        per_page: String(props.employees.per_page),
        ...overrides,
    });
    for (const key of ['q', 'branch']) {
        if (!query.get(key)) {
            query.delete(key);
        }
    }
    return `${indexUrl}?${query}`;
}

function sortHref(sort: SortKey): string {
    const direction =
        props.filters.sort === sort && props.filters.direction === 'asc'
            ? 'desc'
            : 'asc';
    return tableHref({ sort, direction });
}

function applyFilters(): void {
    router.get(
        tableHref({ ...filters, q: filters.q.trim() }),
        {},
        { preserveState: true, preserveScroll: true },
    );
}

function changePageSize(size: number): void {
    router.get(
        tableHref({ per_page: String(size) }),
        {},
        { preserveState: true, preserveScroll: true },
    );
}

const page = usePage<{ auth: { permissions: string[] } }>();
</script>

<template>
    <Head title="Empleados" />
    <main class="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6 lg:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted-foreground">
                    Administración
                </p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Empleados
                </h1>
            </div>
            <Link
                v-if="page.props.auth.permissions.includes('employees.create')"
                href="/admin/employees/create"
                class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-primary-foreground"
                >Nuevo empleado</Link
            >
        </header>
        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-card p-4 shadow-surface sm:p-5"
            @submit.prevent="applyFilters"
        >
            <label class="min-w-0 flex-1 basis-52"
                >Buscar por código o nombre
                <input
                    v-model="filters.q"
                    maxlength="100"
                    type="search"
                    class="block min-h-11 w-full rounded-md border bg-background px-3"
                />
            </label>
            <label
                >Sucursal
                <select
                    v-model="filters.branch"
                    class="block min-h-11 rounded-md border bg-background px-3"
                >
                    <option value="">Todas</option>
                    <option
                        v-for="branch in branches"
                        :key="branch.id"
                        :value="String(branch.id)"
                    >
                        {{ branch.name }}
                    </option>
                </select>
            </label>
            <label
                >Estado
                <select
                    v-model="filters.state"
                    class="block min-h-11 rounded-md border bg-background px-3"
                >
                    <option value="current">Sin archivar</option>
                    <option value="ACTIVE">Activos</option>
                    <option value="INACTIVE">Inactivos</option>
                    <option value="archived">Archivados</option>
                    <option value="all">Todos</option>
                </select>
            </label>
            <button class="min-h-11 rounded-md border px-4">Buscar</button>
        </form>
        <p v-if="employees.data.length === 0" class="rounded-md border p-4">
            No se encontraron empleados.
        </p>
        <div
            v-else
            class="overflow-x-auto rounded-xl border border-border bg-card shadow-surface"
        >
            <table class="w-full min-w-160 text-left text-sm">
                <caption class="sr-only">
                    Listado de empleados
                </caption>
                <thead class="border-b border-border bg-muted text-foreground">
                    <tr>
                        <SortableTableHeader
                            v-for="column in columns"
                            :key="column.key"
                            :label="column.label"
                            :href="sortHref(column.key)"
                            :direction="
                                props.filters.sort === column.key
                                    ? props.filters.direction
                                    : undefined
                            "
                        />
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr
                        v-for="employee in employees.data"
                        :key="employee.id"
                        class="hover:bg-secondary/40"
                    >
                        <td
                            class="px-4 py-2 text-muted-foreground tabular-nums"
                        >
                            {{ employee.employee_code }}
                        </td>
                        <th scope="row" class="px-4 py-2">
                            <Link
                                :href="`/admin/employees/${employee.id}`"
                                class="flex min-h-11 items-center rounded-sm font-semibold text-foreground hover:underline hover:underline-offset-4"
                            >
                                {{ employee.full_name }}
                            </Link>
                        </th>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{ employee.branch ?? 'Sin sucursal' }}
                        </td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {{ employee.position ?? 'Sin cargo' }}
                        </td>
                        <td class="px-4 py-2">
                            <span
                                class="inline-block rounded-full bg-secondary px-2.5 py-1 text-xs font-medium text-secondary-foreground"
                                >{{
                                    employee.archived_at
                                        ? 'Archivado'
                                        : employee.status === 'ACTIVE'
                                          ? 'Activo'
                                          : employee.status === 'INACTIVE'
                                            ? 'Inactivo'
                                            : employee.status
                                }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <TablePagination
            :page="employees"
            :page-sizes="pageSizes"
            label="Páginas de empleados"
            @page-size-change="changePageSize"
        />
    </main>
</template>
