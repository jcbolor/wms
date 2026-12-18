<script setup>
import { computed, onMounted, ref } from 'vue';
import { mdiCheckDecagramOutline, mdiClockOutline, mdiPencilOutline, mdiPlus, mdiTrendingUp } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import ApprovalRuleDialog from '../../components/approvals/ApprovalRuleDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage } from '../../lib/errors';
import { formatDecimal, formatMinutes, timeAgo } from '../../lib/format';

const auth = useAuthStore();
const notify = useNotifyStore();
const canManage = computed(() => auth.can('approval_rules.manage'));

const rules = ref([]);
const actions = ref([]);
const roles = ref([]);
const loading = ref(true);

const dialogOpen = ref(false);
const dialogAction = ref(null);
const dialogRule = ref(null);

const cards = computed(() => actions.value.map((action) => ({
    action,
    rule: rules.value.find((rule) => rule.action === action.value) ?? null,
})));

const setUpCount = computed(() => rules.value.filter((rule) => rule.is_active).length);
const missingCount = computed(() => cards.value.filter((card) => !card.rule).length);

const starterOpen = ref(false);
const starterRoleId = ref(null);
const starterSaving = ref(false);
const starterError = ref('');

/** Suggests the role that already approves the most steps, so the admin usually just confirms. */
function openStarter() {
    const counts = {};
    rules.value.flatMap((rule) => rule.steps).forEach((step) => {
        counts[step.role_id] = (counts[step.role_id] ?? 0) + 1;
    });
    const [mostUsed] = Object.entries(counts).sort((a, b) => b[1] - a[1]);
    starterRoleId.value = mostUsed ? Number(mostUsed[0]) : null;
    starterError.value = '';
    starterOpen.value = true;
}

async function createStarterRules() {
    starterSaving.value = true;
    starterError.value = '';
    try {
        const { data } = await http.post('/api/approval-rules/starter', { role_id: starterRoleId.value });
        notify.success(`${data.data.length} ${data.data.length === 1 ? 'rule' : 'rules'} created.`);
        starterOpen.value = false;
        await load();
    } catch (error) {
        starterError.value = errorMessage(error);
    } finally {
        starterSaving.value = false;
    }
}

function autoApproveText(rule) {
    const limits = [];
    if (rule.auto_approve_max_quantity !== null) {
        limits.push(`up to ${formatDecimal(rule.auto_approve_max_quantity)} units`);
    }
    if (rule.auto_approve_max_value !== null) {
        limits.push(`up to ${formatDecimal(rule.auto_approve_max_value)} in value`);
    }

    return limits.length ? `Auto-approves ${limits.join(' and ')}` : 'Always needs approval';
}

function openDialog(card) {
    dialogAction.value = card.action;
    dialogRule.value = card.rule;
    dialogOpen.value = true;
}

async function load() {
    try {
        const { data } = await http.get('/api/approval-rules');
        rules.value = data.data;
        actions.value = data.meta.actions;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

onMounted(async () => {
    await load();
    if (canManage.value) {
        roles.value = (await http.get('/api/roles')).data.data;
    }
});
</script>

<template>
    <div>
        <PageHeader title="Approval rules" subtitle="Who approves each warehouse action, in what order, and when it is approved automatically." />

        <v-alert
            v-if="!loading && setUpCount < actions.length"
            type="info"
            variant="tonal"
            class="mb-6"
            :icon="mdiCheckDecagramOutline"
        >
            <div class="d-flex flex-wrap align-center ga-3">
                <span class="flex-grow-1">
                    {{ setUpCount }} of {{ actions.length }} actions have an active rule. An action with no active rule is refused until one is set up.
                </span>
                <v-btn v-if="canManage && missingCount" color="primary" variant="flat" :prepend-icon="mdiPlus" @click="openStarter">
                    Create starter rules
                </v-btn>
            </div>
        </v-alert>

        <v-row>
            <template v-if="loading">
                <v-col v-for="n in 6" :key="n" cols="12" md="6" xl="4">
                    <v-card><v-skeleton-loader type="article" /></v-card>
                </v-col>
            </template>

            <v-col v-for="card in cards" v-else :key="card.action.value" cols="12" md="6" xl="4">
                <v-card class="h-100 d-flex flex-column">
                    <v-card-item class="pa-5 pb-3">
                        <v-card-title class="text-title-medium font-weight-bold text-primary">{{ card.action.label }}</v-card-title>
                        <v-card-subtitle v-if="card.rule">{{ card.rule.name }}</v-card-subtitle>
                        <template #append>
                            <div class="d-flex ga-1">
                                <v-chip v-if="card.rule" size="small" variant="outlined">v{{ card.rule.version }}</v-chip>
                                <v-chip
                                    size="small"
                                    variant="tonal"
                                    :color="!card.rule ? 'warning' : card.rule.is_active ? 'success' : 'default'"
                                >
                                    {{ !card.rule ? 'Not set up' : card.rule.is_active ? 'On' : 'Off' }}
                                </v-chip>
                            </div>
                        </template>
                    </v-card-item>

                    <v-card-text v-if="card.rule" class="px-5 flex-grow-1">
                        <div class="d-flex align-center ga-2 text-body-medium mb-4">
                            <v-icon :icon="mdiTrendingUp" size="18" color="secondary" />
                            {{ autoApproveText(card.rule) }}
                        </div>

                        <v-timeline side="end" density="compact" align="start" truncate-line="both" line-color="primary">
                            <v-timeline-item
                                v-for="step in card.rule.steps"
                                :key="step.id"
                                dot-color="primary"
                                size="x-small"
                                fill-dot
                            >
                                <div class="font-weight-medium">{{ step.sequence }}. {{ step.role_name }}</div>
                                <div v-if="step.sla_minutes" class="d-flex align-center ga-1 text-body-small text-medium-emphasis">
                                    <v-icon :icon="mdiClockOutline" size="14" />
                                    Within {{ formatMinutes(step.sla_minutes) }}<template v-if="step.escalate_to_role_name">, then {{ step.escalate_to_role_name }}</template>
                                </div>
                            </v-timeline-item>
                        </v-timeline>
                    </v-card-text>

                    <v-card-text v-else class="px-5 flex-grow-1 text-body-medium text-medium-emphasis">
                        No rule yet, so {{ card.action.label.toLowerCase() }} is refused. Set one up to choose who approves it.
                    </v-card-text>

                    <v-divider />
                    <v-card-actions class="px-5">
                        <span v-if="card.rule" class="text-body-small text-medium-emphasis">Changed {{ timeAgo(card.rule.updated_at) }}</span>
                        <v-spacer />
                        <v-btn
                            v-if="canManage"
                            color="primary"
                            :variant="card.rule ? 'text' : 'flat'"
                            :prepend-icon="card.rule ? mdiPencilOutline : mdiPlus"
                            @click="openDialog(card)"
                        >
                            {{ card.rule ? 'Edit' : 'Set up' }}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>

        <ApprovalRuleDialog v-model="dialogOpen" :action="dialogAction" :rule="dialogRule" :roles="roles" @saved="load" />

        <v-dialog v-model="starterOpen" max-width="480">
            <v-card>
                <v-card-title class="pa-5 pb-2 text-title-large font-weight-bold text-primary">Create starter rules</v-card-title>
                <v-card-text class="pt-3">
                    <p class="text-body-medium mb-4">
                        Each of the {{ missingCount }} {{ missingCount === 1 ? 'action' : 'actions' }} with no rule gets one: a person with the role
                        below approves it, and nothing is approved automatically. You can change any rule afterwards.
                    </p>
                    <v-select
                        v-model="starterRoleId"
                        :items="roles"
                        item-title="name"
                        item-value="id"
                        label="Who approves"
                        :error-messages="starterError"
                    />
                </v-card-text>
                <v-card-actions class="px-5 pb-4">
                    <v-spacer />
                    <v-btn variant="text" @click="starterOpen = false">Cancel</v-btn>
                    <v-btn color="primary" variant="flat" :loading="starterSaving" :disabled="!starterRoleId" @click="createStarterRules">
                        Create {{ missingCount }} {{ missingCount === 1 ? 'rule' : 'rules' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
