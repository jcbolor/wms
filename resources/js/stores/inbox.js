import { defineStore } from 'pinia';
import http from '../plugins/http';

/**
 * The work waiting for the signed-in user (the bell's list and the approvals badge in the sidebar),
 * and how many of their notifications are unread.
 */
export const useInboxStore = defineStore('inbox', {
    state: () => ({ items: [], total: 0, count: 0, unread: 0, loaded: false }),
    actions: {
        async refresh() {
            try {
                const { data } = await http.get('/api/notifications');
                this.items = data.data.items;
                this.total = data.data.total;
                this.unread = data.data.unread ?? 0;
                this.count = this.items.find((item) => item.key === 'approvals')?.count ?? 0;
                this.loaded = true;
            } catch {
                // A failed refresh keeps the last known list.
            }
        },
    },
});
