<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { mdiArrowDown, mdiArrowUp, mdiClose, mdiDeleteOutline, mdiPlus } from '@mdi/js';
import http from '../../plugins/http';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage, validationErrors } from '../../lib/errors';
import { formatDecimal } from '../../lib/format';
import { useFieldErrors } from '../../composables/useFieldErrors';
import { useFormWindow } from '../../composables/useFormWindow';

const props = defineProps({
    action: { type: Object, default: null },
    rule: { type: Object, default: null },
    roles: { type: Array, required: true },
});
const open = defineModel({ type: Boolean });
const { card, remember, onUpdate, onClickOutside } = useFormWindow(open);
const emit = defineEmits(['saved']);

const notify = useNotifyStore();
const { xs } = useDisplay();

const form = reactive({ name: '', is_active: true, auto_approve_max_quantity: '', auto_approve_max_value: '', steps: [] });
const errors = useFieldErrors(form);
const saving = ref(false);
const editing = computed(() => props.rule !== null);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    errors.value = {};
    Object.assign(form, {
        name: props.rule?.name ?? `${props.action?.label} approval`,
        is_active: props.rule?.is_active ?? true,
        auto_approve_max_quantity: formatDecimal(props.rule?.auto_approve_max_quantity),
        auto_approve_max_value: formatDecimal(props.rule?.auto_approve_max_value),
        steps: props.rule?.steps.map((step) => ({
            role_id: step.role_id,
            sla_hours: step.sla_minutes ? step.sla_minutes / 60 : '',
            escalate_to_role_id: step.escalate_to_role_id,
        })) ?? [{ role_id: null, sla_hours: '', escalate_to_role_id: null }],
    });
});

function addStep() {
    form.steps.push({ role_id: null, sla_hours: '', escalate_to_role_id: null });
}

function moveStep(index, offset) {
    const [step] = form.steps.splice(index, 1);
    form.steps.splice(index + offset, 0, step);
}

function stepError(index, field) {
    return errors.value[`steps.${index}.${field}`];
}

async function save() {
    saving.value = true;
    errors.value = {};

    const payload = {
        name: form.name,
        is_active: form.is_active,
        auto_approve_max_quantity: form.auto_approve_max_quantity === '' ? null : form.auto_approve_max_quantity,
        auto_approve_max_value: form.auto_approve_max_value === '' ? null : form.auto_approve_max_value,
        steps: form.steps.map((step) => ({
            role_id: step.role_id,
            sla_minutes: step.sla_hours === '' || step.sla_hours === null ? null : Math.round(Number(step.sla_hours) * 60),
            escalate_to_role_id: step.escalate_to_role_id || null,
        })),
    };

    try {
        if (editing.value) {
            await http.put(`/api/approval-rules/${props.rule.id}`, payload);
        } else {
            await http.post('/api/approval-rules', { ...payload, action: props.action.value });
        }

        notify.success(`${form.name} was saved.`);
        open.value = false;
        emit('saved');
    } catch (error) {
        errors.value = validationErrors(error);
        if (!Object.keys(errors.value).length) {
            notify.error(errorMessage(error));
        }
    } finally {
        saving.value = false;
    }
}

async function remove() {
    const confirmed = await confirm({
        title: `Delete ${props.rule.name}?`,
        text: `${props.action.label} will have no approval rule, so WarePro will refuse it until a new rule is set up.`,
        confirmText: 'Delete rule',
        color: 'error',
    });

    if (!confirmed) {
        return;
    }

    try {
        await http.delete(`/api/approval-rules/${props.rule.id}`);
        notify.success(`${props.rule.name} was deleted.`);
        open.value = false;
        emit('saved');
    } catch (error) {
        notify.error(errorMessage(error));
    }
}
</script>

<template>
    <v-dialog :model-value="open" max-width="760" :fullscreen="xs" @update:model-value="onUpdate" @click:outside="onClickOutside">
        <v-card ref="card" :rounded="xs ? 0 : 'lg'" @pointerdown.capture="remember" @keydown.capture="remember">
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-title-large font-weight-bold text-primary">{{ action?.label }}</v-card-title>
                <v-card-subtitle>
                    {{ editing ? `Saving creates version ${rule.version + 1}. Requests already decided keep their version.` : 'Set who approves this action.' }}
                </v-card-subtitle>
                <template #append>
                    <v-btn :icon="mdiClose" variant="text" size="small" @click="open = false" />
                </template>
            </v-card-item>

            <v-card-text class="px-6">
                <v-form id="approval-rule-form" @submit.prevent="save">
                    <v-row>
                        <v-col cols="12" sm="8">
                            <v-text-field v-model="form.name" label="Rule name" :error-messages="errors.name" />
                        </v-col>
                        <v-col cols="12" sm="4" class="d-flex align-center">
                            <v-switch v-model="form.is_active" label="Rule is on" hide-details />
                        </v-col>
                    </v-row>

                    <div class="text-title-small font-weight-bold text-primary mb-1">Automatic approval</div>
                    <p class="text-body-medium text-medium-emphasis mb-4">
                        Approve without anyone signing off when the action is within every limit you set.
                        Leave both empty to always require approval.
                    </p>
                    <v-row>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.auto_approve_max_quantity"
                                label="Up to quantity"
                                type="number"
                                min="0"
                                inputmode="decimal"
                                :error-messages="errors.auto_approve_max_quantity"
                            />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field
                                v-model="form.auto_approve_max_value"
                                label="Up to stock value"
                                type="number"
                                min="0"
                                inputmode="decimal"
                                :error-messages="errors.auto_approve_max_value"
                            />
                        </v-col>
                    </v-row>

                    <div class="d-flex align-center mt-2 mb-1">
                        <div class="text-title-small font-weight-bold text-primary">Approval steps</div>
                        <v-spacer />
                        <v-btn variant="tonal" color="primary" size="small" :prepend-icon="mdiPlus" :disabled="form.steps.length >= 10" @click="addStep">
                            Add step
                        </v-btn>
                    </div>
                    <p class="text-body-medium text-medium-emphasis mb-4">
                        Steps run in order. Nobody can approve their own request, or two steps of the same request.
                    </p>
                    <v-alert v-if="errors.steps" type="error" variant="tonal" density="compact" class="mb-4">{{ errors.steps[0] }}</v-alert>

                    <v-sheet v-for="(step, index) in form.steps" :key="index" border rounded="lg" class="pa-4 mb-3">
                        <div class="d-flex align-center mb-3">
                            <v-avatar color="primary" size="28" class="text-body-small font-weight-bold mr-3">{{ index + 1 }}</v-avatar>
                            <span class="font-weight-medium">Step {{ index + 1 }}</span>
                            <v-spacer />
                            <v-btn :icon="mdiArrowUp" variant="text" size="small" :disabled="index === 0" @click="moveStep(index, -1)" />
                            <v-btn :icon="mdiArrowDown" variant="text" size="small" :disabled="index === form.steps.length - 1" @click="moveStep(index, 1)" />
                            <v-btn :icon="mdiDeleteOutline" variant="text" size="small" color="error" :disabled="form.steps.length === 1" @click="form.steps.splice(index, 1)" />
                        </div>
                        <v-row dense>
                            <v-col cols="12" md="5">
                                <v-select
                                    v-model="step.role_id"
                                    :items="roles"
                                    item-title="name"
                                    item-value="id"
                                    label="Approved by"
                                    :error-messages="stepError(index, 'role_id')"
                                />
                            </v-col>
                            <v-col cols="12" sm="5" md="3">
                                <v-text-field
                                    v-model="step.sla_hours"
                                    label="Time limit"
                                    suffix="hours"
                                    type="number"
                                    min="0"
                                    inputmode="decimal"
                                    :error-messages="stepError(index, 'sla_minutes')"
                                />
                            </v-col>
                            <v-col cols="12" sm="7" md="4">
                                <v-select
                                    v-model="step.escalate_to_role_id"
                                    :items="roles.filter((role) => role.id !== step.role_id)"
                                    item-title="name"
                                    item-value="id"
                                    label="Then escalate to"
                                    clearable
                                    :disabled="!step.sla_hours"
                                    :hint="step.sla_hours ? '' : 'Set a time limit first.'"
                                    persistent-hint
                                    :error-messages="stepError(index, 'escalate_to_role_id')"
                                />
                            </v-col>
                        </v-row>
                    </v-sheet>
                </v-form>
            </v-card-text>

            <v-card-actions class="pa-6 pt-2">
                <v-btn v-if="editing" color="error" variant="text" :prepend-icon="mdiDeleteOutline" @click="remove">Delete rule</v-btn>
                <v-spacer />
                <v-btn variant="text" @click="open = false">Cancel</v-btn>
                <v-btn type="submit" form="approval-rule-form" color="primary" variant="flat" :loading="saving">Save rule</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
