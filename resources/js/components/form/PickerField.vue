<script setup lang="ts">
import type { Component } from 'vue';
import { useId } from 'vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';

defineProps<{
    label: string;
    value: string;
    placeholder: string;
    icon: Component;
    error?: string;
}>();

const open = defineModel<boolean>('open', { required: true });
const id = useId();
const emit = defineEmits<{ openAutoFocus: [event: Event] }>();
</script>

<template>
    <div class="min-w-0 space-y-1">
        <span :id="`${id}-label`" class="block text-sm font-medium">{{
            label
        }}</span>
        <PopoverRoot v-model:open="open">
            <PopoverTrigger
                type="button"
                :aria-labelledby="`${id}-label ${id}-value`"
                :aria-describedby="error ? `${id}-error` : undefined"
                :aria-invalid="Boolean(error)"
                class="flex min-h-11 w-full items-center justify-between gap-3 rounded-md border border-border bg-background px-3 text-left text-sm hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring aria-invalid:border-destructive"
            >
                <span
                    :id="`${id}-value`"
                    :class="{ 'text-muted-foreground': !value }"
                >
                    {{ value || placeholder }}
                </span>
                <component
                    :is="icon"
                    aria-hidden="true"
                    class="size-4 shrink-0 text-muted-foreground"
                />
            </PopoverTrigger>
            <PopoverPortal>
                <PopoverContent
                    align="start"
                    :side-offset="6"
                    :collision-padding="8"
                    :aria-labelledby="`${id}-label`"
                    class="z-50 max-h-(--reka-popover-content-available-height) w-[min(20.5rem,calc(100vw-1rem))] overflow-y-auto rounded-xl border border-border bg-popover p-3 text-popover-foreground shadow-lg"
                    @open-auto-focus="emit('openAutoFocus', $event)"
                >
                    <slot />
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
        <p v-if="error" :id="`${id}-error`" class="text-sm text-destructive">
            {{ error }}
        </p>
    </div>
</template>
