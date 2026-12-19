<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import RowOpen from '../../components/RowOpen.vue';
import FormDialog from '../../components/FormDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { errorMessage, validationErrors } from '../../lib/errors';
import { timeAgo } from '../../lib/format';
import { countStatusColor } from '../../lib/statuses';

const auth = useAuthStore();
const notify = useNotifyStore();
const router = useRouter();
const route = useRoute();

// A dashboard link can open the list already filtered (?status=open,recount).
const status = ref(route.query.status ?? null);
const statuses = [
    { value: null, title: 'All' },
    { value: 'open,recount', title: 'To count' },
    { value: 'pending_approval', title: 'Waiting for approval' },
    { value: 'posted', title: 'Posted' },
];
const { warehouses, warehouseId } = useWarehouses();

const counts = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);

const headers = [
    { title: 'Count', key: 'count_no', sortable: false },
    { title: 'Warehouse', key: 'warehouse', sortable: false },
    { title: 'Lines', key: 'lines_count', sortable: false, width: 80 },
    { title: 'Status', key: 'status', sortable: false, width: 180 },
    { title: 'Planned', key: 'created_at', sortable: false, width: 150 },
    { title: '', key: 'open', sortable: false, align: 'end', width: 48 },
];

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/cycle-counts', { params: { page: page.value, per_page: itemsPerPage.value, status: status.value ?? undefined } });
        counts.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

watch(status, () => (page.value === 1 ? load() : (page.value = 1)));

// Plan a count
const open = ref(false);
const mode = ref('zone');
const zone = ref(null);
const binIds = ref([]);
const bins = ref([]);
const note = ref('');
const errors = ref({});
const saving = ref(false);
const zones = computed(() => [...new Set(bins.value.map((bin) => bin.zone).filter(Boolean))].sort());

watch([open, warehouseId], async () => {
    if (open.value && warehouseId.value) {
        bins.value = (await http.get(`/api/warehouses/${warehouseId.value}/locations`, { params: { kind: 'bin', per_page: 500 } })).data.data;
    }
});

async function plan() {
    saving.value = true;
    try {
        const { data } = await http.post('/api/cycle-counts', {
            warehouse_id: warehouseId.value,
            zone: mode.value === 'zone' ? zone.value : undefined,
            location_ids: mode.value === 'bins' ? binIds.value : undefined,
            note: note.value || undefined,
        });
        open.value = false;
        router.push({ name: 'cycle-count', params: { id: data.data.id } });
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div>
        <PageHeader title="Cycle counts" subtitle="Blind counts of bins. Differences are recounted by someone else, then approved before stock is corrected.">
            <template #actions>
                <v-btn v-if="auth.can('counts.manage')" color="primary" :prepend-icon="mdiPlus" @click="open = true">Plan a count</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="pa-4">
                <v-chip-group v-model="status" selected-class="bg-primary text-white" mandatory column>
                    <v-chip v-for="item in statuses" :key="item.title" :value="item.value" variant="outlined">{{ item.title }}</v-chip>
                </v-chip-group>
            </div>
            <v-divider />
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="counts"
                :items-length="total"
                :loading="loading"
                mobile-breakpoint="sm"
                @update:options="load"
                @click:row="(_, { item }) => router.push({ name: 'cycle-count', params: { id: item.id } })"
            >
                <template #[`item.count_no`]="{ item }"><span class="text-mono font-weight-medium doc-link">{{ item.count_no }}</span></template>
                <template #[`item.open`]><RowOpen /></template>
                <template #[`item.warehouse`]="{ item }">{{ item.warehouse?.name }}</template>
                <template #[`item.status`]="{ item }"><v-chip :color="countStatusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip></template>
                <template #[`item.created_at`]="{ item }">{{ timeAgo(item.created_at) }}</template>
                <template #no-data><v-empty-state title="No counts yet" text="Plan a count of a zone or of chosen bins." class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" title="Plan a cycle count" subtitle="Counters will see the bins and SKUs to count, but not the quantities the system holds." :saving="saving" submit-text="Plan count" @submit="plan">
            <v-select v-model="warehouseId" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Warehouse" />
            <v-btn-toggle v-model="mode" mandatory color="primary" variant="outlined" divided rounded="lg" class="mb-4">
                <v-btn value="zone">A whole zone</v-btn>
                <v-btn value="bins">Chosen bins</v-btn>
            </v-btn-toggle>
            <v-select v-if="mode === 'zone'" v-model="zone" :items="zones" label="Zone" :error-messages="errors.zone" />
            <v-autocomplete v-else v-model="binIds" :items="bins" item-title="code" item-value="id" label="Bins" multiple chips closable-chips clear-on-select :error-messages="errors.location_ids" />
            <v-text-field v-model="note" label="Note (optional)" />
        </FormDialog>
    </div>
</template>
