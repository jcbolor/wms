<script setup>
import { onBeforeUnmount } from 'vue';
import { useRouter } from 'vue-router';
import {
    mdiAlertCircleOutline, mdiBellOutline, mdiCheckCircleOutline, mdiClipboardCheckOutline, mdiClipboardListOutline, mdiClockOutline, mdiHistory,
    mdiInboxArrowDownOutline, mdiKeyboardReturn, mdiPackageVariantClosed, mdiStorefrontOutline, mdiSwapHorizontal, mdiTrayArrowDown,
    mdiTruckDeliveryOutline, mdiTruckFastOutline,
} from '@mdi/js';
import { useInboxStore } from '../../stores/inbox';
import { timeAgo } from '../../lib/format';

const inbox = useInboxStore();
const router = useRouter();

const icons = {
    approvals: mdiInboxArrowDownOutline, to_count: mdiTruckDeliveryOutline, to_check: mdiClipboardCheckOutline, dock: mdiTrayArrowDown,
    transfers: mdiSwapHorizontal, to_pick: mdiPackageVariantClosed, to_pack: mdiPackageVariantClosed, to_verify: mdiClipboardCheckOutline, to_dispatch: mdiTruckFastOutline,
    to_confirm: mdiStorefrontOutline, counts: mdiClipboardListOutline, returns: mdiKeyboardReturn,
};
const levelColor = { danger: 'error', warning: 'warning', info: 'primary' };

inbox.refresh();
const timer = setInterval(() => inbox.refresh(), 60_000);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <v-menu location="bottom end" offset="8" :close-on-content-click="true">
        <template #activator="{ props }">
            <!-- A number for work waiting; just a dot when only unread notifications remain. -->
            <v-badge
                :model-value="inbox.total > 0 || inbox.unread > 0"
                :content="inbox.total > 99 ? '99+' : inbox.total"
                :dot="inbox.total === 0"
                color="highlight"
                text-color="on-highlight"
                offset-x="4"
                offset-y="4"
            >
                <v-btn v-bind="props" icon variant="text" rounded="circle" class="topbar-icon" :aria-label="`Notifications, ${inbox.total} waiting`">
                    <v-icon :icon="mdiBellOutline" />
                </v-btn>
            </v-badge>
        </template>

        <v-card rounded="xl" width="380">
            <v-card-item>
                <v-card-title class="text-title-medium font-weight-bold">Waiting for you</v-card-title>
                <template #append><v-chip v-if="inbox.total" size="small" color="highlight" variant="flat">{{ inbox.total }}</v-chip></template>
            </v-card-item>
            <v-divider />
            <div v-if="!inbox.items.length" class="d-flex align-center ga-3 pa-5">
                <v-icon :icon="mdiCheckCircleOutline" color="success" />
                <span class="text-body-medium">You're all caught up.</span>
            </div>
            <v-list v-else lines="two" class="py-1">
                <v-list-item v-for="item in inbox.items" :key="item.key" class="mx-2" rounded="lg" @click="router.push(item.route)">
                    <template #prepend>
                        <v-avatar :color="levelColor[item.level]" variant="tonal" rounded="lg" size="38">
                            <v-icon :icon="item.level === 'danger' ? mdiAlertCircleOutline : icons[item.key]" size="20" />
                        </v-avatar>
                    </template>
                    <v-list-item-title><strong>{{ item.count }}</strong> {{ item.label }}</v-list-item-title>
                    <v-list-item-subtitle class="d-flex align-center ga-1">
                        <template v-if="item.flag"><span :class="`text-${levelColor[item.flag.level]}`">{{ item.flag.text }}</span> ·</template>
                        <v-icon v-if="item.oldest_at" :icon="mdiClockOutline" size="12" /> {{ item.oldest_at ? `oldest ${timeAgo(item.oldest_at)}` : '' }}
                    </v-list-item-subtitle>
                </v-list-item>
            </v-list>
            <v-divider />
            <v-list-item class="mx-2 my-1" rounded="lg" :to="{ name: 'notifications' }" :prepend-icon="mdiHistory">
                <v-list-item-title class="text-primary font-weight-medium">See all notifications</v-list-item-title>
                <template #append><v-chip v-if="inbox.unread" size="small" color="highlight" variant="flat">{{ inbox.unread }} new</v-chip></template>
            </v-list-item>
        </v-card>
    </v-menu>
</template>
