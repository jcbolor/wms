<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRegisterSW } from 'virtual:pwa-register/vue';

const { needRefresh, updateServiceWorker } = useRegisterSW({
    // Check for a new version every hour while the app stays open on a handheld.
    onRegisteredSW(url, registration) {
        if (registration) {
            setInterval(() => registration.update(), 60 * 60 * 1000);
        }
    },
});

const online = ref(navigator.onLine);
const setOnline = () => (online.value = true);
const setOffline = () => (online.value = false);

onMounted(() => {
    window.addEventListener('online', setOnline);
    window.addEventListener('offline', setOffline);
});

onBeforeUnmount(() => {
    window.removeEventListener('online', setOnline);
    window.removeEventListener('offline', setOffline);
});
</script>

<template>
    <v-snackbar :model-value="needRefresh" timeout="-1" location="bottom">
        A new version of WarePro is available.
        <template #actions>
            <v-btn color="primary" variant="text" @click="updateServiceWorker()">Reload</v-btn>
            <v-btn variant="text" @click="needRefresh = false">Later</v-btn>
        </template>
    </v-snackbar>

    <v-snackbar :model-value="!online" timeout="-1" location="top" color="warning">
        You are offline. Changes cannot be saved until the connection is back.
    </v-snackbar>
</template>
