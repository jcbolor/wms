<script setup>
import { mdiAlertCircleOutline, mdiCheckCircleOutline } from '@mdi/js';
import { useNotifyStore } from '../stores/notify';

const notify = useNotifyStore();
</script>

<template>
    <v-snackbar v-model="notify.show" :color="notify.color" location="bottom right" timeout="4000" rounded="lg">
        <div class="d-flex align-center ga-3">
            <v-icon :icon="notify.color === 'error' ? mdiAlertCircleOutline : mdiCheckCircleOutline" />
            {{ notify.message }}
        </div>
    </v-snackbar>
</template>
