<script setup>
import { mdiCheckDecagramOutline, mdiHistory, mdiPackageVariantClosed, mdiWarehouse } from '@mdi/js';
import InstallAppButton from '../pwa/InstallAppButton.vue';

/**
 * The signed-out screens: the brand panel on wide screens, the form beside it.
 */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});

const highlights = [
    { icon: mdiPackageVariantClosed, title: 'Bin-level stock control', text: 'Every receipt, move, pick and count is recorded where it happened.' },
    { icon: mdiCheckDecagramOutline, title: 'Approvals with separation of duties', text: 'Nobody approves their own request.' },
    { icon: mdiHistory, title: 'A permanent audit trail', text: 'Each change and sign-in is kept and cannot be edited.' },
];
</script>

<template>
    <v-main class="bg-surface">
        <!-- dvh: the visible height, which shrinks while a phone's address bar shows; vh is the fallback. -->
        <v-row no-gutters class="fill-height" style="min-height: 100vh; min-height: 100dvh">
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

                    <h2 class="text-headline-small font-weight-bold text-primary">{{ title }}</h2>
                    <p v-if="subtitle" class="text-body-medium text-medium-emphasis mt-1 mb-8">{{ subtitle }}</p>

                    <slot />

                    <InstallAppButton class="mt-8" />
                </div>
            </v-col>
        </v-row>
    </v-main>
</template>
