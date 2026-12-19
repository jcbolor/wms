import { computed, ref } from 'vue';
import http from '../plugins/http';
import { errorMessage } from '../lib/errors';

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

const JUST_SIGNED_IN = 'warepro.push.justSignedIn';
const OFFERED_IN_APP = 'warepro.push.offeredInInstalledApp';

/** Browser storage can be unavailable (private windows); the offer is then simply skipped or repeated. */
function remember(storage, key, value) {
    try {
        value === null ? storage.removeItem(key) : storage.setItem(key, value);
    } catch {
        // Not important enough to fail over.
    }
}

function recall(storage, key) {
    try {
        return storage.getItem(key);
    } catch {
        return null;
    }
}

/** Why turning notifications on failed: the server's message, or the browser's own reason. */
export function pushFailure(error) {
    return error?.response ? errorMessage(error) : (error?.message || 'unknown reason');
}

/** Called by the sign-in screen, so the next screen offers notifications once. */
export function offerPushAfterSignIn() {
    remember(sessionStorage, JUST_SIGNED_IN, '1');
}

const publicKey = ref(null);
const subscribed = ref(false);
const permission = ref(supported ? Notification.permission : 'unsupported');
const busy = ref(false);
let checking = null;

/**
 * Steps of turning on that a phone can leave unanswered forever; each gives up with a reason instead.
 */
function within(promise, seconds, reason) {
    return Promise.race([promise, new Promise((_, reject) => setTimeout(() => reject(new Error(reason)), seconds * 1000))]);
}

/** The app's background worker, which receives pushes. */
function readyWorker() {
    return within(navigator.serviceWorker.ready, 10,
        "WarePro's background service is not running on this device. Close and reopen WarePro, then try again.");
}

/**
 * The browser's own question. Chrome on Android sometimes asks "quietly" (a bell in the address
 * bar), which an installed app has nowhere to show, so it would never be answered.
 */
function askPermission() {
    if (Notification.permission !== 'default') {
        return Promise.resolve(Notification.permission);
    }

    return within(Notification.requestPermission(), 30,
        'The phone did not show or answer the notification question. Allow notifications for WarePro in the phone\'s settings '
        + '(long-press the WarePro icon → App info → Notifications), or open WarePro in Chrome and allow them there, then try again.');
}

/** Registering with the phone's push service (Google's for Chrome on Android, Apple's on iPhone). */
function registerDevice(registration, key) {
    return within(registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) }), 20,
        "Could not register with the phone's push service. On Android this needs Google Play services to be installed, "
        + 'switched on and up to date; some phones (for example Huawei) cannot receive web push.');
}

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

    /** Looks up the server's key and this device's state once; later callers wait for the same answer. */
    function check() {
        if (!supported) {
            return Promise.resolve();
        }
        checking ??= (async () => {
            permission.value = Notification.permission;
            try {
                publicKey.value = (await http.get('/api/push/key')).data.data.public_key ?? null;
                subscribed.value = (await currentSubscription()) !== null;
            } catch {
                publicKey.value = null;
            }
        })();

        return checking;
    }

    /**
     * Ask the browser, register this device with its push service, and tell the server.
     * Resolves false when the person declines; throws with the reason when it fails.
     */
    async function turnOn() {
        busy.value = true;
        try {
            permission.value = await askPermission();
            if (permission.value !== 'granted') {
                return false;
            }
            const registration = await readyWorker();
            const subscription = (await registration.pushManager.getSubscription()) ?? await registerDevice(registration, publicKey.value);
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

    /**
     * Whether to offer notifications now: right after signing in, or the first time the
     * installed app is opened on this device, and only where they can be turned on.
     */
    async function shouldOffer() {
        await check();
        const justSignedIn = recall(sessionStorage, JUST_SIGNED_IN) === '1';
        const firstInstalledOpen = installed && recall(localStorage, OFFERED_IN_APP) === null;
        remember(sessionStorage, JUST_SIGNED_IN, null);

        if (!available.value || subscribed.value || blocked.value || needsInstall.value || !(justSignedIn || firstInstalledOpen)) {
            return false;
        }
        if (installed) {
            remember(localStorage, OFFERED_IN_APP, '1');
        }

        return true;
    }

    return { available, needsInstall, blocked, subscribed, busy, check, shouldOffer, turnOn, turnOff, forgetDevice };
}
