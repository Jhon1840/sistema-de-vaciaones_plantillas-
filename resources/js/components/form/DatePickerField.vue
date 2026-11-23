<script setup lang="ts">
import { parseDate, type DateValue } from '@internationalized/date';
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNext,
    CalendarPrev,
    CalendarRoot,
} from 'reka-ui';
import { computed, ref } from 'vue';
import PickerField from './PickerField.vue';

const props = defineProps<{ label: string; min?: string; error?: string }>();
const model = defineModel<string>({ required: true });
const open = ref(false);
const selected = computed(() =>
    model.value ? parseDate(model.value) : undefined,
);
const minDate = computed(() => (props.min ? parseDate(props.min) : undefined));
const formatter = new Intl.DateTimeFormat('es-BO', {
    dateStyle: 'long',
    timeZone: 'UTC',
});
const display = computed(() =>
    selected.value ? formatter.format(selected.value.toDate('UTC')) : '',
);
const monthButton =
    'grid size-11 place-items-center rounded-md hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring disabled:opacity-40';

function selectDate(value: DateValue | DateValue[] | undefined): void {
    if (!value || Array.isArray(value)) return;
    model.value = value.toString();
    open.value = false;
}
</script>

<template>
    <PickerField
        v-model:open="open"
        :label="label"
        :value="display"
        placeholder="Seleccionar fecha"
        :icon="CalendarDays"
        :error="error"
        @open-auto-focus.prevent
    >
        <CalendarRoot
            v-slot="{ grid, weekDays }"
            :model-value="selected"
            :min-value="minDate"
            :calendar-label="label"
            locale="es-BO"
            :week-starts-on="1"
            weekday-format="short"
            initial-focus
            prevent-deselect
            fixed-weeks
            disable-days-outside-current-view
            @update:model-value="selectDate"
        >
            <CalendarHeader
                class="mb-2 flex items-center justify-between gap-1"
            >
                <CalendarPrev :class="monthButton" aria-label="Mes anterior">
                    <ChevronLeft class="size-4" aria-hidden="true" />
                </CalendarPrev>
                <CalendarHeading
                    class="text-center text-sm font-semibold capitalize"
                />
                <CalendarNext :class="monthButton" aria-label="Mes siguiente">
                    <ChevronRight class="size-4" aria-hidden="true" />
                </CalendarNext>
            </CalendarHeader>
            <CalendarGrid
                v-for="month in grid"
                :key="month.value.toString()"
                class="w-full table-fixed text-center"
            >
                <CalendarGridHead>
                    <CalendarGridRow>
                        <CalendarHeadCell
                            v-for="(day, index) in weekDays"
                            :key="index"
                            class="pb-1 text-xs font-medium text-muted-foreground"
                        >
                            {{ day }}
                        </CalendarHeadCell>
                    </CalendarGridRow>
                </CalendarGridHead>
                <CalendarGridBody>
                    <CalendarGridRow
                        v-for="(week, index) in month.rows"
                        :key="index"
                    >
                        <CalendarCell
                            v-for="day in week"
                            :key="day.toString()"
                            :date="day"
                            class="p-0"
                        >
                            <CalendarCellTrigger
                                :day="day"
                                :month="month.value"
                                class="grid h-10 place-items-center rounded-md text-sm tabular-nums hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring data-disabled:opacity-40 data-outside-view:invisible data-selected:bg-primary data-selected:font-semibold data-selected:text-primary-foreground data-today:underline min-[360px]:h-11"
                            />
                        </CalendarCell>
                    </CalendarGridRow>
                </CalendarGridBody>
            </CalendarGrid>
        </CalendarRoot>
    </PickerField>
</template>
