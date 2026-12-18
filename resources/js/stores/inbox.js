import { defineStore } from 'pinia';
import http from '../plugins/http';

/** How many approvals wait for the signed-in user, shown as a badge in the sidebar. */
export const useInboxStore = defineStore('inbox', {
    state: () => ({ count: 0 }),
    actions: {
        async refresh() {
            try {
                this.count = (await http.get('/api/approvals/inbox/count')).data.data.count;
            } catch {
                // The badge is a convenience; a failed refresh leaves the last count.
            }
        },
    },
});
