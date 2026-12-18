<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiArrowLeft, mdiCancel, mdiClipboardCheckOutline, mdiPlus } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import ApprovalCard from '../../components/ApprovalCard.vue';
import FormDialog from '../../components/FormDialog.vue';
import ScanField from '../../components/ScanField.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage } from '../../lib/errors';
import { formatDecimal } from '../../lib/format';
import { countStatusColor } from '../../lib/statuses';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const notify = useNotifyStore();

const count = ref(null);
const quantities = reactive({});
const saving = ref(false);

const mode = computed(() => {
    if (!count.value || !auth.can('counts.perform')) {
        return 'view';
    }
    if (count.value.status === 'open') {
        return 'count';
    }
    if (count.value.status === 'recount' && count.value.counted_by?.id !== auth.user?.id) {
        return 'recount';
    }
    return 'view';
});
const showSystem = computed(() => count.value?.lines.some((line) => line.system_quantity !== null));

const byBin = computed(() => {
    const groups = new Map();
    for (const line of count.value?.lines ?? []) {
        groups.set(line.location.code, [...(groups.get(line.location.code) ?? []), line]);
    }
    return [...groups].map(([code, lines]) => ({ code, lines }));
});

function editable(line) {
    return mode.value === 'count' || (mode.value === 'recount' && line.needs_recount);
}

async function load() {
    count.value = (await http.get(`/api/cycle-counts/${route.params.id}`)).data.data;
    for (const line of count.value.lines) {
        quantities[line.id] ??= '';
    }
}

async function submit() {
    const lines = Object.fromEntries(count.value.lines.filter(editable).map((line) => [line.id, quantities[line.id]]));
    if (Object.values(lines).some((value) => value === '' || value === null)) {
        notify.error(mode.value === 'count' ? 'Count every line, entering 0 for an empty bin.' : 'Recount every highlighted line.');
        return;
    }

    saving.value = true;
    try {
        const { data } = await http.post(`/api/cycle-counts/${count.value.id}/${mode.value}`, { lines });
        count.value = data.data;
        notify.success({ posted: 'Count closed.', recount: 'Some lines differ: someone else now recounts them.', pending_approval: 'The differences were sent for approval.' }[data.data.status] ?? 'Saved.');
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

// Found stock
const foundOpen = ref(false);
const foundBin = ref(null);
const foundSku = ref(null);

async function addFound() {
    try {
        const { data } = await http.post(`/api/cycle-counts/${count.value.id}/lines`, { location_id: foundBin.value, sku_id: foundSku.value?.id });
        count.value = data.data;
        for (const line of count.value.lines) {
            quantities[line.id] ??= '';
        }
        foundOpen.value = false;
    } catch (error) {
        notify.error(errorMessage(error));
    }
}

async function cancel() {
    if (await confirm({ title: `Cancel ${count.value.count_no}?`, text: 'Nothing will be posted.', confirmText: 'Cancel count', color: 'error' })) {
        await http.post(`/api/cycle-counts/${count.value.id}/cancel`);
        await load();
    }
}

onMounted(load);
</script>

<template>
    <div v-if="count">
        <v-btn variant="text" :prepend-icon="mdiArrowLeft" class="mb-2 px-0" @click="router.push({ name: 'cycle-counts' })">Cycle counts</v-btn>
        <PageHeader :title="count.count_no" :subtitle="[count.warehouse?.name, count.note].filter(Boolean).join(' · ')">
            <template #actions>
                <v-chip :color="countStatusColor[count.status]" variant="tonal">{{ count.status_label }}</v-chip>
                <v-btn v-if="['open', 'recount'].includes(count.status) && auth.can('counts.manage')" variant="text" color="error" :prepend-icon="mdiCancel" @click="cancel">Cancel</v-btn>
            </template>
        </PageHeader>

        <v-alert v-if="count.status === 'recount' && mode !== 'recount'" type="info" variant="tonal" class="mb-4">
            Some lines differ from the system. Someone other than {{ count.counted_by?.name }} must recount them.
        </v-alert>

        <v-row>
            <v-col cols="12" :lg="count.approval ? 8 : 12">
                <v-card>
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">
                            {{ mode === 'count' ? 'Count each bin' : mode === 'recount' ? 'Recount the highlighted lines' : 'Lines' }}
                        </v-card-title>
                        <v-card-subtitle v-if="mode !== 'view'" style="white-space: normal">Count what is physically there. Enter 0 for anything missing.</v-card-subtitle>
                        <template #append>
                            <v-btn v-if="mode === 'count'" variant="tonal" color="primary" size="small" :prepend-icon="mdiPlus" @click="foundOpen = true; foundBin = null; foundSku = null">Found something else</v-btn>
                        </template>
                    </v-card-item>

                    <v-table density="comfortable">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th class="text-end">Count</th>
                                <th v-if="count.recounted_at || count.status === 'recount'" class="text-end">Recount</th>
                                <th v-if="showSystem" class="text-end">System</th>
                                <th v-if="showSystem" class="text-end">Difference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="group in byBin" :key="group.code">
                                <tr class="bg-surface-variant"><td :colspan="5" class="text-mono font-weight-bold">{{ group.code }}</td></tr>
                                <tr v-for="line in group.lines" :key="line.id" :style="line.needs_recount ? 'background: rgba(168, 98, 0, 0.07)' : ''">
                                    <td>
                                        <div class="text-mono">{{ line.sku.code }}</div>
                                        <div class="text-body-small text-medium-emphasis">{{ line.sku.description }}<template v-if="line.lot_no"> · lot {{ line.lot_no }}</template></div>
                                    </td>
                                    <td class="text-end" style="width: 150px">
                                        <v-text-field v-if="mode === 'count'" v-model="quantities[line.id]" type="number" min="0" density="compact" hide-details :suffix="line.sku.unit" />
                                        <span v-else>{{ formatDecimal(line.counted_quantity) || '—' }}</span>
                                    </td>
                                    <td v-if="count.recounted_at || count.status === 'recount'" class="text-end" style="width: 150px">
                                        <v-text-field v-if="mode === 'recount' && line.needs_recount" v-model="quantities[line.id]" type="number" min="0" density="compact" hide-details :suffix="line.sku.unit" />
                                        <v-chip v-else-if="line.needs_recount" size="x-small" color="warning" variant="tonal">To recount</v-chip>
                                        <span v-else>{{ formatDecimal(line.recount_quantity) || '—' }}</span>
                                    </td>
                                    <td v-if="showSystem" class="text-end">{{ formatDecimal(line.system_quantity) || '—' }}</td>
                                    <td v-if="showSystem" class="text-end font-weight-bold" :class="Number(line.variance) < 0 ? 'text-error' : Number(line.variance) > 0 ? 'text-success' : ''">
                                        {{ line.variance === null ? '—' : (Number(line.variance) > 0 ? '+' : '') + formatDecimal(line.variance) }}
                                    </td>
                                </tr>
                            </template>
                            <tr v-if="!count.lines.length"><td colspan="5" class="text-medium-emphasis py-6">These bins hold no available stock. Use “Found something else” if you find any.</td></tr>
                        </tbody>
                    </v-table>

                    <v-card-actions v-if="mode !== 'view'" class="pa-4">
                        <v-spacer />
                        <v-btn color="primary" variant="flat" size="large" :loading="saving" :prepend-icon="mdiClipboardCheckOutline" @click="submit">
                            {{ mode === 'count' ? 'Submit count' : 'Submit recount' }}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
            <v-col v-if="count.approval" cols="12" lg="4"><ApprovalCard :approval="count.approval" /></v-col>
        </v-row>

        <FormDialog v-model="foundOpen" title="Found something else" subtitle="Add a SKU you found in one of these bins." submit-text="Add line" @submit="addFound">
            <v-select v-model="foundBin" :items="[...new Map(count.lines.map((l) => [l.location.id, l.location])).values()]" item-value="id" item-title="code" label="Bin" />
            <ScanField :warehouse-id="count.warehouse?.id" expect="sku" label="Scan the item" @scanned="(r) => (foundSku = r.sku)" />
            <v-alert v-if="foundSku" type="info" variant="tonal" density="compact">{{ foundSku.code }} · {{ foundSku.description }}</v-alert>
        </FormDialog>
    </div>
</template>
