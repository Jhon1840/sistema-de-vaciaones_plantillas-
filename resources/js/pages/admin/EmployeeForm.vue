<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';

type Value = string | number | null;
type Company = { id: number; legal_name: string; active: boolean };
type CatalogEntry = { id: number; company_id: number; name: string };
const props = defineProps<{
    employee: (Record<string, Value> & { id: number }) | null;
    companies: Company[];
    branches: CatalogEntry[];
    positions: CatalogEntry[];
}>();
const page = usePage<{ auth: { permissions: string[] } }>();
const can = (ability: string) => page.props.auth.permissions.includes(ability);
const sensitive = can('employees.sensitive.update') && (!props.employee || can('employees.sensitive.view'));
const creating = !props.employee;
const title = creating ? 'Nuevo empleado' : 'Editar empleado';

const basics = [
    { name: 'full_name', label: 'Nombre completo', type: 'text', required: true },
    { name: 'sex', label: 'Sexo', type: 'text' },
    { name: 'date_of_birth', label: 'Fecha de nacimiento', type: 'date' },
    { name: 'hire_date', label: 'Fecha de ingreso', type: 'date' },
    { name: 'seniority_date', label: 'Fecha de antigüedad', type: 'date' },
    { name: 'termination_date', label: 'Fecha de retiro', type: 'date' },
];
const confidential = [
    { name: 'identity_document', label: 'CI', type: 'text' },
    { name: 'identity_complement', label: 'Complemento del CI', type: 'text' },
    { name: 'phone', label: 'Teléfono', type: 'tel' },
    { name: 'email', label: 'Correo', type: 'text' },
    { name: 'address', label: 'Dirección', type: 'text' },
    { name: 'reported_salary', label: 'Salario de referencia', type: 'number' },
];
const fields = [...basics, ...(sensitive ? confidential : [])];
const form = useForm<Record<string, Value>>({
    ...Object.fromEntries(fields.map(({ name }) => [name, props.employee?.[name] ?? ''])),
    company_id: props.employee?.company_id ?? '',
    employee_code: props.employee?.employee_code ?? '',
    branch_id: props.employee?.branch_id ?? '',
    position_id: props.employee?.position_id ?? '',
    status: props.employee?.status ?? 'ACTIVE',
});
const branchesForCompany = computed(() => props.branches.filter(({ company_id }) => company_id === Number(form.company_id)));
const positionsForCompany = computed(() => props.positions.filter(({ company_id }) => company_id === Number(form.company_id)));
const previous = props.employee && can('employees.view') ? `/admin/employees/${props.employee.id}` : can('employees.view') ? '/admin/employees' : '/dashboard';

function submit() {
    if (!props.employee) {
        form.post('/admin/employees');
        return;
    }
    form.transform((data) => {
        const copy = { ...data };
        delete copy.employee_code;
        delete copy.company_id;
        return copy;
    }).put(`/admin/employees/${props.employee.id}`);
}
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title, href: creating ? '/admin/employees/create' : `/admin/employees/${employee?.id}/edit` }]">
        <main class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <form class="space-y-5 rounded-lg border bg-card p-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1">Código de empleado
                        <input v-model="form.employee_code" required maxlength="40" :readonly="!creating" class="block min-h-11 w-full rounded-md border bg-background px-3" />
                        <span class="block text-sm text-muted-foreground">El código no se puede cambiar ni reutilizar.</span>
                    </label>
                    <label class="space-y-1">Empresa
                        <select v-model="form.company_id" required :disabled="!creating" class="block min-h-11 w-full rounded-md border bg-background px-3" @change="form.branch_id = ''; form.position_id = ''">
                            <option value="">Elegí una empresa</option>
                            <option v-for="company in companies" :key="company.id" :value="company.id" :disabled="!company.active && creating">{{ company.legal_name }}</option>
                        </select>
                    </label>
                    <label class="space-y-1">Sucursal
                        <select v-model="form.branch_id" class="block min-h-11 w-full rounded-md border bg-background px-3"><option value="">Sin informar</option><option v-for="entry in branchesForCompany" :key="entry.id" :value="entry.id">{{ entry.name }}</option></select>
                    </label>
                    <label class="space-y-1">Cargo
                        <select v-model="form.position_id" class="block min-h-11 w-full rounded-md border bg-background px-3"><option value="">Sin informar</option><option v-for="entry in positionsForCompany" :key="entry.id" :value="entry.id">{{ entry.name }}</option></select>
                    </label>
                    <label class="space-y-1">Estado
                        <select v-model="form.status" class="block min-h-11 w-full rounded-md border bg-background px-3">
                            <option value="ACTIVE">Activo</option><option value="INACTIVE">Inactivo</option>
                            <option v-if="employee?.status && !['ACTIVE', 'INACTIVE'].includes(String(employee.status))" :value="employee.status">{{ employee.status }}</option>
                        </select>
                    </label>
                    <label v-for="field in fields" :key="field.name" class="space-y-1">{{ field.label }}
                        <input v-model="form[field.name]" :type="field.type" :required="'required' in field" :step="field.type === 'number' ? '0.01' : undefined" :aria-invalid="!!form.errors[field.name]" class="block min-h-11 w-full rounded-md border bg-background px-3" />
                        <span v-if="form.errors[field.name]" class="text-sm text-destructive">{{ form.errors[field.name] }}</span>
                    </label>
                </div>
                <ul v-if="form.hasErrors" role="alert" class="list-inside list-disc text-sm text-destructive"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul>
                <div class="flex flex-wrap items-center gap-3">
                    <button class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground" :disabled="form.processing">Guardar ficha</button>
                    <Link :href="previous" class="inline-flex min-h-11 items-center px-3 underline">Cancelar</Link>
                </div>
            </form>
        </main>
    </AppLayout>
</template>
