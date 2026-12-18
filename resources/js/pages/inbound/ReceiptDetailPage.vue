<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiArrowLeft, mdiCancel, mdiCheckAll, mdiClipboardCheckOutline, mdiTrayArrowDown } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import ApprovalCard from '../../components/ApprovalCard.vue';
import ScanField from '../../components/ScanField.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDateTime, formatDecimal } from '../../lib/format';
import { receiptStatusColor } from '../../lib/statuses';
import SuggestField from '../../components/SuggestField.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const notify = useNotifyStore();

const receipt = ref(null);
const counts = reactive({});
const errors = ref({});
const saving = ref(false);

const checkRequired = computed(() => auth.user?.settings?.require_receiving_check ?? true);
const isReceiver = computed(() => receipt.value?.received_by?.id === auth.user?.id);
const mode = computed(() => {
    if (!receipt.value) {
        return null;
    }
    if (receipt.value.status === 'draft' && auth.can('receiving.perform')) {
        return 'count';
    }
    if (receipt.value.status === 'counted' && auth.can('receiving.check') && !isReceiver.value) {
        return 'check';
    }
    return 'view';
});
const quantityField = computed(() => (mode.value === 'check' ? 'checked_quantity' : 'received_quantity'));
const showRejects = computed(() => mode.value === 'check' || (mode.value === 'count' && !checkRequired.value));

const steps = computed(() => {
    const r = receipt.value;
    return [
        { title: 'Created', done: true, when: r?.created_at },
        { title: 'Counted', done: !!r?.received_at, when: r?.received_at, who: r?.received_by?.name },
        ...(checkRequired.value || r?.checked_at ? [{ title: 'Checked', done: !!r?.checked_at, when: r?.checked_at, who: r?.checked_by?.name }] : []),
        { title: 'Posted to stock', done: r?.status === 'completed', when: r?.completed_at },
    ];
});

async function load() {
    receipt.value = (await http.get(`/api/receipts/${route.params.id}`)).data.data;
    for (const line of receipt.value.lines) {
        counts[line.id] = { quantity: '', rejected_quantity: '', reject_reason: '' };
    }
}

function onScan(result) {
    if (result.type !== 'sku') {
        return;
    }
    const line = receipt.value.lines.find((item) => item.sku_id === result.sku.id);
    if (!line) {
        notify.error(`${result.sku.code} is not on this receipt.`);
        return;
    }
    const step = Number(result.factor) / Number(line.factor);
    counts[line.id].quantity = String((Number(counts[line.id].quantity) || 0) + step);
}

async function submit() {
    saving.value = true;
    errors.value = {};
    const lines = Object.fromEntries(Object.entries(counts).map(([id, count]) => [id, {
        [quantityField.value]: count.quantity === '' ? null : count.quantity,
        ...(showRejects.value && count.rejected_quantity !== '' ? { rejected_quantity: count.rejected_quantity, reject_reason: count.reject_reason } : {}),
    }]));

    try {
        const { data } = await http.post(`/api/receipts/${receipt.value.id}/${mode.value}`, { lines });
        receipt.value = data.data;
        notify.success({
            completed: 'Posted to stock. The goods are on the receiving dock, ready for put-away.',
            counted: 'Count saved. A second person now checks it.',
            discrepancy: 'The counts need approval before posting.',
        }[data.data.status] ?? 'Saved.');
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

async function cancel() {
    if (await confirm({ title: `Cancel ${receipt.value.receipt_no}?`, text: 'The receipt is kept for the record but nothing will be posted.', confirmText: 'Cancel receipt', color: 'error' })) {
        try {
            await http.post(`/api/receipts/${receipt.value.id}/cancel`);
            await load();
        } catch (error) {
            notify.error(errorMessage(error));
        }
    }
}

onMounted(load);
</script>

<template>
    <div v-if="receipt">
        <v-btn variant="text" :prepend-icon="mdiArrowLeft" class="mb-2 px-0" @click="router.push({ name: 'receipts' })">Receiving</v-btn>
        <PageHeader :title="receipt.receipt_no" :subtitle="[receipt.warehouse?.name, receipt.reference && `Ref ${receipt.reference}`, receipt.supplier_name].filter(Boolean).join(' · ')">
            <template #actions>
                <v-chip :color="receiptStatusColor[receipt.status]" variant="tonal">{{ receipt.status_label }}</v-chip>
                <v-btn v-if="['draft', 'counted'].includes(receipt.status) && auth.can('receiving.perform')" variant="text" color="error" :prepend-icon="mdiCancel" @click="cancel">Cancel</v-btn>
                <v-btn v-if="receipt.status === 'completed' && auth.can('putaway.perform')" color="primary" :prepend-icon="mdiTrayArrowDown" :to="{ name: 'putaway' }">Put away</v-btn>
            </template>
        </PageHeader>

        <v-card class="mb-4 pa-4">
            <div class="d-flex flex-wrap ga-6">
                <div v-for="(step, index) in steps" :key="step.title" class="d-flex align-center ga-3">
                    <v-avatar :color="step.done ? 'primary' : 'grey-lighten-2'" size="28" class="text-body-small font-weight-bold">{{ index + 1 }}</v-avatar>
                    <div>
                        <div class="font-weight-medium" :class="step.done ? 'text-primary' : 'text-medium-emphasis'">{{ step.title }}</div>
                        <div v-if="step.done && step.when" class="text-body-small text-medium-emphasis">{{ formatDateTime(step.when) }}<template v-if="step.who"> · {{ step.who }}</template></div>
                    </div>
                </div>
            </div>
        </v-card>

        <v-row>
            <v-col cols="12" :lg="receipt.approval ? 8 : 12">
                <v-card>
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">
                            {{ mode === 'count' ? 'Count the delivery' : mode === 'check' ? 'Independent check' : 'Lines' }}
                        </v-card-title>
                        <v-card-subtitle v-if="mode === 'check'" style="white-space: normal">
                            Count without looking at the first count. Record anything you reject; it goes to quarantine.
                        </v-card-subtitle>
                        <v-card-subtitle v-else-if="receipt.status === 'counted'" style="white-space: normal">
                            Waiting for someone other than {{ receipt.received_by?.name }} to check the count.
                        </v-card-subtitle>
                    </v-card-item>

                    <div v-if="mode !== 'view'" class="px-4">
                        <ScanField :warehouse-id="receipt.warehouse?.id" expect="sku" label="Scan an item to add one to its count" @scanned="onScan" />
                    </div>

                    <v-table density="comfortable">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>Unit</th>
                                <th class="text-end">Expected</th>
                                <th v-if="mode === 'view'" class="text-end">Received</th>
                                <th v-if="mode === 'view' && (receipt.checked_at || receipt.status !== 'completed')" class="text-end">Checked</th>
                                <th v-if="mode === 'view'" class="text-end">Rejected</th>
                                <th v-if="mode !== 'view'" style="width: 140px">{{ mode === 'check' ? 'Checked' : 'Received' }}</th>
                                <th v-if="showRejects" style="width: 130px">Rejected</th>
                                <th v-if="showRejects">Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in receipt.lines" :key="line.id">
                                <td>
                                    <div class="font-weight-medium text-mono">{{ line.sku_code }}</div>
                                    <div class="text-body-small text-medium-emphasis">{{ line.sku_description }}<template v-if="line.lot_no"> · lot {{ line.lot_no }}</template></div>
                                </td>
                                <td>{{ line.unit }}</td>
                                <td class="text-end">{{ formatDecimal(line.expected_quantity) || '—' }}</td>
                                <template v-if="mode === 'view'">
                                    <td class="text-end">{{ line.received_quantity === null ? (receipt.status === 'counted' ? 'hidden' : '—') : formatDecimal(line.received_quantity) }}</td>
                                    <td v-if="receipt.checked_at || receipt.status !== 'completed'" class="text-end" :class="line.checked_quantity !== null && line.received_quantity !== null && Number(line.checked_quantity) !== Number(line.received_quantity) ? 'text-warning font-weight-bold' : ''">
                                        {{ formatDecimal(line.checked_quantity) || '—' }}
                                    </td>
                                    <td class="text-end">{{ formatDecimal(line.rejected_quantity) || '—' }}<div v-if="line.reject_reason" class="text-body-small text-medium-emphasis">{{ line.reject_reason }}</div></td>
                                </template>
                                <template v-else>
                                    <td><v-text-field v-model="counts[line.id].quantity" type="number" min="0" density="compact" hide-details="auto" :error-messages="errors[`lines.${line.id}.${quantityField}`]" /></td>
                                    <td v-if="showRejects"><v-text-field v-model="counts[line.id].rejected_quantity" type="number" min="0" density="compact" hide-details="auto" :error-messages="errors[`lines.${line.id}.rejected_quantity`]" /></td>
                                    <td v-if="showRejects"><SuggestField field="reject_reason" v-model="counts[line.id].reject_reason" density="compact" hide-details="auto" placeholder="e.g. cracked lens" :error-messages="errors[`lines.${line.id}.reject_reason`]" /></td>
                                </template>
                            </tr>
                        </tbody>
                    </v-table>

                    <v-card-actions v-if="mode !== 'view'" class="pa-4">
                        <v-alert v-if="errors.receipt || errors.lines" type="error" variant="tonal" density="compact" class="flex-grow-1 mr-4">{{ (errors.receipt || errors.lines)[0] }}</v-alert>
                        <v-spacer />
                        <v-btn color="primary" variant="flat" size="large" :loading="saving" :prepend-icon="mode === 'check' ? mdiCheckAll : mdiClipboardCheckOutline" @click="submit">
                            {{ mode === 'check' ? 'Submit check' : 'Submit count' }}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
            <v-col v-if="receipt.approval" cols="12" lg="4">
                <ApprovalCard :approval="receipt.approval" />
            </v-col>
        </v-row>
    </div>
</template>
