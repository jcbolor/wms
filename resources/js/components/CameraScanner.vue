<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { mdiClose } from '@mdi/js';

/**
 * Reads a barcode or QR code with the device camera and emits `detected` with its text.
 * Uses the browser's own barcode reader where there is one (Chrome on Android), and the
 * ZXing library otherwise; the library is only downloaded the first time the camera opens.
 */
const open = defineModel({ type: Boolean });
const emit = defineEmits(['detected']);
const { xs } = useDisplay();

const video = ref(null);
const error = ref('');
const starting = ref(false);
let stream = null;
let zxingControls = null;
let frame = null;

function stop() {
    cancelAnimationFrame(frame);
    zxingControls?.stop();
    zxingControls = null;
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
}

function done(text) {
    stop();
    open.value = false;
    emit('detected', text);
}

async function startNative() {
    const formats = await window.BarcodeDetector.getSupportedFormats();
    const detector = new window.BarcodeDetector({ formats });
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    video.value.srcObject = stream;
    await video.value.play();

    const scan = async () => {
        if (!stream) {
            return;
        }
        const [found] = await detector.detect(video.value).catch(() => []);
        if (found?.rawValue) {
            done(found.rawValue);
        } else {
            frame = requestAnimationFrame(scan);
        }
    };
    scan();
}

async function startZxing() {
    const { BrowserMultiFormatReader } = await import('@zxing/browser');
    const reader = new BrowserMultiFormatReader();
    zxingControls = await reader.decodeFromConstraints({ video: { facingMode: 'environment' } }, video.value, (result) => {
        if (result) {
            done(result.getText());
        }
    });
}

async function start() {
    error.value = '';
    starting.value = true;
    await nextTick();
    try {
        if ('BarcodeDetector' in window) {
            await startNative();
        } else {
            await startZxing();
        }
    } catch (failure) {
        stop();
        error.value = failure?.name === 'NotAllowedError'
            ? 'Camera access is blocked. Allow the camera for this site in the browser settings, then try again.'
            : 'The camera could not be started on this device.';
    } finally {
        starting.value = false;
    }
}

watch(open, (isOpen) => (isOpen ? start() : stop()));
onBeforeUnmount(stop);
</script>

<template>
    <v-dialog v-model="open" :fullscreen="xs" max-width="520">
        <v-card :rounded="xs ? 0 : 'lg'">
            <v-card-item>
                <v-card-title class="text-title-large font-weight-bold text-primary">Scan with camera</v-card-title>
                <v-card-subtitle>Hold the barcode inside the frame.</v-card-subtitle>
                <template #append><v-btn :icon="mdiClose" variant="text" size="small" aria-label="Close camera" @click="open = false" /></template>
            </v-card-item>
            <v-card-text>
                <v-alert v-if="error" type="error" variant="tonal" density="compact">{{ error }}</v-alert>
                <div v-else class="camera-frame">
                    <video ref="video" muted playsinline class="camera-video" />
                    <div class="camera-target" />
                    <v-progress-circular v-if="starting" indeterminate color="white" class="camera-loading" />
                </div>
            </v-card-text>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.camera-frame {
    position: relative;
    aspect-ratio: 4 / 3;
    border-radius: 12px;
    overflow: hidden;
    background: #000;
}

.camera-video {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.camera-target {
    position: absolute;
    inset: 25% 12%;
    border: 3px solid rgb(var(--v-theme-highlight));
    border-radius: 12px;
    box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.35);
}

.camera-loading {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
}
</style>
