<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { mdiMagnify, mdiPencilOutline, mdiPlus, mdiPrinterOutline, mdiWarehouse } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useForm } from '../../composables/useForm';
import { errorMessage } from '../../lib/errors';
import SuggestField from '../../components/SuggestField.vue';
import { barcodeSvg, escapeHtml, printLabels } from '../../lib/labels';

const auth = useAuthStore();
const notify = useNotifyStore();
const canManage = computed(() => auth.can('master_data.manage'));

const warehouses = ref([]);
const warehouseId = ref(null);
const warehouse = computed(() => warehouses.value.find((item) => item.id === warehouseId.value));

const locations = ref([]);
const total = ref(0);
const loading = ref(false);
// Search results in the top bar open this page on the bin's warehouse (?warehouse=1&search=A-01-01).
const route = useRoute();
const search = ref(route.query.search ?? '');
const kind = ref(null);
const page = ref(1);
const itemsPerPage = ref(50);
const selected = ref([]);

/** One label per chosen bin: its code in large print and as a barcode, for scanning at the shelf. */
function printBinLabels() {
    const bins = selected.value;
    printLabels(`Bin labels · ${warehouse.value?.code ?? ''}`, () => Promise.all(bins.map(async (bin) => `
        <div class="code">${escapeHtml(bin.code)}</div>${await barcodeSvg(bin.code, { height: 48 })}
        <p class="small">${escapeHtml(warehouse.value?.code ?? '')}${bin.zone ? ` · Zone ${escapeHtml(bin.zone)}` : ''}</p>`)), { width: '70mm', height: '35mm' })
        .then((opened) => opened || notify.error('Allow pop-ups for this site to print labels.'));
}

const kinds = [
    { value: 'bin', title: 'Bin' },
    { value: 'dock', title: 'Receiving dock' },
    { value: 'staging', title: 'Packing staging' },
];

const headers = [
    { title: 'Code', key: 'code', sortable: false },
    { title: 'Zone', key: 'zone', sortable: false },
    { title: 'Type', key: 'kind_label', sortable: false },
    { title: 'Status', key: 'is_active', sortable: false, width: 110 },
    { title: '', key: 'actions', sortable: false, align: 'end', width: 64 },
];

const warehouseForm = useForm({ code: '', name: '', address: '', is_active: true });
const locationForm = useForm({ code: '', zone: '', kind: 'bin', is_active: true });

async function loadWarehouses(selectId = null) {
    warehouses.value = (await http.get('/api/warehouses')).data.data;
    warehouseId.value = selectId ?? warehouseId.value ?? warehouses.value[0]?.id ?? null;
}

async function loadLocations() {
    if (!warehouseId.value) {
        locations.value = [];
        return;
    }
    loading.value = true;
    try {
        const { data } = await http.get(`/api/warehouses/${warehouseId.value}/locations`, {
            params: { page: page.value, per_page: itemsPerPage.value, search: search.value || undefined, kind: kind.value ?? undefined },
        });
        locations.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

let timer;
// Labels are printed per warehouse, so a choice does not carry over to another one.
watch(warehouseId, () => (selected.value = []));
watch([search, kind, warehouseId], () => {
    clearTimeout(timer);
    timer = setTimeout(() => (page.value === 1 ? loadLocations() : (page.value = 1)), 250);
});

async function saveWarehouse() {
    const saved = await warehouseForm.submit({
        create: '/api/warehouses',
        update: (item) => `/api/warehouses/${item.id}`,
        success: (item) => `${item.name} was saved.`,
    });
    if (saved) {
        await loadWarehouses(saved.id);
    }
}

async function saveLocation() {
    const saved = await locationForm.submit({
        create: `/api/warehouses/${warehouseId.value}/locations`,
        update: (item) => `/api/locations/${item.id}`,
        success: (item) => `${item.code} was saved.`,
    });
    if (saved) {
        await Promise.all([loadLocations(), loadWarehouses()]);
    }
}

onMounted(() => loadWarehouses(route.query.warehouse ? Number(route.query.warehouse) : null));
</script>

<template>
    <div>
        <PageHeader title="Warehouses & bins" subtitle="Each warehouse comes with a receiving dock and a packing area. Add the bins on your shelving.">
            <template #actions>
                <v-btn v-if="canManage" variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="warehouseForm.edit()">Add warehouse</v-btn>
            </template>
        </PageHeader>

        <v-empty-state v-if="!warehouses.length" :icon="mdiWarehouse" title="No warehouses yet" :text="canManage ? 'Add your first warehouse to start adding bins.' : 'Ask an administrator or warehouse manager to add one.'" />

        <template v-else>
            <v-chip-group v-model="warehouseId" mandatory selected-class="bg-primary text-white" class="mb-4">
                <v-chip v-for="item in warehouses" :key="item.id" :value="item.id" size="large" variant="outlined" filter>
                    {{ item.code }} · {{ item.name }}
                    <span class="ml-2 text-body-small" style="opacity: 0.7">{{ item.bins_count }} bins</span>
                </v-chip>
            </v-chip-group>

            <v-card>
                <div class="d-flex flex-wrap align-center ga-3 pa-4">
                    <v-text-field v-model="search" :prepend-inner-icon="mdiMagnify" placeholder="Search code or zone" density="compact" hide-details clearable style="flex: 0 1 300px; min-width: 200px" />
                    <v-select v-model="kind" :items="kinds" placeholder="Any type" density="compact" hide-details clearable style="flex: 0 0 200px" />
                    <v-spacer />
                    <v-btn v-if="selected.length" variant="tonal" color="primary" :prepend-icon="mdiPrinterOutline" @click="printBinLabels">Print {{ selected.length }} label{{ selected.length === 1 ? '' : 's' }}</v-btn>
                    <v-btn v-if="canManage" variant="text" color="primary" :prepend-icon="mdiPencilOutline" @click="warehouseForm.edit(warehouse)">Edit warehouse</v-btn>
                    <v-btn v-if="canManage" color="primary" :prepend-icon="mdiPlus" @click="locationForm.edit()">Add location</v-btn>
                </div>
                <v-divider />
                <v-data-table-server
                    v-model="selected"
                    show-select
                    return-object
                    v-model:page="page"
                    v-model:items-per-page="itemsPerPage"
                    :headers="headers"
                    :items="locations"
                    :items-length="total"
                    :loading="loading"
                    :items-per-page-options="[25, 50, 100, 500]"
                    mobile-breakpoint="sm"
                    @update:options="loadLocations"
                >
                    <template #[`item.code`]="{ item }"><span class="text-mono font-weight-medium">{{ item.code }}</span></template>
                    <template #[`item.zone`]="{ item }">{{ item.zone || '—' }}</template>
                    <template #[`item.is_active`]="{ item }">
                        <v-chip :color="item.is_active ? 'success' : 'default'" size="small" variant="tonal">{{ item.is_active ? 'Active' : 'Inactive' }}</v-chip>
                    </template>
                    <template #[`item.actions`]="{ item }">
                        <v-btn v-if="canManage" :icon="mdiPencilOutline" variant="text" size="small" @click="locationForm.edit(item)" />
                    </template>
                    <template #no-data>
                        <v-empty-state title="No locations match" text="Add bins here, or import them from Excel." class="py-10" />
                    </template>
                </v-data-table-server>
            </v-card>
        </template>

        <FormDialog v-model="warehouseForm.open.value" :title="warehouseForm.editing.value ? 'Edit warehouse' : 'Add warehouse'" :saving="warehouseForm.saving.value" @submit="saveWarehouse">
            <v-row dense>
                <v-col cols="12" sm="4"><v-text-field v-model="warehouseForm.form.code" label="Code" :error-messages="warehouseForm.errors.value.code" autofocus /></v-col>
                <v-col cols="12" sm="8"><v-text-field v-model="warehouseForm.form.name" label="Name" :error-messages="warehouseForm.errors.value.name" /></v-col>
                <v-col cols="12"><v-text-field v-model="warehouseForm.form.address" label="Address" :error-messages="warehouseForm.errors.value.address" /></v-col>
            </v-row>
            <v-switch v-model="warehouseForm.form.is_active" label="Active" hide-details />
        </FormDialog>

        <FormDialog v-model="locationForm.open.value" :title="locationForm.editing.value ? 'Edit location' : 'Add location'" :subtitle="warehouse?.name" :saving="locationForm.saving.value" @submit="saveLocation">
            <v-row dense>
                <v-col cols="12" sm="6"><v-text-field v-model="locationForm.form.code" label="Code" hint="As printed on the bin label, e.g. A-01-02" persistent-hint :error-messages="locationForm.errors.value.code" autofocus /></v-col>
                <v-col cols="12" sm="6"><SuggestField field="zone" v-model="locationForm.form.zone" label="Zone" :error-messages="locationForm.errors.value.zone" /></v-col>
                <v-col cols="12"><v-select v-model="locationForm.form.kind" :items="kinds" label="Type" :error-messages="locationForm.errors.value.kind" /></v-col>
            </v-row>
            <v-alert v-if="locationForm.errors.value.location" type="error" variant="tonal" density="compact" class="mb-2">{{ locationForm.errors.value.location[0] }}</v-alert>
            <v-switch v-model="locationForm.form.is_active" label="Active" hide-details />
        </FormDialog>
    </div>
</template>
