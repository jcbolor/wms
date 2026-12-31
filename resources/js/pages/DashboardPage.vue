<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    mdiAlertCircleOutline,
    mdiCheckCircleOutline,
    mdiChevronRight,
    mdiClipboardListOutline,
    mdiClockOutline,
    mdiKeyboardReturn,
    mdiPackageVariantClosed,
    mdiPlus,
    mdiRefresh,
    mdiStorefrontOutline,
    mdiSwapHorizontal,
    mdiTrayArrowDown,
    mdiTruckDeliveryOutline,
    mdiTruckFastOutline,
    mdiInboxArrowDownOutline,
    mdiClipboardCheckOutline,
} from '@mdi/js';
import http from '../plugins/http';
import { useAuthStore } from '../stores/auth';
import { useInboxStore } from '../stores/inbox';
import { timeAgo } from '../lib/format';

const auth = useAuthStore();
const inbox = useInboxStore();

const data = ref(null);
const loading = ref(true);
const refreshedAt = ref(null);

const today = new Intl.DateTimeFormat(undefined, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());
const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
});

/** Starting points shown to whoever may use them. */
const quickActions = computed(() => [
    { title: 'New receipt', icon: mdiTruckDeliveryOutline, to: { name: 'receipts' }, permission: 'receiving.perform' },
    { title: 'Put away', icon: mdiTrayArrowDown, to: { name: 'putaway' }, permission: 'putaway.perform' },
    { title: 'Request transfer', icon: mdiSwapHorizontal, to: { name: 'transfers' }, permission: 'transfers.request' },
    { title: 'New stock request', icon: mdiStorefrontOutline, to: { name: 'stock-requests' }, permission: 'stock_requests.create' },
    { title: 'Plan a count', icon: mdiClipboardListOutline, to: { name: 'cycle-counts' }, permission: 'counts.manage' },
].filter((action) => auth.can(action.permission)).slice(0, 4));

const icons = {
    approvals: mdiInboxArrowDownOutline,
    to_count: mdiTruckDeliveryOutline,
    to_check: mdiClipboardCheckOutline,
    dock: mdiTrayArrowDown,
    transfers: mdiSwapHorizontal,
    to_pick: mdiPackageVariantClosed,
    to_pack: mdiPackageVariantClosed,
    to_verify: mdiClipboardCheckOutline,
    to_dispatch: mdiTruckFastOutline,
    to_confirm: mdiStorefrontOutline,
    counts: mdiClipboardListOutline,
    returns: mdiKeyboardReturn,
};
const levelColor = { danger: 'error', warning: 'warning', info: 'primary' };
const toneColor = { warning: 'warning', success: 'success' };

const stockFigures = computed(() => {
    const stock = data.value?.stock;
    if (!stock) {
        return [];
    }
    return [
        { label: 'Units on hand', value: Number(stock.units_on_hand).toLocaleString() },
        { label: 'SKUs in stock', value: Number(stock.skus_in_stock).toLocaleString() },
        { label: 'In quarantine', value: Number(stock.quarantine_units).toLocaleString(), color: Number(stock.quarantine_units) > 0 ? 'text-warning' : '' },
        ...(stock.value_visible ? [{
            label: 'Stock value',
            value: stock.value === null ? '—' : Number(stock.value).toLocaleString(undefined, { maximumFractionDigits: 0 }),
            note: stock.value === null ? 'No costs recorded yet' : 'At average receipt cost',
        }] : []),
    ];
});

const flows = computed(() => [
    { title: 'Inbound', stages: data.value?.inbound },
    { title: 'Outbound', stages: data.value?.outbound },
].filter((flow) => flow.stages));

async function load() {
    try {
        data.value = (await http.get('/api/dashboard')).data.data;
        refreshedAt.value = new Date().toISOString();
        const approvals = data.value.attention.find((item) => item.key === 'approvals');
        inbox.count = approvals?.count ?? 0;
    } finally {
        loading.value = false;
    }
}

// A dashboard left open on a warehouse screen stays current.
const timer = setInterval(load, 60_000);
onBeforeUnmount(() => clearInterval(timer));
onMounted(load);
</script>

<template>
    <div>
        <v-card class="mb-6 pa-5 pa-md-6">
            <div class="d-flex flex-wrap align-center ga-4">
                <div class="flex-grow-1">
                    <div class="text-body-medium text-medium-emphasis">{{ today }} · {{ auth.user?.customer.name }}</div>
                    <h1 class="text-headline-small font-weight-bold text-primary mt-1">{{ greeting }}, {{ auth.user?.name.split(' ')[0] }}</h1>
                    <div class="text-body-medium text-medium-emphasis mt-1">{{ auth.user?.roles.join(', ') || 'No role yet — ask an administrator' }}</div>
                </div>
                <div class="d-flex flex-wrap ga-2">
                    <v-btn
                        v-for="(action, index) in quickActions"
                        :key="action.title"
                        :to="action.to"
                        :prepend-icon="index === 0 ? mdiPlus : action.icon"
                        :color="index === 0 ? 'primary' : undefined"
                        :variant="index === 0 ? 'flat' : 'outlined'"
                    >
                        {{ action.title }}
                    </v-btn>
                </div>
            </div>
        </v-card>

        <v-row>
            <v-col cols="12" :lg="stockFigures.length ? 7 : 12">
                <v-card class="h-100">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">Needs your attention</v-card-title>
                        <template #append>
                            <v-btn :icon="mdiRefresh" variant="text" size="small" :title="refreshedAt ? `Updated ${timeAgo(refreshedAt)}` : 'Refresh'" @click="load" />
                        </template>
                    </v-card-item>

                    <v-skeleton-loader v-if="loading" type="list-item-two-line@3" />

                    <div v-else-if="!data.attention.length" class="d-flex align-center ga-4 px-6 pb-6 pt-2">
                        <v-avatar color="success" variant="tonal" size="48"><v-icon :icon="mdiCheckCircleOutline" /></v-avatar>
                        <div>
                            <div class="text-title-medium font-weight-bold">You're all caught up</div>
                            <div class="text-body-medium text-medium-emphasis">Nothing is waiting for you. New work shows up here as it arrives.</div>
                        </div>
                    </div>

                    <v-list v-else lines="two" class="py-0">
                        <template v-for="(item, index) in data.attention" :key="item.key">
                            <v-divider v-if="index > 0" />
                            <v-list-item :to="item.route" class="py-3">
                                <template #prepend>
                                    <v-avatar :color="levelColor[item.level]" variant="tonal" rounded="lg" size="44" class="mr-2">
                                        <v-icon :icon="item.level === 'danger' ? mdiAlertCircleOutline : icons[item.key]" />
                                    </v-avatar>
                                </template>
                                <v-list-item-title class="text-body-large">
                                    <span class="font-weight-bold text-primary">{{ item.count }}</span> {{ item.label }}
                                </v-list-item-title>
                                <v-list-item-subtitle class="d-flex align-center ga-2 mt-1">
                                    <v-chip v-if="item.flag" :color="levelColor[item.flag.level]" size="x-small" variant="tonal">{{ item.flag.text }}</v-chip>
                                    <span v-if="item.oldest_at" class="d-flex align-center ga-1" :class="item.level === 'warning' && !item.flag ? 'text-warning' : ''">
                                        <v-icon :icon="mdiClockOutline" size="14" /> oldest {{ timeAgo(item.oldest_at) }}
                                    </span>
                                </v-list-item-subtitle>
                                <template #append><v-icon :icon="mdiChevronRight" class="text-medium-emphasis" /></template>
                            </v-list-item>
                        </template>
                    </v-list>
                </v-card>
            </v-col>

            <v-col v-if="stockFigures.length" cols="12" lg="5">
                <v-card class="h-100">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold text-primary">Stock right now</v-card-title>
                        <template #append>
                            <v-btn v-if="auth.canAny(['reports.view', 'stock.view'])" variant="text" size="small" color="primary" :to="{ name: 'reports' }">Reports</v-btn>
                        </template>
                    </v-card-item>
                    <v-card-text>
                        <v-row dense>
                            <v-col v-for="figure in stockFigures" :key="figure.label" cols="6">
                                <v-sheet color="surface-variant" rounded="lg" class="pa-4 h-100">
                                    <div class="text-body-small text-medium-emphasis">{{ figure.label }}</div>
                                    <div class="text-headline-small font-weight-bold mt-1" :class="figure.color || 'text-primary'">{{ figure.value }}</div>
                                    <div v-if="figure.note" class="text-body-small text-medium-emphasis">{{ figure.note }}</div>
                                </v-sheet>
                            </v-col>
                        </v-row>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-card v-for="flow in flows" :key="flow.title" class="mt-6">
            <v-card-item>
                <v-card-title class="text-title-medium font-weight-bold text-primary">{{ flow.title }}</v-card-title>
            </v-card-item>
            <v-card-text>
                <div class="flow-strip">
                    <router-link v-for="stage in flow.stages" :key="stage.key" :to="stage.route" class="flow-stage" :class="stage.count > 0 ? 'flow-stage--busy' : ''">
                        <div class="text-headline-small font-weight-bold" :class="stage.count > 0 ? `text-${toneColor[stage.tone] ?? 'primary'}` : 'text-medium-emphasis'">{{ stage.count }}</div>
                        <div class="text-body-small text-medium-emphasis">{{ stage.label }}</div>
                    </router-link>
                </div>
            </v-card-text>
        </v-card>

        <v-card v-if="data?.activity" class="mt-6">
            <v-card-item>
                <v-card-title class="text-title-medium font-weight-bold text-primary">Recent stock movements</v-card-title>
            </v-card-item>
            <v-card-text v-if="!data.activity.length" class="text-medium-emphasis">No stock has moved yet. Receive a delivery or import opening balances to get started.</v-card-text>
            <v-timeline v-else side="end" density="compact" align="start" truncate-line="both" class="px-4 pb-4">
                <v-timeline-item v-for="item in data.activity" :key="item.id" dot-color="primary" size="x-small">
                    <div class="d-flex flex-wrap align-baseline ga-2">
                        <span class="font-weight-medium">{{ item.type }}</span>
                        <span v-if="item.document" class="text-mono text-primary">{{ item.document }}</span>
                        <span class="text-body-medium text-medium-emphasis">· {{ item.units }} {{ Number(item.units) === 1 ? 'unit' : 'units' }}</span>
                    </div>
                    <div class="text-body-small text-medium-emphasis">{{ item.by }} · {{ timeAgo(item.posted_at) }}</div>
                </v-timeline-item>
            </v-timeline>
        </v-card>
    </div>
</template>

<style scoped>
.flow-strip {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 8px;
}

.flow-stage {
    display: block;
    padding: 14px 12px;
    border-radius: 10px;
    border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    text-align: center;
    text-decoration: none;
    color: inherit;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}

.flow-stage:hover {
    background: rgba(var(--v-theme-primary), 0.04);
    border-color: rgba(var(--v-theme-primary), 0.35);
}

.flow-stage--busy {
    background: rgba(var(--v-theme-primary), 0.03);
}
</style>
