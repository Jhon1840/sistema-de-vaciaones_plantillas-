<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';

type Employee = { id: number; employee_code: string; full_name: string; status: string; archived_at: string | null; branch: string | null; position: string | null };
type PageLink = { label: string; url: string | null; page?: number; active: boolean };
const props = defineProps<{
    employees: { data: Employee[]; links: PageLink[] };
    filters: { q?: string; branch?: number; state: string };
    branches: { id: number; name: string }[];
}>();
const filters = reactive({ q: props.filters.q ?? '', branch: props.filters.branch ?? '', state: props.filters.state });
const page = usePage<{ auth: { permissions: string[] } }>();
</script>

<template>
    <Head title="Empleados" />
    <AppLayout :breadcrumbs="[{ title: 'Empleados', href: '/admin/employees' }]">
        <main class="mx-auto w-full max-w-7xl space-y-5 p-4 md:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold">Empleados</h1>
                <Link v-if="page.props.auth.permissions.includes('employees.create')" href="/admin/employees/create" class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-primary-foreground">Nuevo empleado</Link>
            </header>
            <form class="flex flex-wrap items-end gap-3 rounded-lg border bg-card p-4" @submit.prevent="router.get('/admin/employees', filters)">
                <label class="min-w-0 flex-1 basis-52">Buscar por código o nombre
                    <input v-model="filters.q" maxlength="100" type="search" class="block min-h-11 w-full rounded-md border bg-background px-3" />
                </label>
                <label>Sucursal
                    <select v-model="filters.branch" class="block min-h-11 rounded-md border bg-background px-3">
                        <option value="">Todas</option>
                        <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
                    </select>
                </label>
                <label>Estado
                    <select v-model="filters.state" class="block min-h-11 rounded-md border bg-background px-3">
                        <option value="current">Sin archivar</option>
                        <option value="ACTIVE">Activos</option>
                        <option value="INACTIVE">Inactivos</option>
                        <option value="archived">Archivados</option>
                        <option value="all">Todos</option>
                    </select>
                </label>
                <button class="min-h-11 rounded-md border px-4">Buscar</button>
            </form>
            <p v-if="employees.data.length === 0" class="rounded-md border p-4">No se encontraron empleados.</p>
            <ul v-else class="divide-y divide-border rounded-lg border bg-card">
                <li v-for="employee in employees.data" :key="employee.id" class="grid gap-1 px-4 py-3 md:grid-cols-[minmax(0,2fr)_1fr_1fr_auto] md:items-center md:gap-4">
                    <Link :href="`/admin/employees/${employee.id}`" class="inline-flex min-h-11 flex-wrap items-center gap-x-2 break-words text-primary underline underline-offset-4">
                        <span class="font-medium">{{ employee.employee_code }}</span> {{ employee.full_name }}
                    </Link>
                    <span>{{ employee.branch ?? 'Sin sucursal' }}</span>
                    <span>{{ employee.position ?? 'Sin cargo' }}</span>
                    <span class="text-sm text-muted-foreground">{{ employee.archived_at ? 'Archivado' : employee.status === 'ACTIVE' ? 'Activo' : employee.status === 'INACTIVE' ? 'Inactivo' : employee.status }}</span>
                </li>
            </ul>
            <nav class="flex flex-wrap gap-2" aria-label="Páginas de empleados">
                <Link v-for="link in employees.links.filter((item) => item.url && item.page)" :key="link.label" :href="link.url!" :aria-current="link.active ? 'page' : undefined" class="rounded-md border px-3 py-2">{{ link.page }}</Link>
            </nav>
        </main>
    </AppLayout>
</template>
