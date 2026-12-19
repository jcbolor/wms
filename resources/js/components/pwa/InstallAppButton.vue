<script setup>
import { ref } from 'vue';
import { mdiMonitorArrowDown } from '@mdi/js';
import IosInstallSteps from './IosInstallSteps.vue';
import { usePwaInstall } from '../../composables/usePwaInstall';

/**
 * "Install WarePro" for the signed-out screens; shows only where installing is possible.
 */
const { canInstall, needsIosSteps, install } = usePwaInstall();
const stepsOpen = ref(false);

function installApp() {
    if (needsIosSteps.value) {
        stepsOpen.value = true;
    } else {
        install();
    }
}
</script>

<template>
    <div v-if="canInstall" class="text-center">
        <v-btn variant="tonal" color="primary" :prepend-icon="mdiMonitorArrowDown" @click="installApp">Install WarePro on this device</v-btn>
        <IosInstallSteps v-model="stepsOpen" />
    </div>
</template>
