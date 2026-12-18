<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { mdiCalendarBlankOutline, mdiCalendarCheckOutline } from '@mdi/js';
import http from '../../plugins/http';
import { stockRequestStatusColor } from '../../lib/statuses';

/**
 * Open stock requests by the date the store needs them, over the next two weeks.
 */
const router = useRouter();
const items = ref([]);
const loading = ref(false);

async function load(open) {
    if (!open) {
        return;
    }
    loading.value = true;
    try {
        items.value = (await http.get('/api/calendar')).data.data;
    } finally {
        loading.value = false;
    }
}

function dayKey(date) {
    return new Date(`${date}T00:00:00`).toDateString();
}

const groups = computed(() => {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const tomorrow = new Date(today);
    tomorrow.setDate(today.getDate() + 1);
    const weekday = new Intl.DateTimeFormat(undefined, { weekday: 'long', day: 'numeric', month: 'short' });

    const byLabel = new Map();
    for (const item of items.value) {
        const label = item.overdue ? 'Overdue'
            : dayKey(item.needed_by) === today.toDateString() ? 'Today'
                : dayKey(item.needed_by) === tomorrow.toDateString() ? 'Tomorrow'
                    : weekday.format(new Date(`${item.needed_by}T00:00:00`));
        byLabel.set(label, [...(byLabel.get(label) ?? []), item]);
    }
    return [...byLabel].map(([label, list]) => ({ label, items: list }));
});
</script>

<template>
    <v-menu location="bottom end" offset="8" @update:model-value="load">
        <template #activator="{ props }">
            <v-btn v-bind="props" icon variant="text" rounded="circle" class="topbar-icon" aria-label="Due dates">
                <v-icon :icon="mdiCalendarBlankOutline" />
            </v-btn>
        </template>

        <v-card rounded="xl" width="400">
            <v-card-item>
                <v-card-title class="text-title-medium font-weight-bold">Due dates</v-card-title>
                <v-card-subtitle>Open requests by the date stores need them</v-card-subtitle>
            </v-card-item>
            <v-divider />
            <v-progress-linear v-if="loading" indeterminate color="highlight" />
            <div v-if="!loading && !items.length" class="d-flex align-center ga-3 pa-5">
                <v-icon :icon="mdiCalendarCheckOutline" color="success" />
                <span class="text-body-medium">Nothing due in the next two weeks.</span>
            </div>
            <div v-else style="max-height: 420px; overflow-y: auto">
                <template v-for="group in groups" :key="group.label">
                    <div class="px-5 pt-3 pb-1 text-label-small text-uppercase" :class="group.label === 'Overdue' ? 'text-error' : 'text-medium-emphasis'">{{ group.label }}</div>
                    <v-list density="compact" class="py-0">
                        <v-list-item v-for="item in group.items" :key="item.id" class="mx-2" rounded="lg" @click="router.push({ name: 'stock-request', params: { id: item.id } })">
                            <v-list-item-title class="text-mono">{{ item.request_no }}</v-list-item-title>
                            <v-list-item-subtitle>{{ item.store }}</v-list-item-subtitle>
                            <template #append><v-chip :color="stockRequestStatusColor[item.status]" size="x-small" variant="tonal">{{ item.status_label }}</v-chip></template>
                        </v-list-item>
                    </v-list>
                </template>
            </div>
        </v-card>
    </v-menu>
</template>
