<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { mdiCalendarOutline, mdiLockOutline } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage } from '../../lib/errors';
import { formatDateTime, timeAgo } from '../../lib/format';

const auth = useAuthStore();
const notify = useNotifyStore();

const headers = [
    { title: 'When', key: 'created_at', sortable: false, width: 190 },
    { title: 'Event', key: 'event', sortable: false },
    { title: 'By', key: 'user', sortable: false },
    { title: 'Record', key: 'record', sortable: false },
    { title: '', key: 'data-table-expand', align: 'end' },
];

const entries = ref([]);
const total = ref(0);
const events = ref([]);
const users = ref([]);
const loading = ref(false);
const expanded = ref([]);
const filters = reactive({ event: null, user_id: null, from: '', to: '' });
const page = ref(1);
const itemsPerPage = ref(50);

const eventColors = { created: 'success', updated: 'info', deleted: 'error', failed: 'warning' };

function eventColor(event) {
    const verb = event.split('.').pop();
    return eventColors[verb] ?? (verb.endsWith('_changed') ? 'info' : 'primary');
}

function eventLabel(event) {
    return event.replace('.', ' · ').replaceAll('_', ' ');
}

function changes(entry) {
    const fields = new Set([...Object.keys(entry.old_values ?? {}), ...Object.keys(entry.new_values ?? {})]);

    return [...fields].map((field) => ({
        field: field.replaceAll('_', ' '),
        before: show(entry.old_values?.[field]),
        after: show(entry.new_values?.[field]),
    }));
}

function show(value) {
    if (value === undefined || value === null || value === '') {
        return '—';
    }
    return Array.isArray(value) || typeof value === 'object' ? JSON.stringify(value) : String(value);
}

const hasFilters = computed(() => filters.event || filters.user_id || filters.from || filters.to);

async function load() {
    loading.value = true;

    try {
        const { data } = await http.get('/api/audit-log', {
            params: {
                page: page.value,
                per_page: itemsPerPage.value,
                event: filters.event ?? undefined,
                user_id: filters.user_id ?? undefined,
                from: filters.from || undefined,
                to: filters.to || undefined,
            },
        });
        entries.value = data.data;
        total.value = data.meta.total;
        events.value = data.meta.events;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

function clearFilters() {
    Object.assign(filters, { event: null, user_id: null, from: '', to: '' });
}

watch(filters, () => {
    if (page.value !== 1) {
        page.value = 1;
    } else {
        load();
    }
});

onMounted(async () => {
    if (auth.can('users.view')) {
        users.value = (await http.get('/api/users', { params: { per_page: 100 } })).data.data;
    }
});
</script>

<template>
    <div>
        <PageHeader title="Audit log" subtitle="Every change and sign-in, newest first.">
            <template #actions>
                <v-chip :prepend-icon="mdiLockOutline" color="primary" variant="tonal">Entries cannot be edited or deleted</v-chip>
            </template>
        </PageHeader>

        <v-card>
            <div class="d-flex flex-wrap align-center ga-3 pa-4">
                <v-select
                    v-model="filters.event"
                    :items="events"
                    :item-title="eventLabel"
                    placeholder="Any event"
                    density="compact"
                    hide-details
                    clearable
                    style="min-width: 220px; max-width: 280px"
                />
                <v-autocomplete
                    v-if="users.length"
                    v-model="filters.user_id"
                    :items="users"
                    item-title="name"
                    item-value="id"
                    placeholder="Anyone"
                    density="compact"
                    hide-details
                    clearable
                    style="min-width: 200px; max-width: 260px"
                />
                <v-text-field v-model="filters.from" type="date" label="From" density="compact" hide-details :prepend-inner-icon="mdiCalendarOutline" style="max-width: 200px" />
                <v-text-field v-model="filters.to" type="date" label="To" density="compact" hide-details :prepend-inner-icon="mdiCalendarOutline" style="max-width: 200px" />
                <v-btn v-if="hasFilters" variant="text" color="primary" @click="clearFilters">Clear filters</v-btn>
            </div>
            <v-divider />

            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                v-model:expanded="expanded"
                :headers="headers"
                :items="entries"
                :items-length="total"
                :loading="loading"
                :items-per-page-options="[25, 50, 100]"
                item-value="id"
                show-expand
                expand-on-click
                mobile-breakpoint="sm"
                @update:options="load"
            >
                <template #[`item.created_at`]="{ item }">
                    <div class="py-2">
                        <div class="font-weight-medium">{{ timeAgo(item.created_at) }}</div>
                        <div class="text-body-small text-medium-emphasis">{{ formatDateTime(item.created_at) }}</div>
                    </div>
                </template>

                <template #[`item.event`]="{ item }">
                    <v-chip :color="eventColor(item.event)" size="small" variant="tonal" class="text-capitalize">{{ eventLabel(item.event) }}</v-chip>
                </template>

                <template #[`item.user`]="{ item }">
                    <span v-if="item.user">{{ item.user.name }}</span>
                    <span v-else class="text-medium-emphasis">System</span>
                </template>

                <template #[`item.record`]="{ item }">
                    <span v-if="item.auditable_type" class="text-mono">{{ item.auditable_type }} #{{ item.auditable_id }}</span>
                </template>

                <template #expanded-row="{ columns, item }">
                    <tr>
                        <td :colspan="columns.length" class="bg-surface-variant pa-4">
                            <v-table v-if="changes(item).length" density="compact" class="bg-transparent mb-3">
                                <thead>
                                    <tr>
                                        <th>Field</th>
                                        <th>Before</th>
                                        <th>After</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="change in changes(item)" :key="change.field">
                                        <td class="text-capitalize font-weight-medium">{{ change.field }}</td>
                                        <td class="text-mono text-medium-emphasis">{{ change.before }}</td>
                                        <td class="text-mono">{{ change.after }}</td>
                                    </tr>
                                </tbody>
                            </v-table>
                            <div class="text-body-small text-medium-emphasis">
                                From {{ item.ip_address || 'unknown address' }}<template v-if="item.user_agent"> · {{ item.user_agent }}</template>
                            </div>
                        </td>
                    </tr>
                </template>

                <template #no-data>
                    <v-empty-state title="No entries match" text="Try a wider date range or clear the filters." class="py-10" />
                </template>
            </v-data-table-server>
        </v-card>
    </div>
</template>
