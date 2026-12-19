<script setup>
import { mdiExportVariant } from '@mdi/js';

/**
 * iPhone and iPad install apps only from Safari's Share menu, so they get these steps instead of a prompt.
 */
const open = defineModel({ type: Boolean, default: false });
</script>

<template>
    <v-dialog v-model="open" max-width="420">
        <v-card rounded="lg">
            <v-card-item>
                <v-card-title class="text-title-large font-weight-bold text-primary">Install on iPhone or iPad</v-card-title>
                <v-card-subtitle>Safari installs apps from its Share menu.</v-card-subtitle>
            </v-card-item>
            <v-card-text>
                <ol class="pl-5 text-body-large" style="line-height: 2">
                    <li>Tap the <strong>Share</strong> button <v-icon :icon="mdiExportVariant" size="18" /> in Safari.</li>
                    <li>Choose <strong>Add to Home Screen</strong>.</li>
                    <li>Tap <strong>Add</strong>. WarePro appears on your home screen.</li>
                </ol>
                <p class="text-body-medium text-medium-emphasis mt-2 mb-0">Open WarePro from the home screen to get notifications on this device.</p>
            </v-card-text>
            <v-card-actions class="px-4 pb-4"><v-spacer /><v-btn color="primary" variant="flat" @click="open = false">Got it</v-btn></v-card-actions>
        </v-card>
    </v-dialog>
</template>
