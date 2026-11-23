<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { numberedPageWindow, type TablePage } from './pagination';

const props = defineProps<{
    page: TablePage;
    pageSizes: readonly number[];
    label: string;
}>();

const emit = defineEmits<{ pageSizeChange: [size: number] }>();
const pages = computed(() => numberedPageWindow(props.page.links));
const controlClass =
    'min-h-11 min-w-11 data-loading:animate-pulse motion-reduce:animate-none';
const arrowClass = buttonVariants({
    variant: 'outline',
    size: 'icon',
    class: controlClass,
});
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 rounded-xl border border-border bg-card px-4 py-3 text-sm shadow-surface"
    >
        <p aria-live="polite" class="text-muted-foreground tabular-nums">
            <template v-if="page.total">
                Mostrando {{ page.from }}–{{ page.to }} de {{ page.total }}
            </template>
            <template v-else>0 resultados</template>
        </p>
        <label class="inline-flex items-center gap-2 text-muted-foreground">
            Por página
            <select
                :value="page.per_page"
                class="min-h-11 rounded-md border border-border bg-background px-2 text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                @change="
                    emit(
                        'pageSizeChange',
                        Number(($event.target as HTMLSelectElement).value),
                    )
                "
            >
                <option v-for="size in pageSizes" :key="size" :value="size">
                    {{ size }}
                </option>
            </select>
        </label>
        <nav
            v-if="page.last_page > 1"
            :aria-label="label"
            class="flex w-full flex-wrap items-center gap-2 xl:w-auto"
        >
            <Link
                v-if="page.prev_page_url"
                :href="page.prev_page_url"
                :class="arrowClass"
                aria-label="Página anterior"
                preserve-scroll
                preserve-state
            >
                <ChevronLeft aria-hidden="true" />
            </Link>
            <Button
                v-else
                variant="outline"
                size="icon"
                :class="controlClass"
                aria-label="Página anterior"
                disabled
            >
                <ChevronLeft aria-hidden="true" />
            </Button>
            <span class="px-1 text-muted-foreground tabular-nums sm:hidden">
                Página {{ page.current_page }} de {{ page.last_page }}
            </span>
            <div class="hidden flex-wrap items-center gap-2 sm:flex">
                <template
                    v-for="(item, index) in pages"
                    :key="item.page ?? `gap-${index}`"
                >
                    <Link
                        v-if="item.url && item.page"
                        :href="item.url"
                        :aria-label="`Página ${item.page}`"
                        :aria-current="item.active ? 'page' : undefined"
                        :class="
                            buttonVariants({
                                variant: item.active ? 'default' : 'outline',
                                size: 'icon',
                                class: `${controlClass} tabular-nums`,
                            })
                        "
                        preserve-scroll
                        preserve-state
                    >
                        {{ item.page }}
                    </Link>
                    <span
                        v-else
                        aria-hidden="true"
                        class="px-1 text-muted-foreground"
                        >…</span
                    >
                </template>
            </div>
            <Link
                v-if="page.next_page_url"
                :href="page.next_page_url"
                :class="arrowClass"
                aria-label="Página siguiente"
                preserve-scroll
                preserve-state
            >
                <ChevronRight aria-hidden="true" />
            </Link>
            <Button
                v-else
                variant="outline"
                size="icon"
                :class="controlClass"
                aria-label="Página siguiente"
                disabled
            >
                <ChevronRight aria-hidden="true" />
            </Button>
        </nav>
    </div>
</template>
