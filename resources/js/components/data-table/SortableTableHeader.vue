<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowDownUp, ArrowUp } from '@lucide/vue';

defineProps<{
    label: string;
    href: string;
    direction?: 'asc' | 'desc';
}>();
</script>

<template>
    <th
        scope="col"
        :aria-sort="
            direction === 'asc'
                ? 'ascending'
                : direction === 'desc'
                  ? 'descending'
                  : undefined
        "
        class="px-2 font-semibold"
    >
        <Link
            :href="href"
            :aria-label="`${label}: ordenar ${direction === 'asc' ? 'de forma descendente' : 'de forma ascendente'}`"
            class="inline-flex min-h-11 items-center gap-2 rounded-md px-2 text-left hover:bg-secondary focus-visible:outline-2 focus-visible:outline-ring data-loading:animate-pulse motion-reduce:animate-none"
            preserve-scroll
            preserve-state
        >
            {{ label }}
            <ArrowUp
                v-if="direction === 'asc'"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            <ArrowDown
                v-else-if="direction === 'desc'"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            <ArrowDownUp
                v-else
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
        </Link>
    </th>
</template>
