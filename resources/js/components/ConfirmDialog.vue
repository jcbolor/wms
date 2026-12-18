<script setup>
import { confirmState, settle } from '../composables/useConfirm';
</script>

<template>
    <v-dialog :model-value="confirmState.open" max-width="440" @update:model-value="settle(false)">
        <v-card :title="confirmState.title">
            <v-card-text class="text-medium-emphasis">{{ confirmState.text }}</v-card-text>
            <v-card-actions class="px-4 pb-4">
                <v-spacer />
                <v-btn variant="text" @click="settle(false)">{{ confirmState.cancelText }}</v-btn>
                <v-btn :color="confirmState.color" variant="flat" @click="settle(true)">
                    {{ confirmState.confirmText }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
