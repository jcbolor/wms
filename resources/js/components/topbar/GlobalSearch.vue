<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import {
    mdiAccountOutline, mdiClipboardListOutline, mdiFileDocumentOutline, mdiKeyboardReturn, mdiMagnify, mdiMapMarkerOutline,
    mdiPackageVariant, mdiPlusMinusVariant, mdiShapeOutline, mdiStorefrontOutline, mdiSwapHorizontal, mdiTruckDeliveryOutline,
} from '@mdi/js';
import http from '../../plugins/http';

/**
 * Find SKUs, bins, documents and people from anywhere. Press / to focus, Enter opens the first result.
 */
const props = defineProps({ autofocus: { type: Boolean, default: false }, block: { type: Boolean, default: false } });
const emit = defineEmits(['navigated']);
const router = useRouter();

const query = ref('');
const groups = ref([]);
const loading = ref(false);
const open = ref(false);
const field = ref(null);
let timer;

const icons = {
    sku: mdiShapeOutline, bin: mdiMapMarkerOutline, receipt: mdiTruckDeliveryOutline, stock_request: mdiStorefrontOutline,
    package: mdiPackageVariant, transfer: mdiSwapHorizontal, adjustment: mdiPlusMinusVariant, count: mdiClipboardListOutline,
    return: mdiKeyboardReturn, user: mdiAccountOutline,
};
const first = computed(() => groups.value[0]?.items[0] ?? null);

watch(query, (value) => {
    clearTimeout(timer);
    if (value.trim().length < 2) {
        groups.value = [];
        return;
    }
    timer = setTimeout(async () => {
        loading.value = true;
        try {
            groups.value = (await http.get('/api/search', { params: { q: value.trim() } })).data.data;
            open.value = true;
        } catch {
            groups.value = [];
        } finally {
            loading.value = false;
        }
    }, 250);
});

function go(item) {
    if (!item) {
        return;
    }
    router.push(item.route);
    open.value = false;
    query.value = '';
    emit('navigated');
}

function onShortcut(event) {
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
    if (event.key === '/' && !typing) {
        event.preventDefault();
        field.value?.focus();
    }
}

onMounted(() => document.addEventListener('keydown', onShortcut));
onBeforeUnmount(() => document.removeEventListener('keydown', onShortcut));
</script>

<template>
    <div class="flex-grow-1" :style="block ? '' : 'max-width: 460px; min-width: 280px'">
        <v-text-field
            ref="field"
            v-model="query"
            :prepend-inner-icon="mdiMagnify"
            placeholder="Find SKUs, bins, documents or people"
            variant="solo-filled"
            flat
            rounded="pill"
            density="compact"
            hide-details
            single-line
            :loading="loading"
            :autofocus="autofocus"
            class="global-search"
            @focus="groups.length && (open = true)"
            @keydown.enter.prevent="go(first)"
            @keydown.esc="open = false"
        >
            <template v-if="!block" #append-inner>
                <kbd class="search-kbd">/</kbd>
            </template>
        </v-text-field>

        <v-menu v-model="open" activator="parent" :open-on-click="false" :open-on-focus="false" :close-on-content-click="false" location="bottom start" offset="6" :max-width="520" :min-width="block ? '100%' : 420">
            <v-card rounded="xl" class="py-2">
                <div v-if="!groups.length" class="px-5 py-4 text-body-medium text-medium-emphasis">
                    {{ loading ? 'Searching…' : `Nothing matches “${query}”.` }}
                </div>
                <v-list v-else density="compact" class="py-0">
                    <template v-for="group in groups" :key="group.title">
                        <v-list-subheader class="text-label-small text-uppercase">{{ group.title }}</v-list-subheader>
                        <v-list-item v-for="item in group.items" :key="`${item.kind}-${item.title}`" :prepend-icon="icons[item.kind] ?? mdiFileDocumentOutline" rounded="lg" class="mx-2" @click="go(item)">
                            <v-list-item-title class="text-mono">{{ item.title }}</v-list-item-title>
                            <v-list-item-subtitle>{{ item.subtitle }}</v-list-item-subtitle>
                        </v-list-item>
                    </template>
                </v-list>
            </v-card>
        </v-menu>
    </div>
</template>
