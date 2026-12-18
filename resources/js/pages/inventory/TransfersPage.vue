<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { mdiCheckCircleOutline, mdiPlus, mdiSwapHorizontal } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import ScanField from '../../components/ScanField.vue';
import BinPicker from '../../components/inventory/BinPicker.vue';
import BinStockPicker from '../../components/inventory/BinStockPicker.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { confirm } from '../../composables/useConfirm';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDecimal, newKey, timeAgo } from '../../lib/format';
import { requestStatusColor } from '../../lib/statuses';

const auth = useAuthStore();
const notify = useNotifyStore();
const { warehouses, warehouseId } = useWarehouses();

const transfers = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);
// A dashboard link can open the list already filtered (?status=approved).
const status = ref(useRoute().query.status ?? null);

const headers = [
    { title: 'Transfer', key: 'transfer_no', sortable: false },
    { title: 'SKU', key: 'sku', sortable: false },
    { title: 'Move', key: 'move', sortable: false },
    { title: 'Qty', key: 'quantity', sortable: false, align: 'end', width: 80 },
    { title: 'Status', key: 'status', sortable: false, width: 180 },
    { title: 'Requested', key: 'created_at', sortable: false, width: 170 },
    { title: '', key: 'actions', sortable: false, align: 'end', width: 150 },
];

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/transfers', { params: { page: page.value, per_page: itemsPerPage.value, status: status.value ?? undefined } });
        transfers.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}
watch(status, () => (page.value === 1 ? load() : (page.value = 1)));

// New request
const requestOpen = ref(false);
const source = ref(null);
const destination = ref(null);
const quantity = ref('');
const note = ref('');
const errors = ref({});
const saving = ref(false);

function openRequest() {
    source.value = null;
    destination.value = null;
    quantity.value = '';
    note.value = '';
    errors.value = {};
    requestOpen.value = true;
}

async function submitRequest() {
    if (!source.value) {
        errors.value = { from_location_id: ['Choose the stock to move.'] };
        return;
    }
    saving.value = true;
    try {
        const { data } = await http.post('/api/transfers', {
            from_location_id: source.value.location.id,
            to_location_id: destination.value?.id,
            sku_id: source.value.sku.id,
            lot_id: source.value.lot_id,
            quantity: quantity.value,
            note: note.value || undefined,
        });
        notify.success(data.data.status === 'approved' ? `${data.data.transfer_no} is approved: carry it out when ready.` : `${data.data.transfer_no} was sent for approval.`);
        requestOpen.value = false;
        await load();
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

// Carry out
const performOpen = ref(false);
const performing = ref(null);
const scannedFrom = ref(null);
const scannedTo = ref(null);
let performKey = newKey();

function openPerform(transfer) {
    performing.value = transfer;
    scannedFrom.value = null;
    scannedTo.value = null;
    performKey = newKey();
    performOpen.value = true;
}

const scansMatch = computed(() => scannedFrom.value?.id === performing.value?.from.id && scannedTo.value?.id === performing.value?.to.id);

async function submitPerform() {
    saving.value = true;
    try {
        await http.post(`/api/transfers/${performing.value.id}/perform`, {
            scanned_from_location_id: scannedFrom.value?.id,
            scanned_to_location_id: scannedTo.value?.id,
            idempotency_key: performKey,
        });
        notify.success(`${performing.value.transfer_no} done.`);
        performOpen.value = false;
        await load();
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

async function cancel(transfer) {
    if (await confirm({ title: `Cancel ${transfer.transfer_no}?`, text: 'The stock stays where it is.', confirmText: 'Cancel transfer', color: 'error' })) {
        try {
            await http.post(`/api/transfers/${transfer.id}/cancel`);
            await load();
        } catch (error) {
            notify.error(errorMessage(error));
        }
    }
}
</script>

<template>
    <div>
        <PageHeader title="Bin transfers" subtitle="Moves between bins are approved first, then carried out by scanning both bins.">
            <template #actions>
                <v-btn v-if="auth.can('transfers.request')" color="primary" :prepend-icon="mdiPlus" @click="openRequest">Request transfer</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="pa-4">
                <v-chip-group v-model="status" selected-class="bg-primary text-white" mandatory>
                    <v-chip :value="null" variant="outlined" size="small">All</v-chip>
                    <v-chip value="pending_approval" variant="outlined" size="small">Waiting for approval</v-chip>
                    <v-chip value="approved" variant="outlined" size="small">To do</v-chip>
                    <v-chip value="completed" variant="outlined" size="small">Done</v-chip>
                </v-chip-group>
            </div>
            <v-divider />
            <v-data-table-server v-model:page="page" v-model:items-per-page="itemsPerPage" :headers="headers" :items="transfers" :items-length="total" :loading="loading" mobile-breakpoint="sm" @update:options="load">
                <template #[`item.transfer_no`]="{ item }"><span class="text-mono font-weight-medium">{{ item.transfer_no }}</span></template>
                <template #[`item.sku`]="{ item }">
                    <div class="text-mono">{{ item.sku.code }}</div>
                    <div class="text-body-small text-medium-emphasis">{{ item.sku.description }}<template v-if="item.lot_no"> · lot {{ item.lot_no }}</template></div>
                </template>
                <template #[`item.move`]="{ item }"><span class="text-no-wrap"><span class="text-mono">{{ item.from.code }}</span> → <span class="text-mono">{{ item.to.code }}</span></span></template>
                <template #[`item.quantity`]="{ item }">{{ formatDecimal(item.quantity) }}</template>
                <template #[`item.status`]="{ item }"><v-chip :color="requestStatusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip></template>
                <template #[`item.created_at`]="{ item }">{{ timeAgo(item.created_at) }}<div class="text-body-small text-medium-emphasis">{{ item.requested_by?.name }}</div></template>
                <template #[`item.actions`]="{ item }">
                    <v-btn v-if="item.status === 'approved' && auth.can('transfers.perform')" size="small" color="primary" :prepend-icon="mdiSwapHorizontal" @click="openPerform(item)">Carry out</v-btn>
                    <v-btn v-if="['pending_approval', 'approved'].includes(item.status) && auth.can('transfers.request')" size="small" variant="text" color="error" @click="cancel(item)">Cancel</v-btn>
                </template>
                <template #no-data><v-empty-state title="No transfers" text="Request a transfer to move stock between bins." class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="requestOpen" title="Request a bin transfer" :saving="saving" submit-text="Send request" width="640" @submit="submitRequest">
            <v-select v-model="warehouseId" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Warehouse" density="compact" class="mb-2" />
            <div class="text-title-small font-weight-bold text-primary mb-2">What to move</div>
            <BinStockPicker v-model="source" :warehouse-id="warehouseId" />
            <v-alert v-if="errors.from_location_id" type="error" variant="tonal" density="compact" class="mb-2">{{ errors.from_location_id[0] }}</v-alert>
            <v-row dense class="mt-2">
                <v-col cols="12" sm="5">
                    <v-text-field v-model="quantity" label="Quantity" type="number" min="0" :hint="source ? `Up to ${formatDecimal(source.movable)}` : ''" persistent-hint :error-messages="errors.quantity" />
                </v-col>
                <v-col cols="12" sm="7"><BinPicker v-model="destination" :warehouse-id="warehouseId" label="To bin" :error-messages="errors.to_location_id" /></v-col>
            </v-row>
            <v-text-field v-model="note" label="Note (optional)" />
        </FormDialog>

        <FormDialog v-model="performOpen" :title="`Carry out ${performing?.transfer_no ?? ''}`" :subtitle="performing ? `${formatDecimal(performing.quantity)} × ${performing.sku.code}: ${performing.from.code} → ${performing.to.code}` : ''" :saving="saving" submit-text="Confirm move" @submit="submitPerform">
            <ScanField :warehouse-id="performing?.warehouse_id" expect="location" label="1. Scan the bin you take it from" autofocus @scanned="(r) => (scannedFrom = r.location)" />
            <v-alert v-if="scannedFrom" :type="scannedFrom.id === performing.from.id ? 'success' : 'error'" variant="tonal" density="compact" class="mb-3">
                {{ scannedFrom.id === performing.from.id ? `Taking from ${scannedFrom.code}` : `${scannedFrom.code} is the wrong bin: take it from ${performing.from.code}` }}
            </v-alert>
            <ScanField :warehouse-id="performing?.warehouse_id" expect="location" label="2. Scan the bin you put it in" @scanned="(r) => (scannedTo = r.location)" />
            <v-alert v-if="scannedTo" :type="scannedTo.id === performing.to.id ? 'success' : 'error'" variant="tonal" density="compact">
                {{ scannedTo.id === performing.to.id ? `Putting into ${scannedTo.code}` : `${scannedTo.code} is the wrong bin: put it in ${performing.to.code}` }}
            </v-alert>
            <v-alert v-if="scansMatch" type="success" variant="flat" density="compact" class="mt-3" :icon="mdiCheckCircleOutline">Both bins confirmed.</v-alert>
        </FormDialog>
    </div>
</template>
