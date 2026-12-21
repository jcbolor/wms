<script setup>
import { computed, watch } from 'vue';
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import FormDialog from '../FormDialog.vue';
import { useForm } from '../../composables/useForm';
import SuggestField from '../SuggestField.vue';

const props = defineProps({
    product: { type: Object, default: null },
    sku: { type: Object, default: null },
    units: { type: Array, required: true },
});
const open = defineModel({ type: Boolean });
const emit = defineEmits(['saved']);

const { form, errors, open: formOpen, saving, edit, submit } = useForm({
    code: '', color: '', size: '', base_uom_id: null, track_lot: false, track_expiry: false, min_quantity: null, is_active: true, units: [],
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }
    edit(props.sku);
    form.units = props.sku
        ? props.sku.units.map((unit) => ({ uom_id: unit.uom_id, factor: Number(unit.factor), barcode: unit.barcode ?? '' }))
        : [];
    if (!props.sku && props.units.length) {
        form.base_uom_id = props.units[0].id;
    }
});
watch(formOpen, (isOpen) => (open.value = isOpen));

// The base unit is always the first pack level, with factor 1.
watch(() => form.base_uom_id, (baseId) => {
    if (!baseId) {
        return;
    }
    const others = form.units.filter((unit) => unit.uom_id !== baseId && unit.factor !== 1);
    const existing = form.units.find((unit) => unit.uom_id === baseId);
    form.units = [{ uom_id: baseId, factor: 1, barcode: existing?.barcode ?? '' }, ...others];
});

const packUnits = computed(() => props.units.filter((unit) => unit.id !== form.base_uom_id));

async function save() {
    const saved = await submit({
        create: `/api/products/${props.product.id}/skus`,
        update: (sku) => `/api/skus/${sku.id}`,
        payload: () => ({ ...form, units: form.units.map((unit) => ({ ...unit, barcode: unit.barcode || null })) }),
        success: (sku) => `${sku.code} was saved.`,
    });
    if (saved) {
        emit('saved');
    }
}
</script>

<template>
    <FormDialog
        v-model="formOpen"
        :title="sku ? `Edit ${sku.code}` : 'Add SKU'"
        :subtitle="product ? `${product.code} · ${product.name}` : ''"
        :saving="saving"
        width="680"
        @submit="save"
    >
        <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.code" label="SKU code" :error-messages="errors.code" autofocus /></v-col>
            <v-col cols="6" sm="3"><SuggestField field="color" v-model="form.color" label="Colour" :error-messages="errors.color" /></v-col>
            <v-col cols="6" sm="3"><SuggestField field="size" v-model="form.size" label="Size" :error-messages="errors.size" /></v-col>
            <v-col cols="12" sm="6">
                <v-select v-model="form.base_uom_id" :items="units" item-title="name" item-value="id" label="Base unit" hint="Stock is counted in this unit." persistent-hint :error-messages="errors.base_uom_id" />
            </v-col>
            <v-col cols="12" sm="6" class="d-flex align-center ga-4">
                <v-switch v-model="form.track_lot" label="Track lots" hide-details density="compact" />
                <v-switch v-model="form.track_expiry" label="Track expiry" hide-details density="compact" />
            </v-col>
            <v-col cols="12" sm="6">
                <v-text-field
                    v-model="form.min_quantity"
                    label="Low-stock alert below (optional)"
                    type="number"
                    min="0"
                    hint="In base units, per warehouse. Empty: no alert."
                    persistent-hint
                    :error-messages="errors.min_quantity"
                />
            </v-col>
        </v-row>

        <div class="d-flex align-center mt-4 mb-2">
            <span class="text-title-small font-weight-bold text-primary">Pack levels and barcodes</span>
            <v-spacer />
            <v-btn size="small" variant="tonal" color="primary" :prepend-icon="mdiPlus" :disabled="!packUnits.length" @click="form.units.push({ uom_id: packUnits[0].id, factor: 12, barcode: '' })">
                Add pack level
            </v-btn>
        </div>
        <v-alert v-if="errors.units" type="error" variant="tonal" density="compact" class="mb-3">{{ errors.units[0] }}</v-alert>

        <v-row v-for="(unit, index) in form.units" :key="index" dense align="center">
            <v-col cols="12" sm="4">
                <v-select v-model="unit.uom_id" :items="index === 0 ? units : packUnits" item-title="name" item-value="id" label="Unit" :disabled="index === 0" density="compact" :error-messages="errors[`units.${index}.uom_id`]" />
            </v-col>
            <v-col cols="5" sm="3">
                <v-text-field v-model.number="unit.factor" label="Base units" type="number" :disabled="index === 0" density="compact" :error-messages="errors[`units.${index}.factor`]" />
            </v-col>
            <v-col cols="5" sm="4">
                <v-text-field v-model="unit.barcode" label="Barcode" density="compact" :error-messages="errors[`units.${index}.barcode`]" />
            </v-col>
            <v-col cols="2" sm="1" class="text-end">
                <v-btn v-if="index > 0" :icon="mdiDeleteOutline" variant="text" size="small" color="error" @click="form.units.splice(index, 1)" />
            </v-col>
        </v-row>

        <v-switch v-model="form.is_active" label="Active" hide-details class="mt-2" />
    </FormDialog>
</template>
