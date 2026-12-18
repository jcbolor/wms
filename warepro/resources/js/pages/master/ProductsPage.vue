<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { mdiMagnify, mdiPackageVariantClosedPlus, mdiPencilOutline, mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import SkuDialog from '../../components/master/SkuDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useForm } from '../../composables/useForm';
import { errorMessage } from '../../lib/errors';
import { formatDecimal } from '../../lib/format';
import SuggestField from '../../components/SuggestField.vue';

const auth = useAuthStore();
const notify = useNotifyStore();
const canManage = computed(() => auth.can('master_data.manage'));

const headers = [
    { title: 'Product', key: 'name', sortable: false },
    { title: 'Brand', key: 'brand', sortable: false },
    { title: 'Category', key: 'category', sortable: false },
    { title: 'SKUs', key: 'skus', sortable: false, width: 90 },
    { title: 'Status', key: 'is_active', sortable: false, width: 110 },
    { title: '', key: 'actions', sortable: false, align: 'end', width: 64 },
    { title: '', key: 'data-table-expand', align: 'end' },
];

const products = ref([]);
const total = ref(0);
const loading = ref(false);
const units = ref([]);
// Search results in the top bar open this page already filtered (?search=SKU-CODE).
const search = ref(useRoute().query.search ?? '');
const page = ref(1);
const itemsPerPage = ref(25);
const expanded = ref([]);

const { form, errors, open, saving, editing, edit, submit } = useForm({ code: '', name: '', brand: '', category: '', description: '', is_active: true });

const skuDialog = ref(false);
const skuProduct = ref(null);
const skuEditing = ref(null);

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/products', { params: { page: page.value, per_page: itemsPerPage.value, search: search.value || undefined } });
        products.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

let timer;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => (page.value === 1 ? load() : (page.value = 1)), 300);
});

async function saveProduct() {
    const saved = await submit({ create: '/api/products', update: (product) => `/api/products/${product.id}`, success: (product) => `${product.name} was saved.` });
    if (saved) {
        await load();
        if (!editing.value) {
            expanded.value = [saved.id];
        }
    }
}

function openSku(product, sku = null) {
    skuProduct.value = product;
    skuEditing.value = sku;
    skuDialog.value = true;
}

function packLevels(sku) {
    return sku.units.filter((unit) => Number(unit.factor) !== 1).map((unit) => `${unit.unit} ×${formatDecimal(unit.factor)}`).join(', ');
}

onMounted(async () => {
    units.value = (await http.get('/api/units')).data.data;
});
</script>

<template>
    <div>
        <PageHeader title="Products & SKUs" subtitle="Each product has one or more SKUs (colour and size variants), each with its pack levels and barcodes.">
            <template #actions>
                <v-btn v-if="canManage" color="primary" :prepend-icon="mdiPlus" @click="edit()">Add product</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="pa-4">
                <v-text-field v-model="search" :prepend-inner-icon="mdiMagnify" placeholder="Search code, name, brand or barcode" density="compact" hide-details clearable style="max-width: 420px" />
            </div>
            <v-divider />
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                v-model:expanded="expanded"
                :headers="headers"
                :items="products"
                :items-length="total"
                :loading="loading"
                item-value="id"
                show-expand
                expand-on-click
                mobile-breakpoint="sm"
                @update:options="load"
            >
                <template #[`item.name`]="{ item }">
                    <div class="py-2">
                        <div class="font-weight-medium">{{ item.name }}</div>
                        <div class="text-body-small text-medium-emphasis text-mono">{{ item.code }}</div>
                    </div>
                </template>
                <template #[`item.skus`]="{ item }">{{ item.skus.length }}</template>
                <template #[`item.is_active`]="{ item }">
                    <v-chip :color="item.is_active ? 'success' : 'default'" size="small" variant="tonal">{{ item.is_active ? 'Active' : 'Inactive' }}</v-chip>
                </template>
                <template #[`item.actions`]="{ item }">
                    <v-btn v-if="canManage" :icon="mdiPencilOutline" variant="text" size="small" @click.stop="edit(item)" />
                </template>

                <template #expanded-row="{ columns, item }">
                    <tr>
                        <td :colspan="columns.length" class="bg-surface-variant pa-4">
                            <v-table density="compact" class="bg-transparent">
                                <thead>
                                    <tr>
                                        <th>SKU</th>
                                        <th>Colour</th>
                                        <th>Size</th>
                                        <th>Base unit</th>
                                        <th>Pack levels</th>
                                        <th>Barcode</th>
                                        <th />
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="sku in item.skus" :key="sku.id">
                                        <td class="text-mono font-weight-medium">{{ sku.code }}</td>
                                        <td>{{ sku.color || '—' }}</td>
                                        <td>{{ sku.size || '—' }}</td>
                                        <td>{{ sku.base_unit }}</td>
                                        <td>{{ packLevels(sku) || '—' }}</td>
                                        <td class="text-mono">{{ sku.units[0]?.barcode || '—' }}</td>
                                        <td class="text-end">
                                            <v-chip v-if="!sku.is_active" size="x-small" class="mr-2">Inactive</v-chip>
                                            <v-btn v-if="canManage" :icon="mdiPencilOutline" variant="text" size="x-small" @click="openSku(item, sku)" />
                                        </td>
                                    </tr>
                                    <tr v-if="!item.skus.length">
                                        <td colspan="7" class="text-medium-emphasis">No SKUs yet.</td>
                                    </tr>
                                </tbody>
                            </v-table>
                            <v-btn v-if="canManage" class="mt-2" size="small" variant="tonal" color="primary" :prepend-icon="mdiPackageVariantClosedPlus" @click="openSku(item)">Add SKU</v-btn>
                        </td>
                    </tr>
                </template>

                <template #no-data>
                    <v-empty-state title="No products yet" text="Add products one by one, or import them from Excel under Master data → Import." class="py-10" />
                </template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" :title="editing ? 'Edit product' : 'Add product'" :saving="saving" @submit="saveProduct">
            <v-row dense>
                <v-col cols="12" sm="5"><v-text-field v-model="form.code" label="Product code" :error-messages="errors.code" autofocus /></v-col>
                <v-col cols="12" sm="7"><v-text-field v-model="form.name" label="Name" :error-messages="errors.name" /></v-col>
                <v-col cols="12" sm="6"><SuggestField field="brand" v-model="form.brand" label="Brand" :error-messages="errors.brand" /></v-col>
                <v-col cols="12" sm="6"><SuggestField field="category" v-model="form.category" label="Category" :error-messages="errors.category" /></v-col>
                <v-col cols="12"><v-textarea v-model="form.description" label="Description" :error-messages="errors.description" /></v-col>
            </v-row>
            <v-switch v-model="form.is_active" label="Active" hide-details />
        </FormDialog>

        <SkuDialog v-model="skuDialog" :product="skuProduct" :sku="skuEditing" :units="units" @saved="load" />
    </div>
</template>
