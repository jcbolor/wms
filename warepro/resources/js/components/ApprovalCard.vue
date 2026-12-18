<script setup>
import { computed } from 'vue';
import { mdiCheck, mdiClockOutline, mdiClose } from '@mdi/js';
import { formatDateTime, timeAgo } from '../lib/format';

const props = defineProps({
    approval: { type: Object, required: true },
});

const statusColor = computed(() => ({ pending: 'warning', approved: 'success', auto_approved: 'success', rejected: 'error', cancelled: 'default' })[props.approval.status]);

function decisionFor(step) {
    return props.approval.decisions?.find((decision) => decision.step === step.sequence);
}
</script>

<template>
    <v-card>
        <v-card-item>
            <v-card-title class="text-title-medium font-weight-bold text-primary">Approval</v-card-title>
            <v-card-subtitle>{{ approval.action_label }} · rule v{{ approval.rule_version }}</v-card-subtitle>
            <template #append>
                <v-chip :color="statusColor" size="small" variant="tonal">{{ approval.status_label }}</v-chip>
            </template>
        </v-card-item>
        <v-card-text>
            <div v-if="approval.requested_by" class="text-body-medium text-medium-emphasis mb-3">
                Raised by {{ approval.requested_by.name }} {{ timeAgo(approval.created_at) }}
            </div>
            <v-timeline v-if="approval.status !== 'auto_approved'" side="end" density="compact" align="start" truncate-line="both">
                <v-timeline-item
                    v-for="step in approval.steps"
                    :key="step.sequence"
                    size="small"
                    :dot-color="decisionFor(step) ? (decisionFor(step).decision === 'approved' ? 'success' : 'error') : step.sequence === approval.current_step && approval.status === 'pending' ? 'warning' : 'grey-lighten-1'"
                    :icon="decisionFor(step) ? (decisionFor(step).decision === 'approved' ? mdiCheck : mdiClose) : mdiClockOutline"
                    fill-dot
                >
                    <div class="font-weight-medium">{{ step.sequence }}. {{ step.role_name }}</div>
                    <div v-if="decisionFor(step)" class="text-body-small">
                        {{ decisionFor(step).decision === 'approved' ? 'Approved' : 'Rejected' }} by {{ decisionFor(step).user?.name }}
                        <span :title="formatDateTime(decisionFor(step).created_at)">{{ timeAgo(decisionFor(step).created_at) }}</span>
                        <template v-if="decisionFor(step).escalated"> (escalated)</template>
                        <div v-if="decisionFor(step).comment" class="text-medium-emphasis">“{{ decisionFor(step).comment }}”</div>
                    </div>
                    <div v-else-if="step.sequence === approval.current_step && approval.status === 'pending'" class="text-body-small" :class="approval.overdue ? 'text-error' : 'text-medium-emphasis'">
                        {{ approval.overdue ? 'Overdue — can be escalated' : 'Waiting' }}
                    </div>
                </v-timeline-item>
            </v-timeline>
            <div v-else class="text-body-medium">Within the rule's limits, so no sign-off was needed.</div>
        </v-card-text>
    </v-card>
</template>
