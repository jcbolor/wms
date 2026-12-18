<script setup>
import AppSnackbar from './components/AppSnackbar.vue';
import ConfirmDialog from './components/ConfirmDialog.vue';
import UpdatePrompt from './components/UpdatePrompt.vue';
</script>

<template>
    <v-app>
        <router-view />
        <AppSnackbar />
        <ConfirmDialog />
        <UpdatePrompt />
    </v-app>
</template>
