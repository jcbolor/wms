<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiArrowLeft, mdiEmailOutline, mdiEye, mdiEyeOff, mdiLockOutline } from '@mdi/js';
import GuestShell from '../components/auth/GuestShell.vue';
import http from '../plugins/http';
import { errorMessage, validationErrors } from '../lib/errors';

const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', password_confirmation: '' });
const errors = ref({});
const message = ref('');
const loading = ref(false);
const showPassword = ref(false);

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await http.get('/sanctum/csrf-cookie');
        await http.post('/reset-password', { ...form, token: route.params.token });
        await router.replace({ name: 'login', query: { reset: 1 } });
    } catch (error) {
        errors.value = validationErrors(error);
        message.value = Object.keys(errors.value).length ? '' : errorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <GuestShell title="Choose a new password" subtitle="Enter the email the link was sent to, then your new password.">
        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-6">{{ message }}</v-alert>

        <v-form @submit.prevent="submit">
            <v-text-field
                v-model="form.email"
                label="Email"
                type="email"
                autocomplete="username"
                autofocus
                :prepend-inner-icon="mdiEmailOutline"
                :error-messages="errors.email"
                class="mb-2"
            />
            <v-text-field
                v-model="form.password"
                label="New password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="new-password"
                hint="At least 8 characters."
                :prepend-inner-icon="mdiLockOutline"
                :append-inner-icon="showPassword ? mdiEyeOff : mdiEye"
                :error-messages="errors.password"
                class="mb-2"
                @click:append-inner="showPassword = !showPassword"
            />
            <v-text-field
                v-model="form.password_confirmation"
                label="Repeat new password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="new-password"
                :prepend-inner-icon="mdiLockOutline"
            />
            <v-btn type="submit" color="primary" size="x-large" block class="mt-4" :loading="loading">Save new password</v-btn>
        </v-form>

        <v-btn :to="{ name: 'forgot-password' }" variant="text" :prepend-icon="mdiArrowLeft" class="mt-4 px-0">Send a new link</v-btn>
    </GuestShell>
</template>
