import { computed, ref } from 'vue';

/**
 * Installing WarePro as an app. Chrome, Edge and Android announce once, early, that the app
 * can be installed (beforeinstallprompt); that event is kept here so a menu item can use it
 * later. iPhone and iPad have no such event: Safari only installs from Share → Add to Home Screen.
 */
const deferredPrompt = ref(null);
const installed = ref(
    window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true,
);

window.addEventListener('beforeinstallprompt', (event) => {
    // Keep the browser's own mini-banner from showing; the menu item offers it instead.
    event.preventDefault();
    deferredPrompt.value = event;
});

window.addEventListener('appinstalled', () => {
    installed.value = true;
    deferredPrompt.value = null;
});

const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent)
    || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);

export function usePwaInstall() {
    /** The menu item shows only where installing is possible and not done yet. */
    const canInstall = computed(() => !installed.value && (deferredPrompt.value !== null || isIos));
    const needsIosSteps = computed(() => !installed.value && deferredPrompt.value === null && isIos);

    async function install() {
        const prompt = deferredPrompt.value;
        if (!prompt) {
            return false;
        }
        prompt.prompt();
        const { outcome } = await prompt.userChoice;
        // A prompt can be used once; the browser sends a new one if the person declined.
        deferredPrompt.value = null;

        return outcome === 'accepted';
    }

    return { canInstall, needsIosSteps, install };
}
