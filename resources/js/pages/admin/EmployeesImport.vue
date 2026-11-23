<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleHelp,
    Download,
    FileSpreadsheet,
    LoaderCircle,
} from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';

type Company = {
    id: number;
    legal_name: string;
};

defineProps<{
    companies: Company[];
}>();

const page = usePage<{ flash: { success?: string | null } }>();
const form = useForm<{ company_id: string; file: File | null }>({
    company_id: '',
    file: null,
});
const fileInput = ref<HTMLInputElement | null>(null);

function selectFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
}

function submit(): void {
    form.post('/admin/employees/import', {
        forceFormData: true,
        onSuccess: () => {
            form.reset('file');
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}
</script>

<template>
    <Head title="Importar empleados" />

    <main
        class="mx-auto flex w-full max-w-6xl flex-col gap-7 px-4 py-7 sm:px-6 lg:px-8"
    >
        <header
            class="flex flex-col gap-5 border-b border-border pb-6 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="max-w-2xl">
                <p
                    class="inline-flex items-center gap-2 text-sm font-semibold text-primary"
                >
                    <span
                        aria-hidden="true"
                        class="size-2 rounded-full bg-info"
                    />
                    Administración
                </p>
                <h1
                    class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
                >
                    Importar empleados
                </h1>
                <p
                    class="mt-3 text-sm leading-6 text-muted-foreground sm:text-base"
                >
                    Cargue un archivo XLSX para agregar empleados. Si contiene
                    errores o códigos duplicados, no se importará ninguna fila.
                </p>
            </div>
            <a
                href="/admin/employees/import/template"
                download="employee-import-template.xlsx"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium text-foreground shadow-sm transition-[scale,color,background-color,border-color,box-shadow] duration-150 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-safe:active:scale-[0.96]"
            >
                <Download aria-hidden="true" class="size-4" />
                Descargar plantilla
            </a>
        </header>

        <div
            class="grid gap-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(17rem,0.85fr)]"
        >
            <section
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
            >
                <div class="mb-6 flex items-start gap-4">
                    <div
                        class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-secondary text-primary"
                    >
                        <FileSpreadsheet
                            aria-hidden="true"
                            class="size-6"
                            :stroke-width="1.75"
                        />
                    </div>
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Directorio de empleados
                        </p>
                        <h2
                            class="mt-1 text-xl font-semibold tracking-tight text-card-foreground"
                        >
                            Cargar archivo Excel
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-muted-foreground">
                            Seleccione la empresa y luego el archivo XLSX de
                            empleados.
                        </p>
                    </div>
                </div>

                <div
                    v-if="page.props.flash?.success"
                    role="status"
                    aria-live="polite"
                    class="mb-6 flex items-start gap-3 rounded-xl border border-success bg-success px-4 py-3 text-sm text-success-foreground"
                >
                    <CircleCheck
                        aria-hidden="true"
                        class="mt-0.5 size-5 shrink-0"
                        :stroke-width="2"
                    />
                    <p>{{ page.props.flash.success }}</p>
                </div>

                <form class="space-y-6" @submit.prevent="submit">
                    <div class="space-y-2">
                        <label
                            for="company_id"
                            class="text-sm font-medium text-foreground"
                        >
                            Empresa
                        </label>
                        <select
                            id="company_id"
                            v-model="form.company_id"
                            required
                            class="min-h-11 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground shadow-sm transition-[border-color,box-shadow] duration-150 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :aria-invalid="Boolean(form.errors.company_id)"
                            :aria-describedby="
                                form.errors.company_id
                                    ? 'company-error'
                                    : undefined
                            "
                        >
                            <option value="" disabled>
                                Seleccione una empresa
                            </option>
                            <option
                                v-for="company in companies"
                                :key="company.id"
                                :value="String(company.id)"
                            >
                                {{ company.legal_name }}
                            </option>
                        </select>
                        <p
                            v-if="form.errors.company_id"
                            id="company-error"
                            class="rounded-lg bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.company_id }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <label
                            for="employee-file"
                            class="text-sm font-medium text-foreground"
                        >
                            Archivo Excel de empleados
                        </label>
                        <input
                            id="employee-file"
                            ref="fileInput"
                            type="file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            required
                            class="block min-h-12 w-full rounded-lg border border-input bg-background text-sm text-foreground file:mr-4 file:min-h-12 file:border-0 file:border-r file:border-input file:bg-muted file:px-4 file:font-medium file:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :aria-invalid="Boolean(form.errors.file)"
                            :aria-describedby="
                                form.errors.file
                                    ? 'file-help file-error'
                                    : 'file-help'
                            "
                            @change="selectFile"
                        />
                        <p
                            id="file-help"
                            class="text-sm leading-5 text-muted-foreground"
                        >
                            Solo XLSX, hasta 10 MB y 5.000 filas de empleados.
                        </p>
                        <p
                            v-if="form.errors.file"
                            id="file-error"
                            class="rounded-lg bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            role="alert"
                        >
                            {{ form.errors.file }}
                        </p>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-3 border-t border-border pt-5"
                    >
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="
                                form.processing || companies.length === 0
                            "
                            class="min-h-11 min-w-44"
                        >
                            <LoaderCircle
                                v-if="form.processing"
                                aria-hidden="true"
                                class="size-4 motion-safe:animate-spin"
                            />
                            <span>{{
                                form.processing
                                    ? 'Importando…'
                                    : 'Importar empleados'
                            }}</span>
                        </Button>
                        <p
                            v-if="companies.length === 0"
                            role="status"
                            class="text-sm text-muted-foreground"
                        >
                            Agregue una empresa activa antes de importar
                            empleados.
                        </p>
                    </div>
                </form>
            </section>

            <aside
                class="h-fit rounded-2xl border border-border bg-muted/60 p-5 sm:p-6"
            >
                <h2
                    class="text-lg font-semibold tracking-tight text-foreground"
                >
                    Requisitos del archivo
                </h2>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Revise estos puntos antes de cargar el archivo.
                </p>

                <ul class="mt-5 space-y-4 text-sm leading-6 text-foreground">
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Use la primera hoja y conserve los encabezados de la
                        plantilla.
                    </li>
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Ingrese las fechas con el formato AAAA-MM-DD.
                    </li>
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Guarde los códigos y documentos como texto para
                        conservar los ceros iniciales.
                    </li>
                </ul>

                <div
                    class="mt-6 flex items-start gap-3 rounded-xl border border-info/40 bg-info/15 p-4 text-foreground"
                >
                    <CircleHelp
                        aria-hidden="true"
                        class="mt-0.5 size-5 shrink-0"
                        :stroke-width="1.75"
                    />
                    <p class="text-sm leading-5">
                        La carga se rechaza por completo si hay errores o
                        códigos duplicados.
                    </p>
                </div>
            </aside>
        </div>
    </main>
</template>
