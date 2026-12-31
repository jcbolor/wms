<script setup>
import { reactive } from 'vue';
import { mdiCheckCircleOutline, mdiDownload, mdiFileExcelOutline, mdiUpload } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import http from '../../plugins/http';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage } from '../../lib/errors';

const notify = useNotifyStore();

const types = [
    { key: 'skus', title: 'Products & SKUs', text: 'Products, their SKUs, base unit and one pack level with barcodes. Existing codes are updated.' },
    { key: 'locations', title: 'Bins and locations', text: 'Bins for warehouses that already exist. Existing codes are updated.' },
    { key: 'opening_balances', title: 'Opening balances', text: 'Starting stock per bin, from your opening blind count. Posted to the stock ledger as one transaction.' },
];

const state = reactive(Object.fromEntries(types.map((type) => [type.key, { file: null, result: null, busy: false }])));

async function download(type) {
    const response = await http.get(`/api/imports/${type}/template`, { responseType: 'blob' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(response.data);
    link.download = `warepro-${type}-template.xlsx`;
    link.click();
    URL.revokeObjectURL(link.href);
}

async function send(type, commit) {
    const entry = state[type];
    const file = Array.isArray(entry.file) ? entry.file[0] : entry.file;
    if (!file) {
        return;
    }

    entry.busy = true;
    const body = new FormData();
    body.append('file', file);
    body.append('commit', commit ? '1' : '0');

    try {
        const { data } = await http.post(`/api/imports/${type}`, body);
        entry.result = data.data;
        if (data.data.committed) {
            notify.success(`${data.data.rows} rows imported.`);
        }
    } catch (error) {
        entry.result = null;
        notify.error(errorMessage(error));
    } finally {
        entry.busy = false;
    }
}
</script>

<template>
    <div>
        <PageHeader title="Import from Excel" subtitle="Download a template, fill it in, then check the file. Nothing is saved until every row passes." />

        <v-row>
            <v-col v-for="type in types" :key="type.key" cols="12" lg="4">
                <v-card class="h-100 d-flex flex-column">
                    <v-card-item class="pa-5">
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" rounded="lg"><v-icon :icon="mdiFileExcelOutline" /></v-avatar>
                        </template>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">{{ type.title }}</v-card-title>
                    </v-card-item>
                    <v-card-text class="flex-grow-1">
                        <p class="text-body-medium text-medium-emphasis mb-4">{{ type.text }}</p>
                        <v-btn variant="text" color="primary" :prepend-icon="mdiDownload" class="mb-3 px-0" @click="download(type.key)">Download template</v-btn>
                        <v-file-input
                            v-model="state[type.key].file"
                            accept=".xlsx,.csv"
                            label="Filled-in file"
                            density="comfortable"
                            :prepend-icon="null"
                            :prepend-inner-icon="mdiUpload"
                            @update:model-value="state[type.key].result = null"
                        />

                        <template v-if="state[type.key].result">
                            <v-alert
                                v-if="state[type.key].result.committed"
                                type="success"
                                variant="tonal"
                                density="compact"
                                :icon="mdiCheckCircleOutline"
                            >
                                Imported {{ state[type.key].result.rows }} rows.
                            </v-alert>
                            <v-alert v-else-if="!state[type.key].result.errors.length" type="info" variant="tonal" density="compact">
                                All {{ state[type.key].result.rows }} rows passed. Import them when ready.
                            </v-alert>
                            <template v-else>
                                <v-alert type="error" variant="tonal" density="compact" class="mb-2">
                                    {{ state[type.key].result.errors.length }} of {{ state[type.key].result.rows }} rows need fixing.
                                </v-alert>
                                <v-table density="compact" style="max-height: 260px; overflow-y: auto">
                                    <thead><tr><th style="width: 70px">Row</th><th>Problem</th></tr></thead>
                                    <tbody>
                                        <tr v-for="error in state[type.key].result.errors" :key="error.row">
                                            <td class="text-mono">{{ error.row }}</td>
                                            <td class="text-body-medium">{{ error.messages.join(' ') }}</td>
                                        </tr>
                                    </tbody>
                                </v-table>
                            </template>
                        </template>
                    </v-card-text>
                    <v-card-actions class="px-5 pb-5">
                        <v-btn variant="tonal" color="primary" :disabled="!state[type.key].file" :loading="state[type.key].busy" @click="send(type.key, false)">Check file</v-btn>
                        <v-spacer />
                        <v-btn
                            color="primary"
                            :variant="!state[type.key].result || state[type.key].result.errors.length > 0 || state[type.key].result.committed ? 'tonal' : 'flat'"
                            :disabled="!state[type.key].result || state[type.key].result.errors.length > 0 || state[type.key].result.committed"
                            :loading="state[type.key].busy"
                            @click="send(type.key, true)"
                        >
                            Import
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>
