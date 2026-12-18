import { defineStore } from 'pinia';

export const useNotifyStore = defineStore('notify', {
    state: () => ({
        show: false,
        message: '',
        color: 'success',
    }),

    actions: {
        success(message) {
            this.open(message, 'success');
        },

        error(message) {
            this.open(message, 'error');
        },

        open(message, color) {
            this.message = message;
            this.color = color;
            this.show = true;
        },
    },
});
