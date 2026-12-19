<script setup>
import { computed, ref, watch } from 'vue';
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import FormDialog from '../FormDialog.vue';
import SkuPicker from '../SkuPicker.vue';
import http from '../../plugins/http';
import { useForm } from '../../composables/useForm';
import { useAuthStore } from '../../stores/auth';
import { confirm } from '../../composables/useConfirm';

const props = defineProps({ warehouses: { type: Array, required: true }, warehouseId: { type: Number, default: null } });
const open = defineModel({ type: Boolean });
const emit = defineEmits(['saved']);
const auth = useAuthStore();
const canCost = computed(() => auth.can('costs.view'));

const { form, errors, open: formOpen, saving, edit, submit } = useForm({ warehouse_id: null, reference: '', supplier_id: null, notes: '', lines: [] });

const suppliers = ref([]);
const supplierHint = computed(() => (auth.can('settings.manage') ? 'Not listed? Add it under Settings → Suppliers.' : 'Not listed? Ask an administrator to add it.'));

function blankLine() {
    return { sku_id: null, sku: null, uom_id: null, expected_quantity: '', lot_no: '', expiry_date: '', unit_cost: '' };
}

watch(open, async (isOpen) => {
    if (isOpen) {
        edit();
        http.get('/api/suppliers').then(({ data }) => (suppliers.value = data.data.filter((supplier) => supplier.is_active)));
        form.warehouse_id = props.warehouseId;
        form.lines = [blankLine()];
    }
});
watch(formOpen, (isOpen) => (open.value = isOpen));

function pickSku(line, sku) {
    line.sku = sku;
    line.uom_id = sku?.units?.[0]?.uom_id ?? null;
}

async function save(confirmDuplicate = false) {
    const saved = await submit({
        create: '/api/receipts',
        payload: () => ({
            ...form,
            confirm_duplicate: confirmDuplicate,
            lines: form.lines.map(({ sku, ...line }) => Object.fromEntries(Object.entries(line).filter(([key, value]) => value !== '' && !(key === 'unit_cost' && !canCost.value)))),
        }),
        success: (receipt) => `${receipt.receipt_no} was created.`,
    });
    // Same supplier and reference as a recent receipt: ask before counting a delivery twice.
    const duplicate = errors.value.duplicate_reference;
    if (!saved && duplicate && await confirm({
        title: 'Same delivery?',
        text: Array.isArray(duplicate) ? duplicate[0] : duplicate,
        confirmText: 'Save anyway',
        cancelText: 'Go back',
        color: 'warning',
    })) {
        return save(true);
    }
    if (saved) {
        emit('saved', saved);
    }
}
</script>

<template>
    <FormDialog v-model="formOpen" title="New receipt" subtitle="Record what the delivery should contain. Quantities are counted in the next step." :saving="saving" submit-text="Create receipt" width="980" @submit="save">
        <v-row dense>
            <v-col cols="12" sm="4">
                <v-select v-model="form.warehouse_id" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Warehouse" :error-messages="errors.warehouse_id" />
            </v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.reference" label="PO or delivery reference" :error-messages="errors.reference" /></v-col>
            <v-col cols="12" sm="4"><v-autocomplete
                    v-model="form.supplier_id"
                    :items="suppliers"
                    item-value="id"
                    :item-title="(supplier) => `${supplier.name} (${supplier.code})`"
                    label="Supplier"
                    :hint="supplierHint"
                    persistent-hint
                    clearable
                    :error-messages="errors.supplier_id"
                /></v-col>
        </v-row>

        <div class="d-flex align-center mb-2">
            <span class="text-title-small font-weight-bold text-primary">Lines</span>
            <v-spacer />
            <v-btn size="small" variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="form.lines.push(blankLine())">Add line</v-btn>
        </div>
        <v-alert v-if="errors.lines" type="error" variant="tonal" density="compact" class="mb-2">{{ errors.lines[0] }}</v-alert>

        <v-sheet v-for="(line, index) in form.lines" :key="index" border rounded="lg" class="pa-3 mb-2">
            <v-row dense align="center">
                <v-col cols="12" md="5">
                    <SkuPicker v-model="line.sku_id" density="compact" :error-messages="errors[`lines.${index}.sku_id`]" @select="pickSku(line, $event)" />
                </v-col>
                <v-col cols="6" md="2">
                    <v-select v-model="line.uom_id" :items="line.sku?.units ?? []" item-value="uom_id" item-title="unit" label="Unit" density="compact" :error-messages="errors[`lines.${index}.uom_id`]" />
                </v-col>
                <v-col cols="6" md="2">
                    <v-text-field v-model="line.expected_quantity" label="Expected" type="number" density="compact" :error-messages="errors[`lines.${index}.expected_quantity`]" />
                </v-col>
                <v-col v-if="canCost" cols="6" md="2">
                    <v-text-field v-model="line.unit_cost" label="Unit cost" type="number" density="compact" :error-messages="errors[`lines.${index}.unit_cost`]" />
                </v-col>
                <v-col cols="6" md="1" class="text-end">
                    <v-btn :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="form.lines.length === 1" @click="form.lines.splice(index, 1)" />
                </v-col>
                <template v-if="line.sku?.track_lot || line.sku?.track_expiry">
                    <v-col cols="6" md="3"><v-text-field v-model="line.lot_no" label="Lot number" density="compact" :error-messages="errors[`lines.${index}.lot_no`]" /></v-col>
                    <v-col cols="6" md="3"><v-text-field v-model="line.expiry_date" label="Expiry" type="date" density="compact" :error-messages="errors[`lines.${index}.expiry_date`]" /></v-col>
                </template>
            </v-row>
        </v-sheet>

        <v-textarea v-model="form.notes" label="Notes" class="mt-3" :error-messages="errors.notes" />
    </FormDialog>
</template>
