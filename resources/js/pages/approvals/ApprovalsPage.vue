<script setup>
import { onMounted, ref, watch } from 'vue';
import { mdiCheck, mdiClose, mdiOpenInNew } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import FormDialog from '../../components/FormDialog.vue';
import ApprovalCard from '../../components/ApprovalCard.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useInboxStore } from '../../stores/inbox';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDecimal, timeAgo } from '../../lib/format';
import { approvableRoute } from '../../lib/approvables';

const auth = useAuthStore();
const inbox = useInboxStore();
const notify = useNotifyStore();

const tab = ref('inbox');
const waiting = ref([]);
const loadingInbox = ref(true);

const history = ref([]);
const total = ref(0);
const loadingHistory = ref(false);
const page = ref(1);
const itemsPerPage = ref(25);

const statusColor = { pending: 'warning', approved: 'success', auto_approved: 'success', rejected: 'error', cancelled: 'default' };
const headers = [
    { title: 'Request', key: 'summary', sortable: false },
    { title: 'Action', key: 'action_label', sortable: false, width: 180 },
    { title: 'Status', key: 'status', sortable: false, width: 190 },
    { title: 'Raised', key: 'created_at', sortable: false, width: 160 },
    { title: '', key: 'data-table-expand', align: 'end' },
];

async function loadInbox() {
    loadingInbox.value = true;
    try {
        waiting.value = (await http.get('/api/approvals/inbox')).data.data;
        inbox.count = waiting.value.length;
    } finally {
        loadingInbox.value = false;
    }
}

async function loadHistory() {
    loadingHistory.value = true;
    try {
        const { data } = await http.get('/api/approvals', { params: { page: page.value, per_page: itemsPerPage.value } });
        history.value = data.data;
        total.value = data.meta.total;
    } finally {
        loadingHistory.value = false;
    }
}

// Decide
const open = ref(false);
const deciding = ref(null);
const approving = ref(true);
const comment = ref('');
const errors = ref({});
const saving = ref(false);

function startDecision(approval, approve) {
    deciding.value = approval;
    approving.value = approve;
    comment.value = '';
    errors.value = {};
    open.value = true;
}

async function decide() {
    saving.value = true;
    try {
        await http.post(`/api/approvals/${deciding.value.id}/decide`, { approve: approving.value, comment: comment.value || null });
        notify.success(approving.value ? 'Approved.' : 'Rejected.');
        open.value = false;
        await loadInbox();
    } catch (error) {
        errors.value = validationErrors(error);
        notify.error(errorMessage(error));
    } finally {
        saving.value = false;
    }
}

watch(tab, (value) => value === 'history' && loadHistory());
onMounted(loadInbox);
</script>

<template>
    <div>
        <PageHeader title="Approvals" subtitle="Requests waiting for your decision. You never see your own requests here." />

        <v-tabs v-model="tab" color="primary" density="compact" class="mb-3">
            <v-tab value="inbox">Waiting for me <v-badge v-if="waiting.length" :content="waiting.length" color="warning" inline /></v-tab>
            <v-tab v-if="auth.can('approvals.view')" value="history">All requests</v-tab>
        </v-tabs>

        <template v-if="tab === 'inbox'">
            <v-row v-if="loadingInbox">
                <v-col v-for="n in 2" :key="n" cols="12" md="6"><v-card><v-skeleton-loader type="article" /></v-card></v-col>
            </v-row>
            <v-card v-else-if="!waiting.length" class="d-flex align-center ga-4 pa-5">
                <v-avatar color="success" variant="tonal" size="44"><v-icon :icon="mdiCheck" /></v-avatar>
                <div>
                    <div class="text-title-medium font-weight-bold">Nothing waiting for you</div>
                    <div class="text-body-medium text-medium-emphasis">New requests appear here when a step needs your role.</div>
                </div>
            </v-card>
            <v-row v-else>
                <v-col v-for="approval in waiting" :key="approval.id" cols="12" md="6" xl="4">
                    <v-card class="h-100 d-flex flex-column">
                        <v-card-item>
                            <v-card-title class="text-title-medium font-weight-bold text-primary">{{ approval.action_label }}</v-card-title>
                            <v-card-subtitle>Step {{ approval.current_step }} of {{ approval.steps.length }} · raised by {{ approval.requested_by?.name }} {{ timeAgo(approval.created_at) }}</v-card-subtitle>
                            <template #append>
                                <v-chip v-if="approval.overdue" color="error" size="small" variant="tonal">Overdue</v-chip>
                            </template>
                        </v-card-item>
                        <v-card-text class="flex-grow-1">
                            <p class="text-body-large mb-2">{{ approval.summary }}</p>
                            <p class="text-body-small text-medium-emphasis">Quantity {{ formatDecimal(approval.quantity) }} · rule v{{ approval.rule_version }}</p>
                        </v-card-text>
                        <v-card-actions class="px-4 pb-4">
                            <v-btn v-if="approvableRoute(approval)" variant="text" :append-icon="mdiOpenInNew" :to="approvableRoute(approval)">Open</v-btn>
                            <v-spacer />
                            <v-btn variant="tonal" color="error" :prepend-icon="mdiClose" @click="startDecision(approval, false)">Reject</v-btn>
                            <v-btn variant="flat" color="success" :prepend-icon="mdiCheck" @click="startDecision(approval, true)">Approve</v-btn>
                        </v-card-actions>
                    </v-card>
                </v-col>
            </v-row>
        </template>

        <v-card v-else>
            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="history"
                :items-length="total"
                :loading="loadingHistory"
                item-value="id"
                show-expand
                expand-on-click
                mobile-breakpoint="sm"
                @update:options="loadHistory"
            >
                <template #[`item.status`]="{ item }"><v-chip :color="statusColor[item.status]" size="small" variant="tonal">{{ item.status_label }}</v-chip></template>
                <template #[`item.created_at`]="{ item }">{{ timeAgo(item.created_at) }}<div class="text-body-small text-medium-emphasis">{{ item.requested_by?.name }}</div></template>
                <template #expanded-row="{ columns, item }">
                    <tr><td :colspan="columns.length" class="bg-surface-variant pa-4"><ApprovalCard :approval="item" /></td></tr>
                </template>
            </v-data-table-server>
        </v-card>

        <FormDialog v-model="open" :title="approving ? 'Approve this request?' : 'Reject this request?'" :subtitle="deciding?.summary" :saving="saving" :submit-text="approving ? 'Approve' : 'Reject'" @submit="decide">
            <v-textarea v-model="comment" :label="approving ? 'Comment (optional)' : 'Why are you rejecting it?'" :error-messages="errors.comment || errors.approval" autofocus />
        </FormDialog>
    </div>
</template>
