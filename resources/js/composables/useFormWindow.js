import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import { confirm } from './useConfirm';

/**
 * Lets a form window close by clicking outside it or on the sidebar, without losing work:
 * an untouched form simply closes, and one with entries asks before discarding them.
 *
 * Bind on the dialog: :model-value="open" @update:model-value="onUpdate" @click:outside="onClickOutside",
 * and on its card: ref="card" @pointerdown.capture="remember" @keydown.capture="remember".
 *
 * @param {import('vue').Ref<boolean>} open
 */
export function useFormWindow(open) {
    const router = useRouter();
    const card = ref(null);
    let baseline = null;
    let destination = null;

    /** What the form currently shows: field values, chosen options and scan confirmations. */
    function snapshot() {
        const root = card.value?.$el ?? card.value;
        if (!root) {
            return '';
        }
        const values = [...root.querySelectorAll('input, textarea, select')].map((field) => (['checkbox', 'radio'].includes(field.type) ? field.checked : field.value));
        const shown = [...root.querySelectorAll('.v-field__input, .v-alert')].map((node) => node.innerText);

        return JSON.stringify([values, shown]);
    }

    // Taken at the person's first click or key press, after anything the form loads by itself.
    function remember() {
        baseline ??= snapshot();
    }

    const isDirty = () => baseline !== null && snapshot() !== baseline;

    watch(open, () => {
        baseline = null;
    });

    async function mayClose() {
        return !isDirty() || confirm({
            title: 'Discard your changes?',
            text: 'What you entered in this form will be lost.',
            confirmText: 'Discard',
            cancelText: 'Keep editing',
            color: 'error',
        });
    }

    // The dimmed backdrop takes the click; if a sidebar or top-bar link is underneath, go there after closing.
    function onClickOutside(event) {
        const link = document.elementsFromPoint(event.clientX, event.clientY)
            .map((element) => element.closest('.v-navigation-drawer a[href], .v-app-bar a[href]'))
            .find(Boolean);
        destination = link?.getAttribute('href') ?? null;
    }

    async function onUpdate(value) {
        const to = destination;
        destination = null;

        if (value) {
            open.value = true;
        } else if (await mayClose()) {
            open.value = false;
            if (to) {
                router.push(to);
            }
        }
    }

    // Leaving the page another way (back button, search result) also asks first.
    onBeforeRouteLeave(async () => {
        if (!open.value || await mayClose()) {
            open.value = false;
            return true;
        }
        return false;
    });

    // Closing the tab, reloading, or going back past the app: the browser's own "Leave site?" warning.
    const warnBeforeUnload = (event) => {
        if (open.value && isDirty()) {
            event.preventDefault();
        }
    };
    onMounted(() => window.addEventListener('beforeunload', warnBeforeUnload));
    onBeforeUnmount(() => window.removeEventListener('beforeunload', warnBeforeUnload));

    return { card, remember, onUpdate, onClickOutside };
}
