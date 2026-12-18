<script setup>
import { computed, ref, watch } from 'vue';
import { mdiFileExcelOutline, mdiMagnify } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import SkuPicker from '../../components/SkuPicker.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { errorMessage } from '../../lib/errors';
import { formatDateTime } from '../../lib/format';

const auth = useAuthStore();
const notify = useNotifyStore();
const { warehouses, warehouseId } = useWarehouses();

const report = ref('stock-on-hand');
const group = ref('sku');
const search = ref('');
const skuId = ref(null);
const from = ref('');
const to = ref('');
const rows = ref([]);
const total = ref(0);
const loading = ref(false);
const exporting = ref(false);
const page = ref(1);
const itemsPerPage = ref(50);

const showCosts = computed(() => auth.can('costs.view'));
const numeric = { align: 'end', sortable: false };

const headers = computed(() => {
    if (report.value === 'stock-on-hand' && group.value === 'sku') {
        return [
            { title: 'SKU', key: 'sku', sortable: false }, { title: 'Description', key: 'description', sortable: false }, { title: 'Unit', key: 'unit', sortable: false },
            { title: 'On hand', key: 'on_hand', ...numeric }, { title: 'Available', key: 'available', ...numeric }, { title: 'Allocated', key: 'allocated', ...numeric },
            { title: 'Can promise', key: 'can_promise', ...numeric }, { title: 'Quarantine', key: 'quarantine', ...numeric }, { title: 'Damaged', key: 'damaged', ...numeric },
            ...(showCosts.value ? [{ title: 'Value', key: 'value', ...numeric }] : []),
        ];
    }
    if (report.value === 'stock-on-hand') {
        return [
            { title: 'Location', key: 'location', sortable: false }, { title: 'SKU', key: 'sku', sortable: false }, { title: 'Description', key: 'description', sortable: false },
            { title: 'Lot', key: 'lot', sortable: false }, { title: 'Status', key: 'status', sortable: false }, { title: 'Quantity', key: 'quantity', ...numeric },
            ...(showCosts.value ? [{ title: 'Value', key: 'value', ...numeric }] : []),
        ];
    }
    if (report.value === 'movements') {
        return [
            { title: 'Posted', key: 'posted_at', sortable: false }, { title: 'Type', key: 'type', sortable: false }, { title: 'Location', key: 'location', sortable: false },
            { title: 'SKU', key: 'sku', sortable: false }, { title: 'Status', key: 'status', sortable: false }, { title: 'Quantity', key: 'quantity', ...numeric },
            { title: 'By', key: 'by', sortable: false }, { title: 'Note', key: 'note', sortable: false },
        ];
    }
    return [
        { title: 'Date', key: 'date', sortable: false }, { title: 'Kind', key: 'kind', sortable: false }, { title: 'Document', key: 'document', sortable: false },
        { title: 'SKU', key: 'sku', sortable: false }, { title: 'Expected', key: 'expected', ...numeric }, { title: 'Actual', key: 'actual', ...numeric },
        { title: 'Difference', key: 'difference', ...numeric }, { title: 'Note', key: 'note', sortable: false },
    ];
});

function params(extra = {}) {
    return {
        warehouse_id: warehouseId.value ?? undefined,
        group: report.value === 'stock-on-hand' ? group.value : undefined,
        search: report.value === 'stock-on-hand' ? search.value || undefined : undefined,
        sku_id: report.value === 'movements' ? skuId.value ?? undefined : undefined,
        from: report.value === 'movements' ? from.value || undefined : undefined,
        to: report.value === 'movements' ? to.value || undefined : undefined,
        ...extra,
    };
}

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get(`/api/reports/${report.value}`, { params: params({ page: page.value, per_page: itemsPerPage.value }) });
        rows.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

async function exportExcel() {
    exporting.value = true;
    try {
        const response = await http.get(`/api/reports/${report.value}`, { params: params({ export: 1 }), responseType: 'blob' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(response.data);
        link.download = `warepro-${report.value}.xlsx`;
        link.click();
        URL.revokeObjectURL(link.href);
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        exporting.value = false;
    }
}

let timer;
watch([report, group, search, skuId, from, to, warehouseId], () => {
    clearTimeout(timer);
    timer = setTimeout(() => (page.value === 1 ? load() : (page.value = 1)), 250);
});
</script>

<template>
    <div>
        <PageHeader title="Reports" subtitle="Stock on hand, every movement, and every recorded difference.">
            <template #actions>
                <v-btn v-if="auth.can('reports.export')" color="primary" variant="tonal" :prepend-icon="mdiFileExcelOutline" :loading="exporting" @click="exportExcel">Export to Excel</v-btn>
            </template>
        </PageHeader>

        <v-tabs v-model="report" color="primary" density="compact" class="mb-3">
            <v-tab value="stock-on-hand">Stock on hand</v-tab>
            <v-tab value="movements">Movements</v-tab>
            <v-tab value="discrepancies">Discrepancies</v-tab>
        </v-tabs>

        <v-card>
            <div class="d-flex flex-wrap align-center ga-3 pa-4">
                <v-select v-model="warehouseId" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Warehouse" density="compact" hide-details style="flex: 0 1 240px; min-width: 200px" />
                <template v-if="report === 'stock-on-hand'">
                    <v-btn-toggle v-model="group" mandatory color="primary" variant="outlined" divided density="compact" rounded="lg" style="height: 40px">
                        <v-btn value="sku">By SKU</v-btn>
                        <v-btn value="bin">By bin</v-btn>
                    </v-btn-toggle>
                    <v-text-field v-model="search" :prepend-inner-icon="mdiMagnify" label="Search" placeholder="SKU or product" density="compact" hide-details clearable style="flex: 0 1 280px; min-width: 200px" />
                </template>
                <template v-else-if="report === 'movements'">
                    <SkuPicker v-model="skuId" label="SKU" density="compact" placeholder="Any SKU" persistent-placeholder hide-details clearable style="flex: 1 1 280px; min-width: 220px; max-width: 360px" />
                    <v-text-field v-model="from" type="date" label="From" density="compact" hide-details style="flex: 0 0 170px" />
                    <v-text-field v-model="to" type="date" label="To" density="compact" hide-details style="flex: 0 0 170px" />
                </template>
            </div>
            <v-divider />
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="rows"
                :items-length="total"
                :loading="loading"
                :items-per-page-options="[25, 50, 100, 500]"
                mobile-breakpoint="sm"
                @update:options="load"
            >
                <template #[`item.sku`]="{ item }"><span class="text-mono">{{ item.sku }}</span></template>
                <template #[`item.location`]="{ item }"><span class="text-mono">{{ item.location }}</span></template>
                <template #[`item.posted_at`]="{ item }"><span class="text-no-wrap">{{ formatDateTime(item.posted_at) }}</span></template>
                <template #[`item.date`]="{ item }"><span class="text-no-wrap">{{ formatDateTime(item.date) }}</span></template>
                <template #[`item.quantity`]="{ item }"><span :class="Number(item.quantity) < 0 ? 'text-error' : ''">{{ item.quantity }}</span></template>
                <template #[`item.difference`]="{ item }"><span class="font-weight-bold" :class="Number(item.difference) < 0 ? 'text-error' : 'text-success'">{{ Number(item.difference) > 0 ? '+' : '' }}{{ item.difference }}</span></template>
                <template #[`item.value`]="{ item }">{{ item.value === null ? '—' : Number(item.value).toLocaleString(undefined, { minimumFractionDigits: 2 }) }}</template>
                <template #no-data><v-empty-state title="Nothing to show" text="Try another warehouse or widen the filters." class="py-10" /></template>
            </v-data-table-server>
        </v-card>
    </div>
</template>
