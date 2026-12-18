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

const selected = ref(props.initial);
const items = ref(props.initial ? [props.initial] : []);
const search = ref('');
const loading = ref(false);
let timer;

const title = (sku) => `${sku.code} · ${sku.description}`;

watch(search, (term) => {
    clearTimeout(timer);
    // Choosing a SKU puts its title in the field; that is not a new search.
    if (selected.value && term === title(selected.value)) {
        return;
    }
    timer = setTimeout(async () => {
        loading.value = true;
        try {
            const found = (await http.get('/api/skus', { params: { search: term || undefined } })).data.data;
            // Keep the chosen SKU listed, so the field can still show its name.
            items.value = selected.value && !found.some((sku) => sku.id === selected.value.id) ? [selected.value, ...found] : found;
        } finally {
            loading.value = false;
        }
    }, 250);
});

function onSelect(id) {
    selected.value = items.value.find((sku) => sku.id === id) ?? null;
    model.value = id;
    emit('select', selected.value);
}
</script>

<template>
    <v-autocomplete
        :model-value="model"
        v-model:search="search"
        :items="items"
        item-value="id"
        :item-title="title"
        :label="label"
        :loading="loading"
        :error-messages="errorMessages"
        no-filter
        hide-no-data
        density="compact"
        @update:model-value="onSelect"
    />
</template>
