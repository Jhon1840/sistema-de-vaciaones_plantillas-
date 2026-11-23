<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Configuración de apariencia',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Configuración de apariencia" />

    <h1 class="sr-only">Configuración de apariencia</h1>

    <div
        class="space-y-6 rounded-2xl border border-border/80 bg-card p-5 shadow-surface sm:p-7"
    >
        <Heading
            variant="small"
            title="Configuración de apariencia"
            description="Cambie la apariencia de su cuenta"
        />
        <AppearanceTabs />
    </div>
</template>
