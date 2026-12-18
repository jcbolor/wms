<script setup>
import { ref } from 'vue';
import { mdiArrowLeft, mdiEmailOutline } from '@mdi/js';
import GuestShell from '../components/auth/GuestShell.vue';
import http from '../plugins/http';
import { errorMessage, validationErrors } from '../lib/errors';

const email = ref('');
const errors = ref({});
const message = ref('');
const sent = ref('');
const loading = ref(false);

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await http.get('/sanctum/csrf-cookie');
        sent.value = (await http.post('/forgot-password', { email: email.value })).data.message;
    } catch (error) {
        errors.value = validationErrors(error);
        message.value = Object.keys(errors.value).length ? '' : errorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <GuestShell title="Forgot your password?" subtitle="Enter your email and we'll send you a link to choose a new one.">
        <v-alert v-if="sent" type="success" variant="tonal" class="mb-6">{{ sent }}</v-alert>
        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-6">{{ message }}</v-alert>

        <v-form v-if="!sent" @submit.prevent="submit">
            <v-text-field
                v-model="email"
                label="Email"
                type="email"
                autocomplete="username"
                autofocus
                :prepend-inner-icon="mdiEmailOutline"
                :error-messages="errors.email"
            />
            <v-btn type="submit" color="primary" size="x-large" block class="mt-4" :loading="loading">Send reset link</v-btn>
        </v-form>

        <v-btn :to="{ name: 'login' }" variant="text" :prepend-icon="mdiArrowLeft" class="mt-4 px-0">Back to sign in</v-btn>
    </GuestShell>
</template>
