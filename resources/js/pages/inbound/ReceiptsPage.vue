<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiMagnify, mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import RowOpen from '../../components/RowOpen.vue';
import ReceiptDialog from '../../components/inbound/ReceiptDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { errorMessage } from '../../lib/errors';
import { formatDateTime, timeAgo } from '../../lib/format';
import { receiptStatusColor } from '../../lib/statuses';

const auth = useAuthStore();
const notify = useNotifyStore();
const router = useRouter();
const route = useRoute();
const { warehouses, warehouseId } = useWarehouses();

const receipts = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);
const search = ref('');
// A dashboard link can open the list already filtered (?status=counted).
const status = ref(route.query.status ?? null);
const dialog = ref(false);

const statuses = [
    { value: null, title: 'All' },
    { value: 'draft', title: 'To count' },
    { value: 'counted', title: 'To check' },
    { value: 'discrepancy', title: 'Discrepancy' },
    { value: 'completed', title: 'Completed' },
];

const headers = [
    { title: 'Receipt', key: 'receipt_no', sortable: false },
    { title: 'Reference', key: 'reference', sortable: false },
    { title: 'Supplier', key: 'supplier_name', sortable: false },
    { title: 'Lines', key: 'lines_count', sortable: false, width: 80 },
    { title: 'Status', key: 'status', sortable: false, width: 140 },
    { title: 'Created', key: 'created_at', sortable: false, width: 150 },
    { title: '', key: 'open', sortable: false, align: 'end', width: 48 },
];

const canReceive = computed(() => auth.can('receiving.perform'));

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/receipts', { params: { page: page.value, per_page: itemsPerPage.value, search: search.value || undefined, status: status.value ?? undefined } });
        receipts.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

let timer;
watch([search, status], () => {
    clearTimeout(timer);
    timer = setTimeout(() => (page.value === 1 ? load() : (page.value = 1)), 250);
});
</script>

<template>
    <div>
        <PageHeader title="Receiving" subtitle="Deliveries are counted, independently checked, then posted to the receiving dock.">
            <template #actions>
                <v-btn v-if="canReceive" color="primary" :prepend-icon="mdiPlus" @click="dialog = true">New receipt</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="d-flex flex-wrap align-center ga-3 pa-4">
                <v-text-field v-model="search" :prepend-inner-icon="mdiMagnify" placeholder="Receipt, reference or supplier" density="compact" hide-details clearable style="min-width: 240px; max-width: 340px" />
                <v-chip-group v-model="status" selected-class="bg-primary text-white" mandatory column>
                    <v-chip v-for="item in statuses" :key="item.title" :value="item.value" variant="outlined">{{ item.title }}</v-chip>
                </v-chip-group>
            </div>
            <v-divider />
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="receipts"
                :items-length="total"
                :loading="loading"
                mobile-breakpoint="sm"
                @update:options="load"
                @click:row="(_, { item }) => router.push({ name: 'receipt', params: { id: item.id } })"
            >
                <template #[`item.receipt_no`]="{ item }"><span class="text-mono font-weight-medium doc-link">{{ item.receipt_no }}</span></template>
                <template #[`item.open`]><RowOpen /></template>
                <template #[`item.reference`]="{ item }">{{ item.reference || '—' }}</template>
                <template #[`item.supplier_name`]="{ item }">{{ item.supplier_name || '—' }}</template>
                <template #[`item.status`]="{ item }">
                    <v-chip :color="receiptStatusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip>
                </template>
                <template #[`item.created_at`]="{ item }"><span :title="formatDateTime(item.created_at)">{{ timeAgo(item.created_at) }}</span></template>
                <template #no-data><v-empty-state title="No receipts" text="Create a receipt when a delivery arrives." class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <ReceiptDialog v-model="dialog" :warehouses="warehouses" :warehouse-id="warehouseId" @saved="(receipt) => router.push({ name: 'receipt', params: { id: receipt.id } })" />
    </div>
</template>
