<script setup>
import { onMounted, ref } from 'vue';
import { mdiPencilOutline, mdiPlus } from '@mdi/js';
import FormDialog from './FormDialog.vue';
import http from '../plugins/http';
import { useForm } from '../composables/useForm';

/**
 * A short list of lookup records (units, stores, reasons) with add and edit.
 * Each field: { key, label, type: 'text' | 'switch', default, column }.
 */
const props = defineProps({
    endpoint: { type: String, required: true },
    noun: { type: String, required: true },
    fields: { type: Array, required: true },
    editable: { type: Boolean, default: true },
});

const items = ref([]);
const loading = ref(true);
const defaults = Object.fromEntries(props.fields.map((field) => [field.key, field.default ?? (field.type === 'switch' ? true : '')]));
const { form, errors, open, saving, editing, edit, submit } = useForm(defaults);

const headers = [
    ...props.fields.filter((field) => field.column !== false).map((field) => ({ title: field.label, key: field.key })),
    ...(props.editable ? [{ title: '', key: 'actions', align: 'end', sortable: false, width: 64 }] : []),
];

async function load() {
    loading.value = true;
    items.value = (await http.get(props.endpoint)).data.data;
    loading.value = false;
}

async function save() {
    const saved = await submit({
        create: props.endpoint,
        update: (record) => `${props.endpoint}/${record.id}`,
        success: (record) => `${record.name ?? record.code} was saved.`,
    });
    if (saved) {
        await load();
    }
}

onMounted(load);
</script>

<template>
    <div>
        <div class="d-flex align-center mb-3">
            <v-spacer />
            <v-btn v-if="editable" color="primary" variant="tonal" :prepend-icon="mdiPlus" @click="edit()">Add {{ noun }}</v-btn>
        </div>
        <v-data-table :headers="headers" :items="items" :loading="loading" density="comfortable" hover items-per-page="-1" hide-default-footer>
            <template v-for="field in fields.filter((f) => f.type === 'switch')" :key="field.key" #[`item.${field.key}`]="{ item }">
                <v-chip :color="item[field.key] ? 'success' : 'default'" size="small" variant="tonal">{{ item[field.key] ? 'Yes' : 'No' }}</v-chip>
            </template>
            <template #[`item.actions`]="{ item }">
                <v-btn :icon="mdiPencilOutline" variant="text" size="small" @click="edit(item)" />
            </template>
            <template #no-data>
                <div class="py-6 text-medium-emphasis">No {{ noun }}s yet.</div>
            </template>
        </v-data-table>

        <FormDialog v-model="open" :title="editing ? `Edit ${noun}` : `Add ${noun}`" :saving="saving" @submit="save">
            <template v-for="field in fields" :key="field.key">
                <v-switch v-if="field.type === 'switch'" v-model="form[field.key]" :label="field.label" hide-details class="mb-2" />
                <v-text-field v-else v-model="form[field.key]" :label="field.label" :error-messages="errors[field.key]" />
            </template>
        </FormDialog>
    </div>
</template>
