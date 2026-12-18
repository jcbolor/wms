<script setup>
import { mdiWarehouse } from '@mdi/js';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();
</script>

<template>
    <v-empty-state
        :icon="mdiWarehouse"
        :headline="`Welcome, ${auth.user?.name}`"
        title="Nothing here yet"
        text="Warehouse screens will appear here as they are built."
    />
</template>
