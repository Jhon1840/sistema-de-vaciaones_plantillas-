<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex min-h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-4 py-2 sm:px-6"
    >
        <div class="flex min-w-0 items-center gap-3">
            <SidebarTrigger class="size-11 shrink-0 border border-border" />
            <span
                v-if="breadcrumbs.length"
                aria-hidden="true"
                class="h-6 w-px shrink-0 bg-border"
            />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
    </header>
</template>
