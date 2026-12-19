<script setup>
import { onMounted, ref } from 'vue';
import { mdiBellRingOutline } from '@mdi/js';
import { pushFailure, usePushNotifications } from '../../composables/usePushNotifications';
import { useNotifyStore } from '../../stores/notify';

/**
 * Offers notifications right after sign-in, and the first time the installed app is opened.
 * Browsers only show their permission prompt after a tap, so this asks first and "Turn on"
 * brings up the browser's prompt.
 */
const push = usePushNotifications();
const notify = useNotifyStore();
const open = ref(false);

onMounted(async () => {
    open.value = await push.shouldOffer();
});

async function turnOn() {
    open.value = false;
    try {
        if (await push.turnOn()) {
            notify.success('Notifications are on. You will be told here when work is waiting for you.');
        } else {
            notify.error('Notifications were not allowed. You can turn them on later from the menu under your name.');
        }
    } catch (error) {
        notify.error(`Could not turn on notifications: ${pushFailure(error)}`);
    }
}
</script>

<template>
    <v-dialog v-model="open" max-width="420">
        <v-card rounded="lg">
            <v-card-item>
                <template #prepend>
                    <v-avatar color="highlight" rounded="lg"><v-icon :icon="mdiBellRingOutline" color="on-highlight" /></v-avatar>
                </template>
                <v-card-title class="text-title-large font-weight-bold text-primary">Get notified on this device?</v-card-title>
            </v-card-item>
            <v-card-text class="text-body-large">
                WarePro can tell you the moment something is waiting for you: an approval, a delivery to count,
                a request to pick. It works even when the app is closed.
            </v-card-text>
            <v-card-actions class="px-4 pb-4">
                <v-spacer />
                <v-btn variant="text" @click="open = false">Not now</v-btn>
                <v-btn color="primary" variant="flat" :loading="push.busy.value" @click="turnOn">Turn on</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
