<script setup>
import { ref } from 'vue';
import { mdiBarcodeScan, mdiCameraOutline } from '@mdi/js';
import CameraScanner from './CameraScanner.vue';
import http from '../plugins/http';

/**
 * A field for handheld scanners in keyboard mode (and typing): Enter resolves the code
 * through /api/scan and emits `scanned` with the result. Clears itself after each scan.
 * On phones and tablets the camera button reads the barcode instead.
 */
const props = defineProps({
    label: { type: String, default: 'Scan barcode or bin' },
    warehouseId: { type: Number, default: null },
    expect: { type: String, default: null }, // 'sku' | 'location' | null
    autofocus: { type: Boolean, default: false },
});
const emit = defineEmits(['scanned']);

const code = ref('');
const error = ref('');
const busy = ref(false);
const field = ref(null);
const cameraOpen = ref(false);
// Browsers only allow the camera on HTTPS (or localhost).
const hasCamera = window.isSecureContext && !!navigator.mediaDevices?.getUserMedia;

function onCamera(text) {
    code.value = text;
    resolve();
}

async function resolve() {
    const value = code.value.trim();
    if (!value) {
        return;
    }

    busy.value = true;
    error.value = '';
    try {
        const { data } = await http.get('/api/scan', { params: { code: value, warehouse_id: props.warehouseId ?? undefined } });
        if (props.expect && data.data.type !== props.expect) {
            error.value = props.expect === 'location' ? `${value} is not a bin. Scan the bin label.` : `${value} is not a product barcode.`;
        } else {
            emit('scanned', data.data);
        }
    } catch {
        error.value = `Nothing matches “${value}”.`;
    } finally {
        busy.value = false;
        code.value = '';
        field.value?.focus();
    }
}

defineExpose({ focus: () => field.value?.focus() });
</script>

<template>
    <v-text-field
        ref="field"
        v-model="code"
        :label="label"
        :prepend-inner-icon="mdiBarcodeScan"
        :append-inner-icon="hasCamera ? mdiCameraOutline : undefined"
        :loading="busy"
        :error-messages="error"
        :autofocus="autofocus"
        autocomplete="off"
        inputmode="text"
        @keydown.enter.prevent="resolve"
        @click:append-inner="cameraOpen = true"
    />
    <CameraScanner v-model="cameraOpen" @detected="onCamera" />
</template>
