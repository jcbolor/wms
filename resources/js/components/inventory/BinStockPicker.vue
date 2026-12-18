<script setup>
import { ref, watch } from 'vue';
import BinPicker from './BinPicker.vue';
import ScanField from '../ScanField.vue';
import http from '../../plugins/http';
import { formatDecimal } from '../../lib/format';

/**
 * Pick a line of stock: choose or scan a bin, then one of the SKUs, lots and statuses in it.
 * v-model holds { location, sku, lot_id, lot_no, status, status_label, quantity, movable }.
 */
const props = defineProps({
    warehouseId: { type: Number, default: null },
    statuses: { type: Array, default: () => ['available'] },
    kinds: { type: String, default: 'bin' },
    label: { type: String, default: 'From bin' },
});
const model = defineModel({ type: Object, default: null });

const location = ref(null);
const rows = ref([]);
const loading = ref(false);

watch(location, async (value) => {
    model.value = null;
    rows.value = [];
    if (!value) {
        return;
    }
    loading.value = true;
    try {
        const { data } = await http.get(`/api/stock/locations/${value.id}`);
        rows.value = data.data.filter((row) => props.statuses.includes(row.status));
        if (rows.value.length === 1) {
            choose(rows.value[0]);
        }
    } finally {
        loading.value = false;
    }
});

function choose(row) {
    model.value = { ...row, location: location.value };
}

function isChosen(row) {
    return model.value && model.value.sku.id === row.sku.id && model.value.lot_id === row.lot_id && model.value.status === row.status;
}
</script>

<template>
    <div>
        <v-row dense>
            <v-col cols="12" sm="6"><ScanField :warehouse-id="warehouseId" expect="location" label="Scan the bin" @scanned="(result) => (location = result.location)" /></v-col>
            <v-col cols="12" sm="6"><BinPicker v-model="location" :warehouse-id="warehouseId" :kinds="kinds" :label="`or choose ${label.toLowerCase()}`" /></v-col>
        </v-row>
        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-2" />
        <v-alert v-else-if="location && !rows.length" type="info" variant="tonal" density="compact">{{ location.code }} has no stock to choose from.</v-alert>
        <v-list v-else-if="rows.length" density="compact" class="border rounded-lg py-0 mb-2">
            <v-list-item
                v-for="row in rows"
                :key="`${row.sku.id}-${row.lot_id}-${row.status}`"
                :active="isChosen(row)"
                color="primary"
                @click="choose(row)"
            >
                <v-list-item-title class="text-mono">{{ row.sku.code }}</v-list-item-title>
                <v-list-item-subtitle>{{ row.sku.description }}<template v-if="row.lot_no"> · lot {{ row.lot_no }}</template></v-list-item-subtitle>
                <template #append>
                    <div class="text-end">
                        <div class="font-weight-bold">{{ formatDecimal(row.movable) }} <span class="text-body-small">{{ row.sku.unit }}</span></div>
                        <div v-if="statuses.length > 1 || row.status !== 'available'" class="text-body-small text-medium-emphasis">{{ row.status_label }}</div>
                    </div>
                </template>
            </v-list-item>
        </v-list>
    </div>
</template>
