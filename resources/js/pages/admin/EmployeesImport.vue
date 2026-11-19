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
    <Head title="Import employees" />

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
                    Administration
                </p>
                <h1
                    class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
                >
                    Import employees
                </h1>
                <p
                    class="mt-3 text-sm leading-6 text-muted-foreground sm:text-base"
                >
                    Upload an XLSX workbook to add employees to a company.
                    Imports are all-or-nothing; duplicate employee codes are
                    rejected.
                </p>
            </div>
            <a
                href="/admin/employees/import/template"
                download="employee-import-template.xlsx"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium text-foreground shadow-sm transition-[scale,color,background-color,border-color,box-shadow] duration-150 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-safe:active:scale-[0.96]"
            >
                <Download aria-hidden="true" class="size-4" />
                Download template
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
                            Employee directory
                        </p>
                        <h2
                            class="mt-1 text-xl font-semibold tracking-tight text-card-foreground"
                        >
                            Upload a workbook
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-muted-foreground">
                            Choose the company, then select the employee XLSX
                            file.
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
                            Company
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
                            <option value="" disabled>Select a company</option>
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
                            Employee workbook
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
                            XLSX only; maximum file size 10 MB and 5,000
                            employee rows.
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
                                    ? 'Importing…'
                                    : 'Import employees'
                            }}</span>
                        </Button>
                        <p
                            v-if="companies.length === 0"
                            role="status"
                            class="text-sm text-muted-foreground"
                        >
                            Add an active company before importing employees.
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
                    Workbook checklist
                </h2>
                <p class="mt-2 text-sm leading-6 text-muted-foreground">
                    Check these details before uploading to prevent avoidable
                    import errors.
                </p>

                <ul class="mt-5 space-y-4 text-sm leading-6 text-foreground">
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Use the first worksheet and keep the template headers.
                    </li>
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Enter dates as YYYY-MM-DD.
                    </li>
                    <li class="flex gap-3">
                        <span
                            class="mt-2 size-1.5 shrink-0 rounded-full bg-primary"
                        />
                        Store employee codes and identity documents as text to
                        preserve leading zeros.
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
                        The import is all-or-nothing, and duplicate employee
                        codes are rejected.
                    </p>
                </div>
            </aside>
        </div>
    </main>
</template>
