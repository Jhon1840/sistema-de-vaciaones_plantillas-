<script setup lang="ts">
import { Clock3 } from '@lucide/vue';
import { computed, ref, useId, watch } from 'vue';
import { Button } from '@/components/ui/button';
import PickerField from './PickerField.vue';

defineProps<{ label: string; error?: string }>();
const model = defineModel<string>({ required: true });
const open = ref(false);
const hour = ref(0);
const minute = ref(0);
const afternoon = computed(() => hour.value >= 12);
const name = useId();
const pad = (value: number) => String(value).padStart(2, '0');
const formatted = computed(() => `${pad(hour.value)}:${pad(minute.value)}`);
const hours = Array.from({ length: 12 }, (_, index) => {
    const angle = (index * Math.PI) / 6;
    return {
        index,
        left: `${50 + 38 * Math.sin(angle)}%`,
        top: `${50 - 38 * Math.cos(angle)}%`,
    };
});

watch(open, (isOpen) => {
    if (!isOpen) return;
    const [hours = 0, minutes = 0] = model.value.split(':').map(Number);
    hour.value = hours;
    minute.value = minutes;
});

function setAfternoon(value: boolean): void {
    hour.value = (hour.value % 12) + (value ? 12 : 0);
}

function commit(value: string): void {
    model.value = value;
    open.value = false;
}
</script>

<template>
    <PickerField
        v-model:open="open"
        :label="label"
        :value="model"
        placeholder="Seleccionar hora"
        :icon="Clock3"
        :error="error"
    >
        <div class="mb-3 flex items-center justify-between gap-2">
            <output
                aria-live="polite"
                class="text-lg font-semibold tabular-nums"
                >{{ formatted }}</output
            >
            <div class="flex gap-1" role="group" aria-label="Franja horaria">
                <Button
                    type="button"
                    :variant="!afternoon ? 'default' : 'outline'"
                    :aria-pressed="!afternoon"
                    size="sm"
                    class="min-h-11"
                    @click="setAfternoon(false)"
                    >00–11 h</Button
                >
                <Button
                    type="button"
                    :variant="afternoon ? 'default' : 'outline'"
                    :aria-pressed="afternoon"
                    size="sm"
                    class="min-h-11"
                    @click="setAfternoon(true)"
                    >12–23 h</Button
                >
            </div>
        </div>
        <fieldset class="mx-auto w-fit">
            <legend class="sr-only">Horas del reloj</legend>
            <div class="relative size-60 rounded-full bg-muted">
                <span
                    aria-hidden="true"
                    class="absolute top-1/2 left-1/2 h-[38%] w-0.5 origin-top rounded-full bg-primary/60"
                    :style="{ rotate: `${180 + (hour % 12) * 30}deg` }"
                />
                <span
                    aria-hidden="true"
                    class="absolute top-1/2 left-1/2 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary"
                />
                <label
                    v-for="item in hours"
                    :key="item.index"
                    class="absolute size-11 -translate-x-1/2 -translate-y-1/2 cursor-pointer"
                    :style="{ left: item.left, top: item.top }"
                >
                    <input
                        v-model="hour"
                        :name="name"
                        :value="item.index + (afternoon ? 12 : 0)"
                        type="radio"
                        class="peer sr-only"
                    />
                    <span
                        class="grid size-full place-items-center rounded-full text-sm font-medium tabular-nums peer-checked:bg-primary peer-checked:text-primary-foreground peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ring hover:bg-background"
                    >
                        {{ pad(item.index + (afternoon ? 12 : 0)) }}
                    </span>
                </label>
            </div>
        </fieldset>
        <label
            class="mt-3 flex items-center justify-between gap-2 text-sm font-medium"
        >
            Minutos
            <select
                v-model="minute"
                class="min-h-11 rounded-md border border-border bg-background px-3 tabular-nums focus-visible:outline-2 focus-visible:outline-ring"
            >
                <option v-for="value in 60" :key="value" :value="value - 1">
                    {{ pad(value - 1) }}
                </option>
            </select>
        </label>
        <div class="mt-3 flex justify-end gap-2 border-t border-border pt-3">
            <Button
                v-if="model"
                type="button"
                variant="ghost"
                class="min-h-11"
                @click="commit('')"
                >Quitar hora</Button
            >
            <Button type="button" class="min-h-11" @click="commit(formatted)"
                >Aplicar</Button
            >
        </div>
    </PickerField>
</template>
