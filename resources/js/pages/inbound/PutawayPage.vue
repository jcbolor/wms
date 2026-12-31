<script setup>
import { ref, watch } from 'vue';
import { mdiMapMarkerOutline, mdiTrayArrowDown } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import ScanField from '../../components/ScanField.vue';
import http from '../../plugins/http';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDecimal, newKey, timeAgo } from '../../lib/format';

const notify = useNotifyStore();
const { warehouses, warehouseId } = useWarehouses();

const items = ref([]);
const loading = ref(false);
const open = ref(false);
const saving = ref(false);
const selected = ref(null);
const quantity = ref('');
const bin = ref(null);
const errors = ref({});
let key = newKey();

async function load() {
    if (!warehouseId.value) {
        return;
    }
    loading.value = true;
    try {
        items.value = (await http.get('/api/putaway', { params: { warehouse_id: warehouseId.value } })).data.data;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}
watch(warehouseId, load, { immediate: true });

function start(item) {
    selected.value = item;
    quantity.value = formatDecimal(item.quantity);
    bin.value = null;
    errors.value = {};
    key = newKey();
    open.value = true;
}

async function confirm() {
    if (!bin.value) {
        errors.value = { to_location_id: ['Scan the destination bin first.'] };
        return;
    }
    saving.value = true;
    try {
        await http.post('/api/putaway', {
            from_location_id: selected.value.location_id,
            to_location_id: bin.value.id,
            sku_id: selected.value.sku_id,
            lot_id: selected.value.lot_id,
            quantity: quantity.value,
            idempotency_key: key,
        });
        notify.success(`${formatDecimal(quantity.value)} × ${selected.value.sku_code} put away in ${bin.value.code}.`);
        open.value = false;
        await load();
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
        <PageHeader title="Put-away" subtitle="Move received stock from the dock into bins. Scan the bin label to confirm where it went.">
            <template #actions>
                <v-select v-model="warehouseId" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" density="compact" hide-details style="min-width: 240px" />
            </template>
        </PageHeader>

        <v-row v-if="loading">
            <v-col v-for="n in 3" :key="n" cols="12" md="6" xl="4"><v-card><v-skeleton-loader type="list-item-three-line" /></v-card></v-col>
        </v-row>

        <v-card v-else-if="!items.length" class="pa-8">
            <v-empty-state :icon="mdiTrayArrowDown" title="The dock is clear" text="Completed receipts put their stock here, ready to put away." />
        </v-card>

        <v-row v-else>
            <v-col v-for="item in items" :key="`${item.location_id}-${item.sku_id}-${item.lot_id}-${item.status}`" cols="12" md="6" xl="4">
                <v-card class="h-100">
                    <v-card-item>
                        <v-card-title class="text-mono text-title-medium font-weight-bold">{{ item.sku_code }}</v-card-title>
                        <v-card-subtitle>{{ item.sku_description }}<template v-if="item.lot_no"> · lot {{ item.lot_no }}</template></v-card-subtitle>
                        <template #append>
                            <v-chip :color="item.status === 'available' ? 'success' : 'warning'" size="small" variant="tonal">{{ item.status_label }}</v-chip>
                        </template>
                    </v-card-item>
                    <v-card-text class="d-flex align-end justify-space-between">
                        <div>
                            <div class="text-headline-small font-weight-bold text-primary">{{ formatDecimal(item.quantity) }} <span class="text-body-medium">{{ item.unit }}</span></div>
                            <div class="text-body-small text-medium-emphasis">On {{ item.location_code }} {{ timeAgo(item.waiting_since) }}</div>
                        </div>
                        <v-btn v-if="item.status === 'available'" color="primary" :prepend-icon="mdiTrayArrowDown" @click="start(item)">Put away</v-btn>
                        <span v-else class="text-body-small text-medium-emphasis" style="max-width: 180px">{{ item.status_label }} stock stays here until an adjustment changes its status.</span>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <FormDialog v-model="open" :title="`Put away ${selected?.sku_code ?? ''}`" :subtitle="selected?.sku_description" :saving="saving" submit-text="Confirm put-away" @submit="confirm">
            <v-text-field v-model="quantity" :label="`Quantity (${selected?.unit})`" type="number" min="0" :hint="`Up to ${formatDecimal(selected?.quantity)}`" persistent-hint class="mb-4" :error-messages="errors.quantity" />
            <ScanField :warehouse-id="warehouseId" expect="location" label="Scan the destination bin" autofocus @scanned="(result) => { bin = result.location; errors = {}; }" />
            <v-alert v-if="bin" type="success" variant="tonal" density="compact" :icon="mdiMapMarkerOutline">Destination: <strong>{{ bin.code }}</strong><template v-if="bin.zone"> (zone {{ bin.zone }})</template></v-alert>
            <v-alert v-if="errors.to_location_id" type="error" variant="tonal" density="compact" class="mt-2">{{ errors.to_location_id[0] }}</v-alert>
        </FormDialog>
    </div>
</template>
