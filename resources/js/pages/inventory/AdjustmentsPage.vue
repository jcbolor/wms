<script setup>
import { onMounted, ref, watch } from 'vue';
import { mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import SkuPicker from '../../components/SkuPicker.vue';
import BinPicker from '../../components/inventory/BinPicker.vue';
import BinStockPicker from '../../components/inventory/BinStockPicker.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDecimal, timeAgo } from '../../lib/format';
import { requestStatusColor } from '../../lib/statuses';

const auth = useAuthStore();
const notify = useNotifyStore();
const { warehouses, warehouseId } = useWarehouses();

const adjustments = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);
const reasons = ref([]);

const statuses = [
    { value: 'available', title: 'Available' },
    { value: 'quarantine', title: 'Quarantine' },
    { value: 'damaged', title: 'Damaged' },
    { value: 'hold', title: 'On hold' },
];

const headers = [
    { title: 'Adjustment', key: 'adjustment_no', sortable: false },
    { title: 'What', key: 'what', sortable: false },
    { title: 'Location', key: 'location', sortable: false },
    { title: 'Reason', key: 'reason', sortable: false },
    { title: 'Status', key: 'status', sortable: false, width: 180 },
    { title: 'Requested', key: 'created_at', sortable: false, width: 170 },
];

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/adjustments', { params: { page: page.value, per_page: itemsPerPage.value } });
        adjustments.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

// New adjustment
const open = ref(false);
const kind = ref('quantity');
const direction = ref('remove');
const stock = ref(null);
const bin = ref(null);
const skuId = ref(null);
const quantity = ref('');
const toStatus = ref('available');
const reasonId = ref(null);
const note = ref('');
const errors = ref({});
const saving = ref(false);

watch(kind, () => (stock.value = null));

function openNew() {
    kind.value = 'quantity';
    direction.value = 'remove';
    stock.value = null;
    bin.value = null;
    skuId.value = null;
    quantity.value = '';
    toStatus.value = 'available';
    reasonId.value = null;
    note.value = '';
    errors.value = {};
    open.value = true;
}

async function submit() {
    const adding = kind.value === 'quantity' && direction.value === 'add';
    const location = adding ? bin.value : stock.value?.location;
    if (!location) {
        errors.value = { location_id: [adding ? 'Choose the bin.' : 'Choose the stock to adjust.'] };
        return;
    }

    saving.value = true;
    try {
        const { data } = await http.post('/api/adjustments', {
            kind: kind.value,
            location_id: location.id,
            sku_id: adding ? skuId.value : stock.value.sku.id,
            lot_id: adding ? null : stock.value.lot_id,
            quantity: kind.value === 'quantity' && direction.value === 'remove' ? `-${quantity.value}` : quantity.value,
            from_status: kind.value === 'status' ? stock.value.status : undefined,
            to_status: kind.value === 'status' ? toStatus.value : undefined,
            reason_id: reasonId.value,
            note: note.value || undefined,
        });
        notify.success(data.data.status === 'completed' ? `${data.data.adjustment_no} was posted.` : `${data.data.adjustment_no} was sent for approval.`);
        open.value = false;
        await load();
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

onMounted(async () => {
    reasons.value = (await http.get('/api/adjustment-reasons')).data.data.filter((reason) => reason.is_active);
});
</script>

<template>
    <div>
        <PageHeader title="Adjustments" subtitle="Corrections to stock and status changes (such as releasing stock from quarantine) post once approved.">
            <template #actions>
                <v-btn v-if="auth.can('adjustments.request')" color="primary" :prepend-icon="mdiPlus" @click="openNew">New adjustment</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <v-data-table-server v-model:page="page" v-model:items-per-page="itemsPerPage" :headers="headers" :items="adjustments" :items-length="total" :loading="loading" mobile-breakpoint="sm" @update:options="load">
                <template #[`item.adjustment_no`]="{ item }"><span class="text-mono font-weight-medium">{{ item.adjustment_no }}</span></template>
                <template #[`item.what`]="{ item }">
                    <div>
                        <span v-if="item.kind === 'status'">{{ formatDecimal(item.quantity) }} × <span class="text-mono">{{ item.sku.code }}</span>: {{ item.from_status_label }} → {{ item.to_status_label }}</span>
                        <span v-else :class="Number(item.quantity) < 0 ? 'text-error' : 'text-success'">{{ Number(item.quantity) > 0 ? '+' : '' }}{{ formatDecimal(item.quantity) }}</span>
                        <span v-if="item.kind !== 'status'"> × <span class="text-mono">{{ item.sku.code }}</span></span>
                    </div>
                    <div class="text-body-small text-medium-emphasis">{{ item.sku.description }}</div>
                </template>
                <template #[`item.location`]="{ item }"><span class="text-mono">{{ item.location.code }}</span></template>
                <template #[`item.status`]="{ item }"><v-chip :color="requestStatusColor[item.status]" size="small" variant="tonal">{{ item.status === 'completed' ? 'Posted' : item.status_label }}</v-chip></template>
                <template #[`item.created_at`]="{ item }">{{ timeAgo(item.created_at) }}<div class="text-body-small text-medium-emphasis">{{ item.requested_by?.name }}</div></template>
                <template #no-data><v-empty-state title="No adjustments" class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" title="New adjustment" :saving="saving" submit-text="Submit" width="640" @submit="submit">
            <v-btn-toggle v-model="kind" mandatory color="primary" variant="outlined" divided rounded="lg" class="mb-4">
                <v-btn value="quantity">Correct quantity</v-btn>
                <v-btn value="status">Change status</v-btn>
            </v-btn-toggle>
            <v-select v-model="warehouseId" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Warehouse" density="compact" class="mb-2" />

            <template v-if="kind === 'quantity'">
                <v-radio-group v-model="direction" inline hide-details class="mb-2">
                    <v-radio label="Remove stock (lost, damaged beyond use)" value="remove" />
                    <v-radio label="Add found stock" value="add" />
                </v-radio-group>
                <BinStockPicker v-if="direction === 'remove'" v-model="stock" :warehouse-id="warehouseId" kinds="bin,dock,staging" label="Bin" />
                <v-row v-else dense>
                    <v-col cols="12" sm="5"><BinPicker v-model="bin" :warehouse-id="warehouseId" kinds="bin,dock,staging" /></v-col>
                    <v-col cols="12" sm="7"><SkuPicker v-model="skuId" :error-messages="errors.sku_id" /></v-col>
                </v-row>
            </template>
            <template v-else>
                <BinStockPicker v-model="stock" :warehouse-id="warehouseId" :statuses="statuses.map((s) => s.value)" kinds="bin,dock,staging" label="Bin" />
                <v-select v-model="toStatus" :items="statuses.filter((s) => s.value !== stock?.status)" label="Change to" density="compact" :error-messages="errors.to_status" />
            </template>
            <v-alert v-if="errors.location_id" type="error" variant="tonal" density="compact" class="mb-2">{{ errors.location_id[0] }}</v-alert>

            <v-row dense class="mt-1">
                <v-col cols="12" sm="4"><v-text-field v-model="quantity" label="Quantity" type="number" min="0" :error-messages="errors.quantity" /></v-col>
                <v-col cols="12" sm="8"><v-select v-model="reasonId" :items="reasons" item-value="id" item-title="name" label="Reason" :error-messages="errors.reason_id" /></v-col>
            </v-row>
            <v-text-field v-model="note" label="Note (optional)" />
        </FormDialog>
    </div>
</template>
