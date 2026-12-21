<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { mdiBellOutline, mdiCheckAll } from '@mdi/js';
import PageHeader from '../components/PageHeader.vue';
import http from '../plugins/http';
import { useInboxStore } from '../stores/inbox';
import { useNotifyStore } from '../stores/notify';
import { errorMessage } from '../lib/errors';
import { formatDateTime, timeAgo } from '../lib/format';

const router = useRouter();
const inbox = useInboxStore();
const notify = useNotifyStore();

const notifications = ref([]);
const unread = ref(0);
const page = ref(1);
const lastPage = ref(1);
const onlyUnread = ref(false);
const loading = ref(true);

async function load(more = false) {
    loading.value = true;
    try {
        const { data } = await http.get('/api/my-notifications', { params: { page: page.value, unread: onlyUnread.value ? 1 : 0 } });
        notifications.value = more ? [...notifications.value, ...data.data] : data.data;
        unread.value = data.meta.unread;
        lastPage.value = data.meta.last_page;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

function loadMore() {
    page.value++;
    load(true);
}

async function open(item) {
    if (!item.read) {
        item.read = true;
        unread.value = Math.max(0, unread.value - 1);
        http.post(`/api/my-notifications/${item.id}/read`).then(() => inbox.refresh()).catch(() => {});
    }
    router.push(item.path);
}

async function readAll() {
    await http.post('/api/my-notifications/read-all');
    notifications.value.forEach((item) => (item.read = true));
    unread.value = 0;
    inbox.refresh();
}

watch(onlyUnread, () => {
    page.value = 1;
    load();
});
onMounted(load);
</script>

<template>
    <div>
        <PageHeader title="Notifications" subtitle="Every alert sent to you, newest first. Tap one to open it.">
            <template #actions>
                <v-btn v-if="unread" variant="tonal" color="primary" :prepend-icon="mdiCheckAll" @click="readAll">Mark all as read</v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="pa-4">
                <v-chip-group v-model="onlyUnread" selected-class="bg-primary text-white" mandatory column>
                    <v-chip :value="false" variant="outlined">All</v-chip>
                    <v-chip :value="true" variant="outlined">Unread<template v-if="unread"> ({{ unread }})</template></v-chip>
                </v-chip-group>
            </div>
            <v-divider />

            <v-progress-linear v-if="loading && !notifications.length" indeterminate color="primary" />
            <v-empty-state
                v-else-if="!notifications.length"
                :icon="mdiBellOutline"
                :title="onlyUnread ? 'Nothing unread' : 'No notifications yet'"
                text="Alerts about approvals, deliveries and floor work appear here as they are sent to you."
                class="py-10"
            />
            <v-list v-else lines="two" class="py-0">
                <template v-for="(item, index) in notifications" :key="item.id">
                    <v-divider v-if="index" />
                    <v-list-item class="py-3" :class="{ 'notification--unread': !item.read }" @click="open(item)">
                        <template #prepend>
                            <v-badge :model-value="!item.read" dot color="highlight" class="mr-4">
                                <v-avatar color="primary" variant="tonal" rounded="lg" size="38"><v-icon :icon="mdiBellOutline" size="20" /></v-avatar>
                            </v-badge>
                        </template>
                        <v-list-item-title class="text-wrap" :class="item.read ? '' : 'font-weight-bold'">{{ item.title }}</v-list-item-title>
                        <v-list-item-subtitle class="notification__body">{{ item.body }}</v-list-item-subtitle>
                        <template #append>
                            <span class="text-body-small text-medium-emphasis ml-3" :title="formatDateTime(item.created_at)">{{ timeAgo(item.created_at) }}</span>
                        </template>
                    </v-list-item>
                </template>
            </v-list>

            <div v-if="page < lastPage" class="pa-4 text-center">
                <v-btn variant="text" color="primary" :loading="loading" @click="loadMore">Show older</v-btn>
            </div>
        </v-card>
    </div>
</template>

<style scoped>
.notification__body {
    white-space: normal;
    -webkit-line-clamp: 3;
}
.notification--unread {
    background: rgba(var(--v-theme-primary), 0.04);
}
</style>
