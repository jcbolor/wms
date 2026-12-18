<script setup>
import { ref, watch } from 'vue';
import http from '../../plugins/http';

/**
 * Choose a bin of a warehouse by typing its code. v-model holds the whole location object.
 */
const props = defineProps({
    warehouseId: { type: Number, default: null },
    label: { type: String, default: 'Bin' },
    kinds: { type: String, default: 'bin' },
    errorMessages: { type: [String, Array], default: () => [] },
});
const model = defineModel({ type: Object, default: null });

const items = ref([]);
const search = ref('');
const loading = ref(false);
let timer;

async function load(term = '') {
    if (!props.warehouseId) {
        return;
    }
    loading.value = true;
    try {
        const { data } = await http.get(`/api/warehouses/${props.warehouseId}/locations`, { params: { search: term || undefined, per_page: 50 } });
        items.value = data.data.filter((location) => props.kinds.split(',').includes(location.kind) && location.is_active);
    } finally {
        loading.value = false;
    }
}

watch(search, (term) => {
    clearTimeout(timer);
    timer = setTimeout(() => load(term), 200);
});
watch(() => props.warehouseId, () => load(), { immediate: true });
</script>

<template>
    <v-autocomplete
        v-model="model"
        v-model:search="search"
        :items="items"
        item-title="code"
        return-object
        :label="label"
        :loading="loading"
        :error-messages="errorMessages"
        no-filter
        density="compact"
    >
        <template #item="{ props: itemProps, item }">
            <v-list-item v-bind="itemProps" :subtitle="item.raw.zone ? `Zone ${item.raw.zone} · ${item.raw.kind_label}` : item.raw.kind_label" />
        </template>
    </v-autocomplete>
</template>
