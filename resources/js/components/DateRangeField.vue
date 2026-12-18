<script setup>
import { computed, ref, watch } from 'vue';
import { mdiCalendarRange } from '@mdi/js';

/**
 * One field for a date range: a calendar to pick the first and last day, plus quick choices.
 * v-model:from and v-model:to hold "YYYY-MM-DD" strings, or '' for no limit.
 */
defineProps({
    label: { type: String, default: 'Dates' },
});
const from = defineModel('from', { type: String, default: '' });
const to = defineModel('to', { type: String, default: '' });

const open = ref(false);
const picked = ref([]);

/** "YYYY-MM-DD" in local time, so a date never shifts by a day. */
const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const parse = (value) => {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day);
};
const shortDate = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric' });
const fullDate = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

const text = computed(() => {
    if (!from.value && !to.value) {
        return '';
    }
    if (from.value && to.value && from.value === to.value) {
        return fullDate.format(parse(from.value));
    }
    if (from.value && to.value) {
        const start = parse(from.value);
        const end = parse(to.value);
        return start.getFullYear() === end.getFullYear()
            ? `${shortDate.format(start)} – ${fullDate.format(end)}`
            : `${fullDate.format(start)} – ${fullDate.format(end)}`;
    }
    return from.value ? `From ${fullDate.format(parse(from.value))}` : `Until ${fullDate.format(parse(to.value))}`;
});

function daysAgo(days) {
    const date = new Date();
    date.setDate(date.getDate() - days);
    return date;
}

const presets = [
    { title: 'Today', range: () => [new Date(), new Date()] },
    { title: 'Yesterday', range: () => [daysAgo(1), daysAgo(1)] },
    { title: 'Last 7 days', range: () => [daysAgo(6), new Date()] },
    { title: 'Last 30 days', range: () => [daysAgo(29), new Date()] },
    { title: 'This month', range: () => { const now = new Date(); return [new Date(now.getFullYear(), now.getMonth(), 1), now]; } },
    { title: 'Last month', range: () => { const now = new Date(); return [new Date(now.getFullYear(), now.getMonth() - 1, 1), new Date(now.getFullYear(), now.getMonth(), 0)]; } },
];

function apply([start, end]) {
    from.value = iso(start);
    to.value = iso(end);
    open.value = false;
}

function clear() {
    from.value = '';
    to.value = '';
    picked.value = [];
}

// Show the current range when the calendar opens.
watch(open, (isOpen) => {
    if (isOpen) {
        picked.value = from.value && to.value ? [parse(from.value), parse(to.value)] : [];
    }
});

// The calendar reports every day of the range; its first and last are the limits.
function onPick(dates) {
    picked.value = dates;
    if (dates.length > 1) {
        const sorted = [...dates].sort((a, b) => a - b);
        apply([sorted[0], sorted[sorted.length - 1]]);
    }
}
</script>

<template>
    <v-menu v-model="open" :close-on-content-click="false" location="bottom start" offset="4">
        <template #activator="{ props: activator }">
            <v-text-field
                v-bind="activator"
                :model-value="text"
                :label="label"
                placeholder="Any date"
                persistent-placeholder
                :prepend-inner-icon="mdiCalendarRange"
                readonly
                clearable
                density="compact"
                hide-details
                @click:clear.stop="clear"
            />
        </template>

        <v-card class="d-flex flex-wrap" rounded="lg">
            <v-list density="compact" nav class="py-2" style="min-width: 150px">
                <v-list-item v-for="preset in presets" :key="preset.title" :title="preset.title" @click="apply(preset.range())" />
                <v-divider class="my-1" />
                <v-list-item title="Any date" @click="clear(); open = false" />
            </v-list>
            <v-divider vertical />
            <v-date-picker :model-value="picked" multiple="range" hide-header show-adjacent-months color="primary" @update:model-value="onPick" />
        </v-card>
    </v-menu>
</template>
