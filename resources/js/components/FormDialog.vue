<script setup>
import { useDisplay } from 'vuetify';
import { mdiClose } from '@mdi/js';
import { useFormWindow } from '../composables/useFormWindow';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    saving: { type: Boolean, default: false },
    submitText: { type: String, default: 'Save' },
    width: { type: [Number, String], default: 560 },
});
const open = defineModel({ type: Boolean });
const emit = defineEmits(['submit']);
const { xs } = useDisplay();
const formId = `form-${Math.random().toString(36).slice(2)}`;
const { card, remember, onUpdate, onClickOutside } = useFormWindow(open);
</script>

<template>
    <v-dialog :model-value="open" :max-width="width" :fullscreen="xs" @update:model-value="onUpdate" @click:outside="onClickOutside">
        <v-card ref="card" :rounded="xs ? 0 : 'lg'" @pointerdown.capture="remember" @keydown.capture="remember">
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-title-large font-weight-bold text-primary">{{ title }}</v-card-title>
                <v-card-subtitle v-if="subtitle" style="white-space: normal">{{ subtitle }}</v-card-subtitle>
                <template #append>
                    <v-btn :icon="mdiClose" variant="text" size="small" @click="open = false" />
                </template>
            </v-card-item>
            <!-- Top padding leaves room for the first field's floating label, which the scroll area would clip. -->
            <v-card-text class="px-6 pt-3">
                <v-form :id="formId" @submit.prevent="emit('submit')">
                    <slot />
                </v-form>
            </v-card-text>
            <v-card-actions class="pa-6 pt-2">
                <slot name="extra-actions" />
                <v-spacer />
                <v-btn variant="text" @click="open = false">Cancel</v-btn>
                <v-btn type="submit" :form="formId" color="primary" variant="flat" :loading="saving">{{ submitText }}</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
