<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    Building2,
    ExternalLink,
    Video,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

const page = usePage();
const resources = [
    {
        label: 'Documentación',
        href: 'https://laravel.com/docs',
        icon: BookOpen,
    },
    { label: 'Videotutoriales', href: 'https://laracasts.com', icon: Video },
    {
        label: 'Implementar ahora',
        href: 'https://cloud.laravel.com',
        icon: ExternalLink,
    },
];
</script>

<template>
    <Head title="Bienvenido" />

    <main
        class="grid min-h-svh place-items-center bg-background px-4 py-8 sm:px-6"
    >
        <article
            class="grid w-full max-w-5xl overflow-hidden rounded-2xl border border-border/80 bg-card text-card-foreground shadow-surface md:grid-cols-[1.15fr_1fr]"
        >
            <section
                class="flex flex-col items-start bg-sidebar p-6 text-sidebar-foreground sm:p-10 lg:p-12"
            >
                <span
                    class="mb-6 grid size-12 place-items-center rounded-xl bg-sidebar-primary"
                >
                    <Building2
                        class="size-6 text-sidebar-primary-foreground"
                        aria-hidden="true"
                    />
                </span>
                <p
                    class="mb-2 text-xs font-semibold tracking-[0.16em] text-sidebar-foreground/70 uppercase"
                >
                    Recursos humanos
                </p>
                <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">
                    {{ page.props.name }}
                </h1>
                <p
                    class="mt-3 max-w-sm text-sm leading-relaxed text-sidebar-foreground/85 sm:text-base"
                >
                    Acceda a su espacio de recursos humanos.
                </p>
                <Button as-child size="lg" class="mt-6">
                    <Link :href="page.props.auth.user ? dashboard() : login()">
                        {{ page.props.auth.user ? 'Inicio' : 'Iniciar sesión' }}
                        <ArrowRight aria-hidden="true" />
                    </Link>
                </Button>
            </section>

            <section
                aria-labelledby="welcome-resources"
                class="p-6 sm:p-10 lg:p-12"
            >
                <h2 id="welcome-resources" class="text-base font-semibold">
                    Recursos
                </h2>
                <p
                    class="mt-1 mb-4 text-sm leading-relaxed text-muted-foreground"
                >
                    Enlaces de referencia para acompañar su trabajo.
                </p>
                <ul class="divide-y divide-border">
                    <li v-for="resource in resources" :key="resource.href">
                        <a
                            :href="resource.href"
                            :aria-label="`${resource.label} (se abre en una nueva pestaña)`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex min-h-11 items-center gap-3 rounded-md px-2 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring motion-reduce:transition-none"
                        >
                            <component
                                :is="resource.icon"
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ resource.label }}
                            <ExternalLink
                                class="ml-auto size-3.5 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </a>
                    </li>
                </ul>
            </section>
        </article>
    </main>
</template>
