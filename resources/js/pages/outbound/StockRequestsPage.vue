<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import RowOpen from '../../components/RowOpen.vue';
import FormDialog from '../../components/FormDialog.vue';
import SkuPicker from '../../components/SkuPicker.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { useForm } from '../../composables/useForm';
import { errorMessage } from '../../lib/errors';
import { formatDate, timeAgo } from '../../lib/format';
import { stockRequestStatusColor } from '../../lib/statuses';

const auth = useAuthStore();
const notify = useNotifyStore();
const router = useRouter();
const route = useRoute();
const { warehouses, warehouseId } = useWarehouses();

const requests = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);
// A dashboard link can open the list already filtered (?status=allocated,picking).
const status = ref(route.query.status ?? null);
const stores = ref([]);

const headers = [
    { title: 'Request', key: 'request_no', sortable: false },
    { title: 'Store', key: 'store', sortable: false },
    { title: 'Lines', key: 'lines_count', sortable: false, width: 80 },
    { title: 'Needed by', key: 'needed_by', sortable: false, width: 130 },
    { title: 'Status', key: 'status', sortable: false, width: 170 },
    { title: 'Raised', key: 'created_at', sortable: false, width: 170 },
    { title: '', key: 'open', sortable: false, align: 'end', width: 48 },
];

const filters = [
    { value: null, title: 'All' },
    { value: 'pending_approval', title: 'Waiting for approval' },
    { value: 'backordered', title: 'Waiting for stock' },
    { value: 'allocated,picking', title: 'To pick' },
    { value: 'picked', title: 'To pack' },
    { value: 'packed', title: 'Ready to dispatch' },
    { value: 'dispatched', title: 'On the way' },
    { value: 'delivered', title: 'Delivered' },
];

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/stock-requests', { params: { page: page.value, per_page: itemsPerPage.value, status: status.value ?? undefined } });
        requests.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}
watch(status, () => (page.value === 1 ? load() : (page.value = 1)));

const { form, errors, open, saving, edit, submit } = useForm({ warehouse_id: null, store_id: null, needed_by: '', notes: '', lines: [] });

function openNew() {
    edit();
    form.warehouse_id = warehouseId.value;
    form.lines = [{ sku_id: null, quantity: '' }];
}

async function save() {
    const saved = await submit({
        create: '/api/stock-requests',
        payload: () => ({ ...form, needed_by: form.needed_by || null }),
        success: (request) => (request.status === 'allocated' ? `${request.request_no} is approved and ready to pick.` : `${request.request_no} was sent for approval.`),
    });
    if (saved) {
        router.push({ name: 'stock-request', params: { id: saved.id } });
    }
}

onMounted(async () => {
    stores.value = (await http.get('/api/stores')).data.data.filter((store) => store.is_active);
});
</script>

<template>
    <div>
        <PageHeader title="Stock requests" subtitle="Requests from stores: approved, picked, packed, dispatched and confirmed on delivery.">
            <template #actions>
                <v-btn v-if="auth.can('stock_requests.create')" color="primary" :prepend-icon="mdiPlus" @click="openNew">New request</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="pa-4">
                <v-chip-group v-model="status" selected-class="bg-primary text-white" mandatory column>
                    <v-chip v-for="item in filters" :key="item.title" :value="item.value" variant="outlined">{{ item.title }}</v-chip>
                </v-chip-group>
            </div>
            <v-divider />
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="requests"
                :items-length="total"
                :loading="loading"
                mobile-breakpoint="sm"
                @update:options="load"
                @click:row="(_, { item }) => router.push({ name: 'stock-request', params: { id: item.id } })"
            >
                <template #[`item.request_no`]="{ item }"><span class="text-mono font-weight-medium doc-link">{{ item.request_no }}</span></template>
                <template #[`item.open`]><RowOpen /></template>
                <template #[`item.store`]="{ item }">{{ item.store?.name }}</template>
                <template #[`item.needed_by`]="{ item }">{{ item.needed_by ? formatDate(item.needed_by) : '—' }}</template>
                <template #[`item.status`]="{ item }"><v-chip :color="stockRequestStatusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip></template>
                <template #[`item.created_at`]="{ item }">{{ timeAgo(item.created_at) }}<div class="text-body-small text-medium-emphasis">{{ item.requested_by?.name }}</div></template>
                <template #no-data><v-empty-state title="No stock requests" class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" title="New stock request" :saving="saving" submit-text="Send request" width="760" @submit="save">
            <v-row dense>
                <v-col cols="12" sm="6"><v-select v-model="form.store_id" :items="stores" item-value="id" :item-title="(s) => `${s.code} · ${s.name}`" label="Deliver to store" :error-messages="errors.store_id" /></v-col>
                <v-col cols="12" sm="6"><v-select v-model="form.warehouse_id" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="From warehouse" :error-messages="errors.warehouse_id" /></v-col>
                <v-col cols="12" sm="6"><v-text-field v-model="form.needed_by" type="date" label="Needed by (optional)" :error-messages="errors.needed_by" /></v-col>
            </v-row>
            <div class="d-flex align-center mb-2">
                <span class="text-title-small font-weight-bold text-primary">Items</span>
                <v-spacer />
                <v-btn size="small" variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="form.lines.push({ sku_id: null, quantity: '' })">Add item</v-btn>
            </div>
            <v-alert v-if="errors.lines" type="error" variant="tonal" density="compact" class="mb-2">{{ errors.lines[0] }}</v-alert>
            <v-row v-for="(line, index) in form.lines" :key="index" dense align="center">
                <v-col cols="12" sm="8"><SkuPicker v-model="line.sku_id" :error-messages="errors[`lines.${index}.sku_id`]" /></v-col>
                <v-col cols="9" sm="3"><v-text-field v-model="line.quantity" label="Quantity (base unit)" type="number" min="0" :error-messages="errors[`lines.${index}.quantity`]" /></v-col>
                <v-col cols="3" sm="1"><v-btn :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="form.lines.length === 1" @click="form.lines.splice(index, 1)" /></v-col>
            </v-row>
            <v-textarea v-model="form.notes" label="Notes (optional)" class="mt-2" />
        </FormDialog>
    </div>
</template>
