<script setup>
import { ref, watch } from 'vue';
import http from '../plugins/http';

/**
 * Search-as-you-type SKU picker. v-model holds the SKU id; `select` emits the whole SKU.
 */
const props = defineProps({
    label: { type: String, default: 'SKU' },
    initial: { type: Object, default: null },
    errorMessages: { type: [String, Array], default: () => [] },
});
const model = defineModel({ type: Number, default: null });
const emit = defineEmits(['select']);

const items = ref(props.initial ? [props.initial] : []);
const search = ref('');
const loading = ref(false);
let timer;

watch(search, (term) => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        loading.value = true;
        try {
            items.value = (await http.get('/api/skus', { params: { search: term || undefined } })).data.data;
        } finally {
            loading.value = false;
        }
    }, 250);
});

function onSelect(id) {
    model.value = id;
    emit('select', items.value.find((sku) => sku.id === id) ?? null);
}
</script>

<template>
    <v-autocomplete
        :model-value="model"
        v-model:search="search"
        :items="items"
        item-value="id"
        :item-title="(sku) => `${sku.code} · ${sku.description}`"
        :label="label"
        :loading="loading"
        :error-messages="errorMessages"
        no-filter
        hide-no-data
        density="compact"
        @update:model-value="onSelect"
    />
</template>
