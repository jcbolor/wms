<script setup>
import { onMounted, reactive, ref } from 'vue';
import { mdiDeleteOutline, mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import ApprovalCard from '../../components/ApprovalCard.vue';
import SkuPicker from '../../components/SkuPicker.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { useWarehouses } from '../../composables/useWarehouses';
import { useForm } from '../../composables/useForm';
import { errorMessage } from '../../lib/errors';
import { formatDecimal, timeAgo } from '../../lib/format';
import SuggestField from '../../components/SuggestField.vue';

const auth = useAuthStore();
const notify = useNotifyStore();
const { warehouses, warehouseId } = useWarehouses();

const returns = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);
const stores = ref([]);
const statusColor = { awaiting_disposition: 'warning', pending_approval: 'warning', completed: 'success' };

const headers = [
    { title: 'Return', key: 'return_no', sortable: false },
    { title: 'Store', key: 'store', sortable: false },
    { title: 'Lines', key: 'lines_count', sortable: false, width: 80 },
    { title: 'Status', key: 'status', sortable: false, width: 220 },
    { title: 'Received', key: 'received_at', sortable: false, width: 170 },
    { title: '', key: 'actions', sortable: false, align: 'end', width: 120 },
];

const dispositions = [
    { value: 'restock', title: 'Restock' },
    { value: 'damaged', title: 'Keep as damaged' },
    { value: 'write_off', title: 'Write off' },
];

async function load() {
    loading.value = true;
    try {
        const { data } = await http.get('/api/returns', { params: { page: page.value, per_page: itemsPerPage.value } });
        returns.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

// Receive
const { form, errors, open, saving, edit, submit } = useForm({ warehouse_id: null, store_id: null, notes: '', lines: [] });

function openReceive() {
    edit();
    form.warehouse_id = warehouseId.value;
    form.lines = [{ sku_id: null, quantity: '', condition_note: '' }];
}

async function receive() {
    const saved = await submit({ create: '/api/returns', success: (item) => `${item.return_no} received into quarantine.` });
    if (saved) {
        await load();
    }
}

// Decide
const decideOpen = ref(false);
const deciding = ref(null);
const choices = reactive({});
const decidingSaving = ref(false);

async function openDecide(item) {
    deciding.value = (await http.get(`/api/returns/${item.id}`)).data.data;
    for (const line of deciding.value.lines) {
        choices[line.id] = line.disposition ?? 'restock';
    }
    decideOpen.value = true;
}

async function decide() {
    decidingSaving.value = true;
    try {
        const { data } = await http.post(`/api/returns/${deciding.value.id}/disposition`, { dispositions: { ...choices } });
        notify.success(data.data.status === 'completed' ? 'Disposition done.' : 'Sent to the Warehouse Manager for approval.');
        decideOpen.value = false;
        await load();
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        decidingSaving.value = false;
    }
}

onMounted(async () => {
    stores.value = (await http.get('/api/stores')).data.data;
});
</script>

<template>
    <div>
        <PageHeader title="Returns" subtitle="Goods sent back by stores go into quarantine until the Warehouse Manager decides what happens to them.">
            <template #actions>
                <v-btn v-if="auth.can('returns.receive')" color="primary" :prepend-icon="mdiPlus" @click="openReceive">Receive return</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <v-data-table-server v-model:page="page" v-model:items-per-page="itemsPerPage" :headers="headers" :items="returns" :items-length="total" :loading="loading" mobile-breakpoint="sm" @update:options="load">
                <template #[`item.return_no`]="{ item }"><span class="text-mono font-weight-medium">{{ item.return_no }}</span></template>
                <template #[`item.store`]="{ item }">{{ item.store?.name }}</template>
                <template #[`item.status`]="{ item }"><v-chip :color="statusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip></template>
                <template #[`item.received_at`]="{ item }">{{ timeAgo(item.received_at) }}<div class="text-body-small text-medium-emphasis">{{ item.received_by?.name }}</div></template>
                <template #[`item.actions`]="{ item }">
                    <v-btn v-if="item.status === 'awaiting_disposition' && auth.can('returns.receive')" size="small" color="primary" @click="openDecide(item)">Decide</v-btn>
                    <v-btn v-else size="small" variant="text" @click="openDecide(item)">View</v-btn>
                </template>
                <template #no-data><v-empty-state title="No returns" class="py-10" /></template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" title="Receive a return" subtitle="Everything received goes into quarantine on the dock." :saving="saving" submit-text="Receive into quarantine" width="720" @submit="receive">
            <v-row dense>
                <v-col cols="12" sm="6"><v-select v-model="form.store_id" :items="stores" item-value="id" :item-title="(s) => `${s.code} · ${s.name}`" label="From store" :error-messages="errors.store_id" /></v-col>
                <v-col cols="12" sm="6"><v-select v-model="form.warehouse_id" :items="warehouses" item-value="id" :item-title="(w) => `${w.code} · ${w.name}`" label="Into warehouse" :error-messages="errors.warehouse_id" /></v-col>
            </v-row>
            <div class="d-flex align-center mb-2">
                <span class="text-title-small font-weight-bold text-primary">Items</span>
                <v-spacer />
                <v-btn size="small" variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="form.lines.push({ sku_id: null, quantity: '', condition_note: '' })">Add item</v-btn>
            </div>
            <v-row v-for="(line, index) in form.lines" :key="index" dense align="center">
                <v-col cols="12" sm="5"><SkuPicker v-model="line.sku_id" density="compact" :error-messages="errors[`lines.${index}.sku_id`]" /></v-col>
                <v-col cols="4" sm="2"><v-text-field v-model="line.quantity" label="Qty" type="number" min="0" density="compact" :error-messages="errors[`lines.${index}.quantity`]" /></v-col>
                <v-col cols="6" sm="4"><SuggestField field="return_condition" v-model="line.condition_note" label="Condition" density="compact" /></v-col>
                <v-col cols="2" sm="1"><v-btn :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="form.lines.length === 1" @click="form.lines.splice(index, 1)" /></v-col>
            </v-row>
            <v-textarea v-model="form.notes" label="Notes (optional)" class="mt-2" />
        </FormDialog>

        <FormDialog
            v-model="decideOpen"
            :title="deciding?.return_no ?? ''"
            :subtitle="deciding ? `From ${deciding.store?.name}` : ''"
            :saving="decidingSaving"
            :submit-text="deciding?.status === 'awaiting_disposition' ? 'Send for approval' : 'Close'"
            width="720"
            @submit="deciding?.status === 'awaiting_disposition' ? decide() : (decideOpen = false)"
        >
            <v-table v-if="deciding" density="comfortable" class="mb-4">
                <thead><tr><th>SKU</th><th class="text-end">Qty</th><th>Condition</th><th style="width: 200px">What happens</th></tr></thead>
                <tbody>
                    <tr v-for="line in deciding.lines" :key="line.id">
                        <td><div class="text-mono">{{ line.sku.code }}</div><div class="text-body-small text-medium-emphasis">{{ line.sku.description }}</div></td>
                        <td class="text-end">{{ formatDecimal(line.quantity) }}</td>
                        <td>{{ line.condition_note || '—' }}</td>
                        <td>
                            <v-select v-if="deciding.status === 'awaiting_disposition'" v-model="choices[line.id]" :items="dispositions" density="compact" hide-details />
                            <span v-else>{{ line.disposition_label }}</span>
                        </td>
                    </tr>
                </tbody>
            </v-table>
            <ApprovalCard v-if="deciding?.approval" :approval="deciding.approval" />
        </FormDialog>
    </div>
</template>
