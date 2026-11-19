<script setup lang="ts">
import {
    ArrowRight,
    CircleHelp,
    LifeBuoy,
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
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <main
        class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 sm:py-8 lg:px-8"
    >
        <section
            aria-labelledby="dashboard-title"
            class="relative isolate overflow-hidden rounded-2xl bg-primary text-primary-foreground shadow-sm"
        >
            <div
                aria-hidden="true"
                class="pointer-events-none absolute -top-24 -right-20 z-0 size-72 rounded-full border border-white/10"
            >
                <div
                    class="absolute inset-8 rounded-full border border-white/10"
                />
                <div
                    class="absolute inset-16 rounded-full border border-white/10"
                />
            </div>

            <div
                class="relative z-10 flex flex-col gap-6 p-6 sm:p-8 md:flex-row md:items-center md:justify-between"
            >
                <div class="max-w-2xl">
                    <p
                        class="inline-flex items-center rounded-full bg-white/10 px-3 py-1 text-xs font-semibold tracking-[0.12em] text-white uppercase"
                    >
                        Help desk workspace
                    </p>
                    <h1
                        id="dashboard-title"
                        class="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl"
                    >
                        Welcome back<span v-if="firstName"
                            >, {{ firstName }}</span
                        >
                    </h1>
                    <p
                        class="mt-3 max-w-xl text-sm leading-6 text-white/80 sm:text-base"
                    >
                        Your home for employee support tools and account
                        details.
                    </p>
                </div>

                <div
                    aria-hidden="true"
                    class="hidden size-20 shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 sm:flex"
                >
                    <LifeBuoy class="size-10" :stroke-width="1.75" />
                </div>
            </div>
        </section>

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
                            Organization
                        </p>
                        <h2
                            id="employee-records-title"
                            class="mt-1 text-lg font-semibold tracking-tight text-card-foreground"
                        >
                            Employee records
                        </h2>
                        <p
                            class="mt-2 max-w-xl text-sm leading-6 text-muted-foreground"
                        >
                            Keep employee records ready for your help desk team.
                        </p>
                    </div>
                </div>

                <div
                    class="mt-6 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-5"
                >
                    <p class="text-sm text-muted-foreground">
                        <template v-if="page.props.auth.user?.is_admin">
                            Add employees using the XLSX import template.
                        </template>
                        <template v-else>
                            Employee record management is available to
                            administrators.
                        </template>
                    </p>

                    <Button
                        v-if="page.props.auth.user?.is_admin"
                        as-child
                        size="lg"
                        class="h-11"
                    >
                        <Link href="/admin/employees/import">
                            Import employees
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
                            Signed in
                        </p>
                        <h2
                            id="account-title"
                            class="mt-1 text-lg font-semibold tracking-tight text-card-foreground"
                        >
                            {{ page.props.auth.user?.name || 'Your account' }}
                        </h2>
                        <p
                            class="mt-2 text-sm break-words text-muted-foreground"
                        >
                            {{
                                page.props.auth.user?.email ||
                                'Account details unavailable'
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
                        Manage profile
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
                    Need help?
                </p>
                <h2
                    id="support-note-title"
                    class="mt-1 font-semibold text-foreground"
                >
                    Contact your local support administrator
                </h2>
                <p class="mt-1 text-sm leading-6 text-muted-foreground">
                    They can help with access to your account and workspace.
                </p>
            </div>
        </aside>
    </main>
</template>
