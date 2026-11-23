<script setup lang="ts">
import {
    ArrowRight,
    CircleHelp,
    FileSpreadsheet,
    LayoutGrid,
    UserRound,
    UsersRound,
} from '@lucide/vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';

const page = usePage<{
    auth: {
        user: {
            name?: string | null;
            email?: string | null;
            is_admin: boolean;
        } | null;
    };
}>();

const firstName = computed(() => {
    const name = page.props.auth.user?.name?.trim();

    return name?.split(/\s+/)[0] ?? '';
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Inicio',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Inicio" />

    <main
        class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 sm:py-8 lg:px-8"
    >
        <section
            aria-labelledby="dashboard-title"
            class="relative isolate overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-surface"
        >
            <div
                aria-hidden="true"
                class="pointer-events-none absolute -top-24 -right-20 z-0 size-72 rounded-full border border-primary/10"
            >
                <div
                    class="absolute inset-8 rounded-full border border-primary/10"
                />
                <div
                    class="absolute inset-16 rounded-full border border-primary/10"
                />
            </div>

            <div
                class="relative z-10 flex flex-col gap-6 p-6 sm:p-8 md:flex-row md:items-center md:justify-between"
            >
                <div class="max-w-2xl">
                    <p
                        class="inline-flex items-center rounded-full bg-secondary px-3 py-1 text-xs font-semibold tracking-[0.12em] text-primary uppercase"
                    >
                        Panel de administración
                    </p>
                    <h1
                        id="dashboard-title"
                        class="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl"
                    >
                        Bienvenido nuevamente<span v-if="firstName"
                            >, {{ firstName }}</span
                        >
                    </h1>
                    <p
                        class="mt-3 max-w-xl text-sm leading-6 text-muted-foreground sm:text-base"
                    >
                        Acceda a las herramientas de personal y a los datos de
                        su cuenta.
                    </p>
                </div>

                <div
                    aria-hidden="true"
                    class="hidden size-20 shrink-0 items-center justify-center rounded-2xl border border-border bg-secondary text-primary sm:flex"
                >
                    <LayoutGrid class="size-10" :stroke-width="1.75" />
                </div>
            </div>
        </section>

        <nav
            v-if="page.props.auth.user?.is_admin"
            aria-label="Accesos rápidos"
            class="grid gap-4 sm:grid-cols-2"
        >
            <Link
                href="/admin/employees"
                class="group flex min-h-24 items-center gap-4 rounded-xl border border-border bg-card p-5 shadow-surface hover:border-primary/40 hover:bg-secondary/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-secondary text-primary"
                    ><UsersRound class="size-5" :stroke-width="1.75"
                /></span>
                <span class="min-w-0 flex-1"
                    ><strong class="block font-semibold">Empleados</strong
                    ><span class="text-sm text-muted-foreground"
                        >Consultar y gestionar personal</span
                    ></span
                >
                <ArrowRight
                    class="size-4 shrink-0 text-muted-foreground group-hover:text-primary"
                />
            </Link>
            <Link
                href="/admin/payroll"
                class="group flex min-h-24 items-center gap-4 rounded-xl border border-border bg-card p-5 shadow-surface hover:border-primary/40 hover:bg-secondary/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <span
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-secondary text-primary"
                    ><FileSpreadsheet class="size-5" :stroke-width="1.75"
                /></span>
                <span class="min-w-0 flex-1"
                    ><strong class="block font-semibold"
                        >Planillas mensuales</strong
                    ><span class="text-sm text-muted-foreground"
                        >Revisar períodos y reportes</span
                    ></span
                >
                <ArrowRight
                    class="size-4 shrink-0 text-muted-foreground group-hover:text-primary"
                />
            </Link>
        </nav>

        <div
            class="grid gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(17rem,0.8fr)]"
        >
            <section
                aria-labelledby="employee-records-title"
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            >
                <div class="flex items-start gap-4">
                    <div
                        class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-info text-info-foreground"
                    >
                        <UsersRound class="size-6" :stroke-width="1.75" />
                    </div>
                    <div>
                        <p
                            class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Organización
                        </p>
                        <h2
                            id="employee-records-title"
                            class="mt-1 text-lg font-semibold tracking-tight text-card-foreground"
                        >
                            Datos del personal
                        </h2>
                        <p
                            class="mt-2 max-w-xl text-sm leading-6 text-muted-foreground"
                        >
                            Mantenga actualizados los datos del personal.
                        </p>
                    </div>
                </div>

                <div
                    class="mt-6 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-5"
                >
                    <p class="text-sm text-muted-foreground">
                        <template v-if="page.props.auth.user?.is_admin">
                            Agregue empleados con la plantilla XLSX.
                        </template>
                        <template v-else>
                            La gestión del personal está disponible para
                            administradores.
                        </template>
                    </p>

                    <Button
                        v-if="page.props.auth.user?.is_admin"
                        as-child
                        size="lg"
                        class="h-11"
                    >
                        <Link href="/admin/employees/import">
                            Importar empleados
                            <ArrowRight class="size-4" />
                        </Link>
                    </Button>
                </div>
            </section>

            <section
                aria-labelledby="account-title"
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            >
                <div class="flex items-start gap-4">
                    <div
                        class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-secondary text-primary"
                    >
                        <UserRound class="size-6" :stroke-width="1.75" />
                    </div>
                    <div class="min-w-0">
                        <p
                            class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Sesión iniciada
                        </p>
                        <h2
                            id="account-title"
                            class="mt-1 text-lg font-semibold tracking-tight text-card-foreground"
                        >
                            {{ page.props.auth.user?.name || 'Su cuenta' }}
                        </h2>
                        <p
                            class="mt-2 text-sm break-words text-muted-foreground"
                        >
                            {{
                                page.props.auth.user?.email ||
                                'Datos de la cuenta no disponibles'
                            }}
                        </p>
                    </div>
                </div>

                <Button
                    as-child
                    variant="outline"
                    class="mt-6 h-11 w-full justify-between rounded-lg"
                >
                    <Link :href="edit()">
                        Administrar perfil
                        <ArrowRight class="size-4" />
                    </Link>
                </Button>
            </section>
        </div>

        <aside
            aria-labelledby="support-note-title"
            class="flex flex-col gap-4 rounded-2xl border border-border bg-muted/70 p-5 sm:flex-row sm:items-center sm:p-6"
        >
            <div
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-success text-success-foreground"
            >
                <CircleHelp class="size-5" :stroke-width="1.75" />
            </div>
            <div>
                <p
                    class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                >
                    ¿Necesita ayuda?
                </p>
                <h2
                    id="support-note-title"
                    class="mt-1 font-semibold text-foreground"
                >
                    Contacte al administrador de soporte
                </h2>
                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                    Puede ayudarle a recuperar el acceso a su cuenta y al
                    sistema.
                </p>
            </div>
        </aside>
    </main>
</template>
