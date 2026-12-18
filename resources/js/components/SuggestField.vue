<script setup>
import { ref } from 'vue';
import http from '../plugins/http';

/**
 * A text field that offers values already used in this company (drivers, brands, zones...),
 * so people pick instead of retyping. A new value can still be typed the first time.
 */
const props = defineProps({
    field: { type: String, required: true },
});
const model = defineModel({ type: String, default: '' });

const items = ref([]);
const loading = ref(false);
let timer;

async function load(term) {
    loading.value = true;
    try {
        items.value = (await http.get(`/api/suggestions/${props.field}`, { params: { q: term || undefined } })).data.data;
    } finally {
        loading.value = false;
    }
}

function onSearch(term) {
    clearTimeout(timer);
    timer = setTimeout(() => load(term), 200);
}
</script>

<template>
    <v-combobox
        v-model="model"
        :items="items"
        :loading="loading"
        hide-no-data
        no-filter
        @update:search="onSearch"
        @focus="items.length || load('')"
    />
</template>
