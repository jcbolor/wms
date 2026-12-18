<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', remember: false });
const errors = ref({});
const message = ref('');
const loading = ref(false);

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await auth.signIn(form);
        await router.replace(route.query.redirect ?? { name: 'dashboard' });
    } catch (error) {
        if (error.response?.status === 422) {
            errors.value = error.response.data.errors ?? {};
        } else {
            message.value = 'Could not sign in. Check your connection and try again.';
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <v-main class="d-flex align-center justify-center">
        <v-card width="100%" max-width="400" class="ma-4 pa-2" elevation="2">
            <v-card-title class="text-h5">WarePro</v-card-title>
            <v-card-subtitle>Sign in to continue</v-card-subtitle>

            <v-card-text>
                <v-alert v-if="message" type="error" variant="tonal" class="mb-4">{{ message }}</v-alert>

                <v-form @submit.prevent="submit">
                    <v-text-field
                        v-model="form.email"
                        label="Email"
                        type="email"
                        autocomplete="username"
                        autofocus
                        :error-messages="errors.email"
                    />
                    <v-text-field
                        v-model="form.password"
                        label="Password"
                        type="password"
                        autocomplete="current-password"
                        :error-messages="errors.password"
                    />
                    <v-checkbox v-model="form.remember" label="Keep me signed in on this device" density="compact" hide-details />
                    <v-btn type="submit" color="primary" size="large" block class="mt-4" :loading="loading">
                        Sign in
                    </v-btn>
                </v-form>
            </v-card-text>
        </v-card>
    </v-main>
</template>
