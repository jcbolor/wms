<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiArrowLeft, mdiCancel, mdiCheckDecagramOutline, mdiPackageVariant, mdiPackageVariantClosed, mdiPrinterOutline, mdiTruckFastOutline } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import ApprovalCard from '../../components/ApprovalCard.vue';
import FormDialog from '../../components/FormDialog.vue';
import ScanField from '../../components/ScanField.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage } from '../../lib/errors';
import { formatDate, formatDateTime, formatDecimal, newKey } from '../../lib/format';
import { stockRequestStatusColor } from '../../lib/statuses';
import SuggestField from '../../components/SuggestField.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const notify = useNotifyStore();

const request = ref(null);
const saving = ref(false);

async function load() {
    request.value = (await http.get(`/api/stock-requests/${route.params.id}`)).data.data;
}

async function call(method, url, body, message) {
    saving.value = true;
    try {
        const { data } = await http[method](url, body);
        request.value = data.data;
        if (message) {
            notify.success(message);
        }
        return true;
    } catch (error) {
        notify.error(errorMessage(error));
        return false;
    } finally {
        saving.value = false;
    }
}

const steps = computed(() => {
    const r = request.value;
    return [
        { title: 'Requested', when: r?.created_at },
        // A backorder was approved on its original request, so it counts as approved from the start.
        { title: 'Approved', when: r?.approval?.status === 'approved' ? (r.approval.decided_at ?? r.allocated_at) : (r?.backorder_of ? r.created_at : r?.allocated_at) },
        { title: 'Picked', when: r?.picked_at },
        { title: 'Packed', when: r?.packed_at },
        { title: 'Dispatched', when: r?.dispatched_at },
        { title: 'Delivered', when: r?.delivered_at },
    ];
});

const picks = computed(() => (request.value?.lines ?? []).flatMap((line) => line.picks.map((pick) => ({ ...pick, line }))).sort((a, b) => (a.location?.code ?? '').localeCompare(b.location?.code ?? '')));
const toPack = computed(() => (request.value?.lines ?? []).map((line) => ({ line, remaining: Number(line.picked_quantity) - Number(line.packed_quantity) })).filter((row) => row.remaining > 0));

// Pick
const pickOpen = ref(false);
const pick = ref(null);
const pickBin = ref(null);
const pickSku = ref(null);
const pickQuantity = ref('');
const pickShort = ref(false);
let pickKey = newKey();

function startPick(item) {
    pick.value = item;
    pickBin.value = null;
    pickSku.value = null;
    pickQuantity.value = formatDecimal(item.quantity);
    pickShort.value = false;
    pickKey = newKey();
    pickOpen.value = true;
}

async function confirmPick() {
    const ok = await call('post', `/api/stock-requests/${request.value.id}/pick`, {
        pick_id: pick.value.id,
        scanned_location_id: pickBin.value?.id,
        scanned_sku_id: pickSku.value?.id,
        quantity: pickQuantity.value,
        short: pickShort.value,
        idempotency_key: pickKey,
    }, `Picked ${formatDecimal(pickQuantity.value)} × ${pick.value.line.sku.code}.`);
    if (ok) {
        pickOpen.value = false;
    }
}

// Pack
const packOpen = ref(false);
const packQuantities = reactive({});

function startPack() {
    for (const row of toPack.value) {
        packQuantities[row.line.sku.id] = row.remaining;
    }
    packOpen.value = true;
}

async function confirmPack() {
    const items = toPack.value.map((row) => ({ sku_id: row.line.sku.id, quantity: packQuantities[row.line.sku.id] })).filter((item) => Number(item.quantity) > 0);
    if (await call('post', `/api/stock-requests/${request.value.id}/packages`, { items }, 'Package sealed.')) {
        packOpen.value = false;
    }
}

async function unpack(pkg) {
    if (await confirm({ title: `Open ${pkg.package_no}?`, text: 'Its items go back to "to pack".', confirmText: 'Open package' })) {
        await call('delete', `/api/packages/${pkg.id}`);
    }
}

// Verify
const verifyOpen = ref(false);
const verifying = ref(null);
const verifyCounts = reactive({});

function startVerify(pkg) {
    verifying.value = pkg;
    for (const line of request.value.lines) {
        verifyCounts[line.sku.id] = '';
    }
    verifyOpen.value = true;
}

function onVerifyScan(result) {
    if (result.type === 'sku' && result.sku.id in verifyCounts) {
        verifyCounts[result.sku.id] = String((Number(verifyCounts[result.sku.id]) || 0) + Number(result.factor));
    }
}

async function confirmVerify() {
    const counts = Object.fromEntries(Object.entries(verifyCounts).filter(([, value]) => value !== '' && Number(value) > 0));
    if (await call('post', `/api/packages/${verifying.value.id}/verify`, { counts }, `${verifying.value.package_no} verified.`)) {
        verifyOpen.value = false;
    }
}

// Dispatch
const dispatchForm = reactive({ driver_name: '', vehicle_plate: '', helper_name: '' });

async function release() {
    if (await confirm({ title: 'Release this dispatch?', text: 'The packed stock leaves the warehouse and the store can confirm delivery.', confirmText: 'Release dispatch' })) {
        await call('post', `/api/stock-requests/${request.value.id}/dispatch`, dispatchForm, 'Dispatched.');
    }
}

// Receive
const receiveOpen = ref(false);
const receiving = ref(null);
const received = reactive({});
const receiveNote = ref('');

function startReceive(pkg) {
    receiving.value = pkg;
    for (const item of pkg.items) {
        received[item.id] = formatDecimal(item.quantity);
    }
    receiveNote.value = '';
    receiveOpen.value = true;
}

async function confirmReceive() {
    if (await call('post', `/api/packages/${receiving.value.id}/receive`, { received, note: receiveNote.value || null }, `${receiving.value.package_no} confirmed.`)) {
        receiveOpen.value = false;
    }
}

async function cancelRequest() {
    if (await confirm({ title: `Cancel ${request.value.request_no}?`, text: 'Allocated stock is released.', confirmText: 'Cancel request', color: 'error' })) {
        try {
            await http.post(`/api/stock-requests/${request.value.id}/cancel`);
            await load();
        } catch (error) {
            notify.error(errorMessage(error));
        }
    }
}

/** Names typed by users go into the label's HTML, so they are escaped. */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
}

function printLabel(pkg) {
    const label = window.open('', '_blank', 'width=420,height=320');
    label.document.write(`<html><head><title>${escapeHtml(pkg.package_no)}</title><style>body{font-family:system-ui,sans-serif;margin:16px}h1{font-size:34px;margin:0 0 8px;letter-spacing:2px}p{margin:4px 0;font-size:14px}</style></head><body>
        <h1>${escapeHtml(pkg.package_no)}</h1><p><strong>${escapeHtml(request.value.store.name)}</strong></p><p>${escapeHtml(request.value.store.address)}</p>
        <p>Request ${escapeHtml(request.value.request_no)} · ${pkg.items.length} item lines</p></body></html>`);
    label.document.close();
    label.print();
}

onMounted(load);
// Following a link to a backorder reuses this page; load the new request.
watch(() => route.params.id, (id) => id && load());
</script>

<template>
    <div v-if="request">
        <v-btn variant="text" :prepend-icon="mdiArrowLeft" class="mb-2 px-0" @click="router.push({ name: 'stock-requests' })">Stock requests</v-btn>
        <PageHeader :title="request.request_no" :subtitle="`${request.store?.name} · from ${request.warehouse?.name}${request.needed_by ? ` · needed by ${formatDate(request.needed_by)}` : ''}`">
            <template #actions>
                <v-chip :color="stockRequestStatusColor[request.status]" variant="tonal">{{ request.status_label }}</v-chip>
                <v-btn v-if="['pending_approval', 'backordered', 'allocated'].includes(request.status) && auth.can('stock_requests.create')" variant="text" color="error" :prepend-icon="mdiCancel" @click="cancelRequest">Cancel</v-btn>
            </template>
        </PageHeader>

        <v-alert v-if="request.backorder_of" type="info" variant="tonal" density="compact" class="mb-4">
            Backorder for what <router-link :to="{ name: 'stock-request', params: { id: request.backorder_of.id } }" class="font-weight-bold">{{ request.backorder_of.request_no }}</router-link> could not ship. Already approved there.
        </v-alert>
        <v-alert v-if="request.status === 'backordered'" type="warning" variant="tonal" density="compact" class="mb-4">
            Waiting for stock. It is allocated automatically as soon as stock is put away in a bin.
        </v-alert>
        <v-alert v-for="backorder in request.backorders" :key="backorder.id" type="info" variant="tonal" density="compact" class="mb-4">
            What could not ship was carried to <router-link :to="{ name: 'stock-request', params: { id: backorder.id } }" class="font-weight-bold">{{ backorder.request_no }}</router-link> ({{ backorder.status_label.toLowerCase() }}).
        </v-alert>

        <v-card class="mb-4 pa-4">
            <div class="d-flex flex-wrap ga-6">
                <div v-for="(step, index) in steps" :key="step.title" class="d-flex align-center ga-3">
                    <v-avatar :color="step.when ? 'primary' : 'grey-lighten-2'" size="28" class="text-body-small font-weight-bold">{{ index + 1 }}</v-avatar>
                    <div>
                        <div class="font-weight-medium" :class="step.when ? 'text-primary' : 'text-medium-emphasis'">{{ step.title }}</div>
                        <div v-if="step.when" class="text-body-small text-medium-emphasis">{{ formatDateTime(step.when) }}</div>
                    </div>
                </div>
            </div>
        </v-card>

        <v-row>
            <v-col cols="12" lg="8">
                <v-card class="mb-4">
                    <v-card-item><v-card-title class="text-title-medium font-weight-bold text-primary">Items</v-card-title></v-card-item>
                    <v-table density="comfortable">
                        <thead><tr><th>SKU</th><th class="text-end">Requested</th><th class="text-end">Allocated</th><th class="text-end">Picked</th><th class="text-end">Packed</th></tr></thead>
                        <tbody>
                            <tr v-for="line in request.lines" :key="line.id">
                                <td><div class="text-mono">{{ line.sku.code }}</div><div class="text-body-small text-medium-emphasis">{{ line.sku.description }}</div></td>
                                <td class="text-end">{{ formatDecimal(line.quantity) }}</td>
                                <td class="text-end" :class="request.allocated_at && Number(line.allocated_quantity) < Number(line.quantity) ? 'text-warning font-weight-bold' : ''">
                                    {{ request.allocated_at ? formatDecimal(line.allocated_quantity) : '—' }}
                                    <div v-if="request.allocated_at && Number(line.allocated_quantity) < Number(line.quantity)" class="text-body-small">short {{ formatDecimal(Number(line.quantity) - Number(line.allocated_quantity)) }}</div>
                                </td>
                                <td class="text-end">{{ formatDecimal(line.picked_quantity) }}</td>
                                <td class="text-end">{{ formatDecimal(line.packed_quantity) }}</td>
                            </tr>
                        </tbody>
                    </v-table>
                </v-card>

                <v-card v-if="['allocated', 'picking'].includes(request.status) || picks.some((p) => p.done)" class="mb-4">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">Pick list</v-card-title>
                        <v-card-subtitle>In bin order. Scan the bin and the item for each pick.</v-card-subtitle>
                    </v-card-item>
                    <v-list density="comfortable" class="py-0">
                        <v-list-item v-for="item in picks" :key="item.id" :class="item.done ? 'text-medium-emphasis' : ''">
                            <template #prepend>
                                <v-chip class="text-mono mr-3" :color="item.done ? 'success' : 'primary'" variant="tonal" size="small">{{ item.location?.code }}</v-chip>
                            </template>
                            <v-list-item-title><span class="text-mono">{{ item.line.sku.code }}</span> × {{ formatDecimal(item.quantity) }}</v-list-item-title>
                            <v-list-item-subtitle>{{ item.line.sku.description }}<template v-if="item.lot_no"> · lot {{ item.lot_no }}</template></v-list-item-subtitle>
                            <template #append>
                                <v-chip v-if="item.done" color="success" size="small" variant="tonal">Picked</v-chip>
                                <v-btn v-else-if="auth.can('picking.perform')" color="primary" size="small" @click="startPick(item)">Pick</v-btn>
                            </template>
                        </v-list-item>
                    </v-list>
                </v-card>

                <v-card v-if="request.status === 'picked' || request.packages.length" class="mb-4">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">Packages</v-card-title>
                        <v-card-subtitle v-if="toPack.length">{{ toPack.length }} item{{ toPack.length === 1 ? '' : 's' }} still to pack</v-card-subtitle>
                        <template #append>
                            <v-btn v-if="request.status === 'picked' && toPack.length && auth.can('packing.perform')" color="primary" :prepend-icon="mdiPackageVariantClosed" @click="startPack">Pack a box</v-btn>
                        </template>
                    </v-card-item>
                    <v-list density="comfortable" class="py-0">
                        <v-list-item v-for="pkg in request.packages" :key="pkg.id">
                            <template #prepend><v-icon :icon="mdiPackageVariant" color="primary" class="mr-3" /></template>
                            <v-list-item-title class="text-mono font-weight-medium">{{ pkg.package_no }}</v-list-item-title>
                            <v-list-item-subtitle>
                                <template v-for="(item, index) in pkg.items" :key="item.id">{{ index ? ', ' : '' }}{{ item.sku.code }} × {{ formatDecimal(item.quantity) }}<span v-if="item.received_quantity !== null && Number(item.received_quantity) !== Number(item.quantity)" class="text-warning font-weight-bold"> ({{ formatDecimal(item.received_quantity) }} received)</span></template>
                                <span v-if="pkg.verified_by"> · verified by {{ pkg.verified_by.name }}</span>
                                <span v-if="pkg.receive_note"> · “{{ pkg.receive_note }}”</span>
                            </v-list-item-subtitle>
                            <template #append>
                                <div class="d-flex align-center ga-2">
                                    <v-chip size="small" variant="tonal" :color="pkg.status === 'sealed' ? 'warning' : 'success'">{{ pkg.status_label }}</v-chip>
                                    <v-btn :icon="mdiPrinterOutline" size="small" variant="text" title="Print label" @click="printLabel(pkg)" />
                                    <v-btn v-if="pkg.status === 'sealed' && auth.can('packing.verify') && pkg.packed_by?.id !== auth.user?.id" size="small" color="primary" @click="startVerify(pkg)">Verify</v-btn>
                                    <v-btn v-if="pkg.status === 'sealed' && auth.can('packing.perform')" size="small" variant="text" @click="unpack(pkg)">Open</v-btn>
                                    <v-btn v-if="pkg.status === 'dispatched' && auth.can('deliveries.confirm')" size="small" color="primary" @click="startReceive(pkg)">Confirm receipt</v-btn>
                                </div>
                            </template>
                        </v-list-item>
                    </v-list>
                </v-card>

                <v-card v-if="request.status === 'packed' && auth.can('dispatch.perform')" class="mb-4">
                    <v-card-item><v-card-title class="text-title-medium font-weight-bold text-primary">Dispatch</v-card-title></v-card-item>
                    <v-card-text>
                        <v-row dense>
                            <v-col cols="12" sm="4"><SuggestField field="driver" v-model="dispatchForm.driver_name" label="Driver" /></v-col>
                            <v-col cols="12" sm="4"><SuggestField field="vehicle_plate" v-model="dispatchForm.vehicle_plate" label="Vehicle plate" /></v-col>
                            <v-col cols="12" sm="4"><SuggestField field="helper" v-model="dispatchForm.helper_name" label="Helper (optional)" /></v-col>
                        </v-row>
                    </v-card-text>
                    <v-card-actions class="px-4 pb-4"><v-spacer /><v-btn color="primary" variant="flat" :prepend-icon="mdiTruckFastOutline" :loading="saving" @click="release">Release dispatch</v-btn></v-card-actions>
                </v-card>

                <v-card v-if="request.dispatch" class="mb-4">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">{{ request.dispatch.dispatch_no }}</v-card-title>
                        <v-card-subtitle>Released {{ formatDateTime(request.dispatch.dispatched_at) }} by {{ request.dispatch.dispatched_by?.name }}</v-card-subtitle>
                    </v-card-item>
                    <v-card-text>Driver {{ request.dispatch.driver_name }} · {{ request.dispatch.vehicle_plate }}<template v-if="request.dispatch.helper_name"> · helper {{ request.dispatch.helper_name }}</template></v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" lg="4">
                <ApprovalCard v-if="request.approval" :approval="request.approval" />
            </v-col>
        </v-row>

        <FormDialog v-model="pickOpen" :title="`Pick from ${pick?.location?.code ?? ''}`" :subtitle="pick ? `${pick.line.sku.code} · ${pick.line.sku.description}` : ''" :saving="saving" submit-text="Confirm pick" @submit="confirmPick">
            <ScanField :warehouse-id="request.warehouse?.id" expect="location" label="1. Scan the bin" autofocus @scanned="(r) => (pickBin = r.location)" />
            <v-alert v-if="pickBin" :type="pickBin.id === pick.location.id ? 'success' : 'error'" variant="tonal" density="compact" class="mb-3">
                {{ pickBin.id === pick.location.id ? `Bin ${pickBin.code} confirmed` : `Wrong bin: go to ${pick.location.code}` }}
            </v-alert>
            <ScanField :warehouse-id="request.warehouse?.id" expect="sku" label="2. Scan the item" @scanned="(r) => (pickSku = r.sku)" />
            <v-alert v-if="pickSku" :type="pickSku.id === pick.line.sku.id ? 'success' : 'error'" variant="tonal" density="compact" class="mb-3">
                {{ pickSku.id === pick.line.sku.id ? `${pickSku.code} confirmed` : `Wrong item: pick ${pick.line.sku.code}` }}
            </v-alert>
            <v-text-field v-model="pickQuantity" label="Quantity picked" type="number" min="0" :hint="`Asked for ${formatDecimal(pick?.quantity)}`" persistent-hint />
            <v-checkbox v-model="pickShort" label="That's all there is (short pick)" hide-details />
        </FormDialog>

        <FormDialog v-model="packOpen" title="Pack a box" subtitle="How many of each item go in this box." :saving="saving" submit-text="Seal package" @submit="confirmPack">
            <v-row v-for="row in toPack" :key="row.line.id" dense align="center">
                <v-col cols="8"><div class="text-mono">{{ row.line.sku.code }}</div><div class="text-body-small text-medium-emphasis">{{ formatDecimal(row.remaining) }} to pack</div></v-col>
                <v-col cols="4"><v-text-field v-model="packQuantities[row.line.sku.id]" type="number" min="0" density="compact" hide-details /></v-col>
            </v-row>
        </FormDialog>

        <FormDialog v-model="verifyOpen" :title="`Verify ${verifying?.package_no ?? ''}`" subtitle="Count what is in the box without looking at the packing list." :saving="saving" submit-text="Confirm counts" @submit="confirmVerify">
            <ScanField :warehouse-id="request.warehouse?.id" expect="sku" label="Scan each item to count it" autofocus @scanned="onVerifyScan" />
            <v-row v-for="line in request.lines" :key="line.id" dense align="center">
                <v-col cols="8"><span class="text-mono">{{ line.sku.code }}</span></v-col>
                <v-col cols="4"><v-text-field v-model="verifyCounts[line.sku.id]" type="number" min="0" density="compact" hide-details placeholder="0" /></v-col>
            </v-row>
        </FormDialog>

        <FormDialog v-model="receiveOpen" :title="`Confirm ${receiving?.package_no ?? ''}`" subtitle="Enter what actually arrived. Note any damage or difference." :saving="saving" submit-text="Confirm receipt" @submit="confirmReceive">
            <v-row v-for="item in receiving?.items ?? []" :key="item.id" dense align="center">
                <v-col cols="8"><span class="text-mono">{{ item.sku.code }}</span> <span class="text-body-small text-medium-emphasis">sent {{ formatDecimal(item.quantity) }}</span></v-col>
                <v-col cols="4"><v-text-field v-model="received[item.id]" type="number" min="0" density="compact" hide-details /></v-col>
            </v-row>
            <v-text-field v-model="receiveNote" label="Note (optional)" class="mt-3" :prepend-inner-icon="mdiCheckDecagramOutline" />
        </FormDialog>
    </div>
</template>
