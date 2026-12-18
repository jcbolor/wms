import { reactive } from 'vue';

const state = reactive({
    open: false,
    title: '',
    text: '',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    color: 'primary',
    resolve: null,
});

/** Shared state read by ConfirmDialog, mounted once in App.vue. */
export const confirmState = state;

/**
 * Ask the user to confirm an action.
 *
 * @returns {Promise<boolean>}
 */
export function confirm({ title, text, confirmText = 'Confirm', cancelText = 'Cancel', color = 'primary' }) {
    Object.assign(state, { title, text, confirmText, cancelText, color });

    // Open after the current click finishes, or that same click counts as a click
    // outside the new dialog and closes it at once.
    setTimeout(() => {
        state.open = true;
    });

    return new Promise((resolve) => {
        state.resolve = resolve;
    });
}

export function settle(answer) {
    state.open = false;
    state.resolve?.(answer);
    state.resolve = null;
}
