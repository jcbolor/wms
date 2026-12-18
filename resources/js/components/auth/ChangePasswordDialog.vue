<script setup>
import { reactive, ref, watch } from 'vue';
import FormDialog from '../FormDialog.vue';
import http from '../../plugins/http';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage, validationErrors } from '../../lib/errors';

const open = defineModel({ type: Boolean });
const notify = useNotifyStore();

const blank = { current_password: '', password: '', password_confirmation: '' };
const form = reactive({ ...blank });
const errors = ref({});
const saving = ref(false);

watch(open, (isOpen) => {
    if (isOpen) {
        Object.assign(form, blank);
        errors.value = {};
    }
});

async function save() {
    saving.value = true;
    errors.value = {};

    try {
        await http.put('/api/user/password', form);
        notify.success('Your password has been changed.');
        open.value = false;
    } catch (error) {
        errors.value = validationErrors(error);
        if (!Object.keys(errors.value).length) {
            notify.error(errorMessage(error));
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <FormDialog v-model="open" title="Change password" subtitle="You stay signed in on this device." submit-text="Change password" :saving="saving" width="440" @submit="save">
        <v-text-field v-model="form.current_password" label="Current password" type="password" autocomplete="current-password" :error-messages="errors.current_password" class="mb-2" />
        <v-text-field v-model="form.password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters." :error-messages="errors.password" class="mb-2" />
        <v-text-field v-model="form.password_confirmation" label="Repeat new password" type="password" autocomplete="new-password" />
    </FormDialog>
</template>
