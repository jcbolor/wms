import { defineStore } from 'pinia';
import http from '../plugins/http';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        checked: false,
    }),

    getters: {
        isSignedIn: (state) => state.user !== null,
        can: (state) => (permission) => state.user?.permissions?.includes(permission) ?? false,
        canAny: (state) => (permissions) => permissions.some((permission) => state.user?.permissions?.includes(permission)),
    },

    actions: {
        async fetchUser() {
            try {
                const { data } = await http.get('/api/user');
                this.user = data.data;
            } catch (error) {
                if (error.response?.status !== 401 && error.response?.status !== 403) {
                    throw error;
                }
                this.user = null;
            } finally {
                this.checked = true;
            }
        },

        async signIn(credentials) {
            await http.get('/sanctum/csrf-cookie');
            await http.post('/login', credentials);
            await this.fetchUser();
        },

        async signOut() {
            await http.post('/logout');
            this.user = null;
        },
    },
});
