<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    mdiCheckDecagramOutline,
    mdiEmailOutline,
    mdiEye,
    mdiEyeOff,
    mdiHistory,
    mdiLockOutline,
    mdiPackageVariantClosed,
    mdiWarehouse,
} from '@mdi/js';
import { useAuthStore } from '../stores/auth';
import { errorMessage, validationErrors } from '../lib/errors';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', remember: false });
const errors = ref({});
const message = ref('');
const loading = ref(false);
const showPassword = ref(false);

const highlights = [
    { icon: mdiPackageVariantClosed, title: 'Bin-level stock control', text: 'Every receipt, move, pick and count is recorded where it happened.' },
    { icon: mdiCheckDecagramOutline, title: 'Approvals with separation of duties', text: 'Nobody approves their own request.' },
    { icon: mdiHistory, title: 'A permanent audit trail', text: 'Each change and sign-in is kept and cannot be edited.' },
];

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';

    try {
        await auth.signIn(form);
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
    <v-main class="bg-surface">
        <v-row no-gutters class="fill-height" style="min-height: 100vh">
            <v-col cols="12" md="6" lg="5" class="d-none d-md-flex bg-brand pa-12 flex-column">
                <div class="d-flex align-center ga-3">
                    <v-avatar color="highlight" rounded="lg" size="44">
                        <v-icon :icon="mdiWarehouse" color="on-highlight" />
                    </v-avatar>
                    <span class="text-title-large font-weight-bold">WarePro</span>
                </div>

                <div class="my-auto" style="max-width: 440px">
                    <h1 class="text-headline-medium font-weight-bold mb-4">Warehouse control you can audit.</h1>
                    <p class="text-body-large mb-10" style="opacity: 0.8">
                        For brand owners and distributors who supply their own stores.
                    </p>

                    <div v-for="item in highlights" :key="item.title" class="d-flex ga-4 mb-6">
                        <v-avatar color="highlight" variant="tonal" rounded="lg" size="40">
                            <v-icon :icon="item.icon" />
                        </v-avatar>
                        <div>
                            <div class="text-title-medium font-weight-bold">{{ item.title }}</div>
                            <div class="text-body-medium" style="opacity: 0.75">{{ item.text }}</div>
                        </div>
                    </div>
                </div>
            </v-col>

            <v-col cols="12" md="6" lg="7" class="d-flex align-center justify-center pa-6">
                <div style="width: 100%; max-width: 400px">
                    <div class="d-flex d-md-none align-center ga-3 mb-10">
                        <v-avatar color="highlight" rounded="lg" size="40">
                            <v-icon :icon="mdiWarehouse" color="on-highlight" />
                        </v-avatar>
                        <span class="text-title-large font-weight-bold text-primary">WarePro</span>
                    </div>

                    <h2 class="text-headline-small font-weight-bold text-primary">Sign in</h2>
                    <p class="text-body-medium text-medium-emphasis mt-1 mb-8">Use the email your administrator gave you.</p>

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
                        <v-checkbox v-model="form.remember" label="Keep me signed in on this device" density="compact" hide-details />
                        <v-btn type="submit" color="primary" size="x-large" block class="mt-6" :loading="loading">
                            Sign in
                        </v-btn>
                    </v-form>
                </div>
            </v-col>
        </v-row>
    </v-main>
</template>
