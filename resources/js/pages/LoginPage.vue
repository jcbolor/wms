<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { mdiEmailOutline, mdiEye, mdiEyeOff, mdiLockOutline } from '@mdi/js';
import GuestShell from '../components/auth/GuestShell.vue';
import { useAuthStore } from '../stores/auth';
import { offerPushAfterSignIn } from '../composables/usePushNotifications';
import { errorMessage, validationErrors } from '../lib/errors';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', remember: false });
const errors = ref({});
const message = ref('');
const loading = ref(false);
const showPassword = ref(false);

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await auth.signIn(form);
        offerPushAfterSignIn();
        await router.replace(route.query.redirect ?? { name: 'dashboard' });
    } catch (error) {
        errors.value = validationErrors(error);
        message.value = Object.keys(errors.value).length ? '' : errorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <GuestShell title="Sign in" subtitle="Use the email your administrator gave you.">
        <v-alert v-if="route.query.reset" type="success" variant="tonal" density="compact" class="mb-6">Your password has been changed. Sign in with the new one.</v-alert>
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
                label="Password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                :prepend-inner-icon="mdiLockOutline"
                :append-inner-icon="showPassword ? mdiEyeOff : mdiEye"
                :error-messages="errors.password"
                @click:append-inner="showPassword = !showPassword"
            />
            <div class="d-flex flex-wrap align-center justify-space-between ga-2">
                <v-checkbox v-model="form.remember" label="Keep me signed in on this device" density="compact" hide-details />
                <router-link :to="{ name: 'forgot-password' }" class="text-body-medium text-primary">Forgot password?</router-link>
            </div>
            <v-btn type="submit" color="primary" size="x-large" block class="mt-6" :loading="loading">
                Sign in
            </v-btn>
        </v-form>
    </GuestShell>
</template>
