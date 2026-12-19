import { computed, ref } from 'vue';
import http from '../plugins/http';

/**
 * Phone and desktop notifications for the signed-in person on this device.
 *
 * The browser's own push service delivers them (no third-party account). iPhone and iPad only
 * allow it once WarePro is installed to the home screen.
 */
const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent)
    || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
const installed = window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;

const publicKey = ref(null);
const subscribed = ref(false);
const permission = ref(supported ? Notification.permission : 'unsupported');
const busy = ref(false);
let checked = false;

/** The server's key arrives as base64url; the browser wants raw bytes. */
function keyBytes(base64) {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

    return Uint8Array.from(atob(padded), (char) => char.charCodeAt(0));
}

async function currentSubscription() {
    const registration = await navigator.serviceWorker.getRegistration('/');

    return registration ? registration.pushManager.getSubscription() : null;
}

export function usePushNotifications() {
    /** Whether to offer the switch: the browser can do it and the server has push keys. */
    const available = computed(() => supported && publicKey.value !== null);
    /** iPhone/iPad in Safari: install to the home screen first. */
    const needsInstall = computed(() => isIos && !installed);
    const blocked = computed(() => permission.value === 'denied');

    async function check() {
        if (checked || !supported) {
            return;
        }
        checked = true;
        try {
            publicKey.value = (await http.get('/api/push/key')).data.data.public_key ?? null;
            subscribed.value = (await currentSubscription()) !== null;
        } catch {
            publicKey.value = null;
        }
    }

    async function turnOn() {
        busy.value = true;
        try {
            permission.value = await Notification.requestPermission();
            if (permission.value !== 'granted') {
                return false;
            }
            const registration = await navigator.serviceWorker.ready;
            const subscription = (await registration.pushManager.getSubscription())
                ?? await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey.value) });
            const json = subscription.toJSON();
            await http.post('/api/push/subscriptions', {
                endpoint: json.endpoint,
                keys: json.keys,
                content_encoding: (PushManager.supportedContentEncodings ?? ['aes128gcm'])[0],
            });
            subscribed.value = true;

            return true;
        } finally {
            busy.value = false;
        }
    }

    async function turnOff() {
        busy.value = true;
        try {
            const subscription = await currentSubscription();
            if (subscription) {
                await http.delete('/api/push/subscriptions', { data: { endpoint: subscription.endpoint } });
                await subscription.unsubscribe();
            }
            subscribed.value = false;
        } finally {
            busy.value = false;
        }
    }

    /** On sign-out, stop this device getting the person's notifications. */
    async function forgetDevice() {
        if (!supported || !subscribed.value) {
            return;
        }
        try {
            await turnOff();
        } catch {
            // Signing out must never fail because of notifications.
        }
    }

    return { available, needsInstall, blocked, subscribed, busy, check, turnOn, turnOff, forgetDevice };
}
