<script setup>
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '../../components/PageHeader.vue';
import SimpleListEditor from '../../components/SimpleListEditor.vue';
import http from '../../plugins/http';
import { useNotifyStore } from '../../stores/notify';
import { useFieldErrors } from '../../composables/useFieldErrors';
import { errorMessage, validationErrors } from '../../lib/errors';

const notify = useNotifyStore();
const tab = ref('general');
const settings = reactive({ allocation_strategy: 'fifo', over_receipt_tolerance_percent: 0, require_receiving_check: true, require_pack_verification: true, create_backorders: true, duplicate_reference_days: 30, email_notifications: true, notification_history_days: 90, document_prefixes: {} });
const errors = useFieldErrors(settings);
const saving = ref(false);

const prefixLabels = {
    receipt: 'Receipts', transfer: 'Transfers', adjustment: 'Adjustments', count: 'Cycle counts',
    stock_request: 'Stock requests', package: 'Packages', dispatch: 'Dispatches', return: 'Returns',
};

async function save() {
    saving.value = true;
    try {
        const { data } = await http.put('/api/settings', settings);
        Object.assign(settings, data.data);
        notify.success('Settings saved.');
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

onMounted(async () => Object.assign(settings, (await http.get('/api/settings')).data.data));
</script>

<template>
    <div>
        <PageHeader title="Settings" subtitle="How this company's warehouse works. Changes apply to new work, not to documents already in progress." />

        <v-card>
            <v-tabs v-model="tab" color="primary" class="px-4">
                <v-tab value="general">Operations</v-tab>
                <v-tab value="units">Units of measure</v-tab>
                <v-tab value="stores">Stores</v-tab>
                <v-tab value="suppliers">Suppliers</v-tab>
                <v-tab value="reasons">Adjustment reasons</v-tab>
            </v-tabs>
            <v-divider />

            <v-tabs-window v-model="tab">
                <v-tabs-window-item value="general" class="pa-6">
                    <v-row>
                        <v-col cols="12" md="6">
                            <div class="text-title-small font-weight-bold text-primary mb-3">Picking and receiving</div>
                            <v-select
                                v-model="settings.allocation_strategy"
                                :items="[{ value: 'fifo', title: 'Oldest stock first (FIFO)' }, { value: 'fefo', title: 'Earliest expiry first (FEFO)' }]"
                                label="Which stock to pick first"
                                :error-messages="errors.allocation_strategy"
                            />
                            <v-text-field
                                v-model.number="settings.over_receipt_tolerance_percent"
                                label="Over-receipt tolerance"
                                suffix="%"
                                type="number"
                                hint="Receiving more than expected by more than this needs approval."
                                persistent-hint
                                :error-messages="errors.over_receipt_tolerance_percent"
                                class="mb-4"
                            />
                            <v-text-field
                                v-model.number="settings.duplicate_reference_days"
                                label="Ask about a repeated delivery reference within"
                                suffix="days"
                                type="number"
                                hint="A new receipt with the same supplier and reference as one in this period asks “Same delivery?”. 0 turns it off."
                                persistent-hint
                                :error-messages="errors.duplicate_reference_days"
                                class="mb-4"
                            />
                            <v-switch v-model="settings.require_receiving_check" label="A second person recounts every receipt" hide-details />
                            <v-switch v-model="settings.require_pack_verification" label="A second person verifies packed contents" hide-details />
                            <v-switch v-model="settings.create_backorders" label="Carry what a request could not ship to a backorder" hide-details />
                            <v-switch v-model="settings.email_notifications" label="Email the escalation role when an approval is overdue" hide-details />
                            <v-text-field
                                v-model.number="settings.notification_history_days"
                                label="Keep notifications for"
                                suffix="days"
                                type="number"
                                hint="How long alerts stay on each person's Notifications page."
                                persistent-hint
                                :error-messages="errors.notification_history_days"
                                class="mt-4"
                            />
                        </v-col>
                        <v-col cols="12" md="6">
                            <div class="text-title-small font-weight-bold text-primary mb-3">Document numbers</div>
                            <v-row dense>
                                <v-col v-for="(label, type) in prefixLabels" :key="type" cols="6">
                                    <v-text-field
                                        v-model="settings.document_prefixes[type]"
                                        :label="label"
                                        density="compact"
                                        :suffix="'-000001'"
                                        :error-messages="errors[`document_prefixes.${type}`]"
                                    />
                                </v-col>
                            </v-row>
                        </v-col>
                    </v-row>
                    <div class="d-flex mt-4">
                        <v-spacer />
                        <v-btn color="primary" :loading="saving" @click="save">Save settings</v-btn>
                    </div>
                </v-tabs-window-item>

                <v-tabs-window-item value="units" class="pa-6">
                    <SimpleListEditor endpoint="/api/units" noun="unit" :fields="[{ key: 'code', label: 'Code' }, { key: 'name', label: 'Name' }]" />
                </v-tabs-window-item>

                <v-tabs-window-item value="stores" class="pa-6">
                    <SimpleListEditor
                        endpoint="/api/stores"
                        noun="store"
                        :fields="[
                            { key: 'code', label: 'Code' },
                            { key: 'name', label: 'Name' },
                            { key: 'address', label: 'Address', column: false },
                            { key: 'contact_name', label: 'Contact person' },
                            { key: 'contact_phone', label: 'Contact phone', column: false },
                            { key: 'is_active', label: 'Active', type: 'switch' },
                        ]"
                    />
                </v-tabs-window-item>

                <v-tabs-window-item value="suppliers" class="pa-6">
                    <SimpleListEditor
                        endpoint="/api/suppliers"
                        noun="supplier"
                        :fields="[
                            { key: 'code', label: 'Code' },
                            { key: 'name', label: 'Name' },
                            { key: 'contact_name', label: 'Contact person' },
                            { key: 'contact_phone', label: 'Contact phone', column: false },
                            { key: 'contact_email', label: 'Contact email', column: false },
                            { key: 'is_active', label: 'Active', type: 'switch' },
                        ]"
                    />
                </v-tabs-window-item>

                <v-tabs-window-item value="reasons" class="pa-6">
                    <SimpleListEditor
                        endpoint="/api/adjustment-reasons"
                        noun="reason"
                        :fields="[{ key: 'code', label: 'Code' }, { key: 'name', label: 'Reason' }, { key: 'is_active', label: 'Active', type: 'switch' }]"
                    />
                </v-tabs-window-item>
            </v-tabs-window>
        </v-card>
    </div>
</template>
