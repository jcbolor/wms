<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import { mdiEye, mdiEyeOff } from '@mdi/js';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { errorMessage, validationErrors } from '../../lib/errors';
import { useFieldErrors } from '../../composables/useFieldErrors';
import { useFormWindow } from '../../composables/useFormWindow';

const props = defineProps({
    user: { type: Object, default: null },
    roles: { type: Array, required: true },
});
const open = defineModel({ type: Boolean });
const { card, remember, onUpdate, onClickOutside } = useFormWindow(open);
const emit = defineEmits(['saved']);

const auth = useAuthStore();
const notify = useNotifyStore();
const { xs } = useDisplay();

const form = reactive({ name: '', email: '', password: '', role_ids: [], is_active: true });
const errors = useFieldErrors(form);
const saving = ref(false);
const showPassword = ref(false);

const editing = computed(() => props.user !== null);
const isSelf = computed(() => props.user?.id === auth.user?.id);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    errors.value = {};
    showPassword.value = false;
    Object.assign(form, {
        name: props.user?.name ?? '',
        email: props.user?.email ?? '',
        password: '',
        role_ids: props.user?.roles.map((role) => role.id) ?? [],
        is_active: props.user?.is_active ?? true,
    });
});

async function save() {
    saving.value = true;
    errors.value = {};

    const payload = { ...form };
    if (editing.value && !payload.password) {
        delete payload.password;
    }

    try {
        if (editing.value) {
            await http.put(`/api/users/${props.user.id}`, payload);
        } else {
            await http.post('/api/users', payload);
        }

        notify.success(editing.value ? `${form.name} was updated.` : `${form.name} was added.`);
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
</script>

<template>
    <v-dialog :model-value="open" max-width="560" :fullscreen="xs" @update:model-value="onUpdate" @click:outside="onClickOutside">
        <v-card ref="card" :rounded="xs ? 0 : 'lg'" @pointerdown.capture="remember" @keydown.capture="remember">
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-title-large font-weight-bold text-primary">
                    {{ editing ? 'Edit user' : 'Add user' }}
                </v-card-title>
                <v-card-subtitle>
                    {{ editing ? 'Changes take effect at their next request.' : 'They sign in with this email and password.' }}
                </v-card-subtitle>
            </v-card-item>

            <v-card-text class="px-6">
                <v-form id="user-form" @submit.prevent="save">
                    <v-text-field v-model="form.name" label="Full name" :error-messages="errors.name" autofocus />
                    <v-text-field v-model="form.email" label="Email" type="email" :error-messages="errors.email" />
                    <v-text-field
                        v-model="form.password"
                        :label="editing ? 'New password' : 'Password'"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="new-password"
                        :hint="editing ? 'Leave blank to keep the current password.' : 'At least 8 characters.'"
                        persistent-hint
                        :append-inner-icon="showPassword ? mdiEyeOff : mdiEye"
                        :error-messages="errors.password"
                        class="mb-4"
                        @click:append-inner="showPassword = !showPassword"
                    />
                    <v-autocomplete
                        v-model="form.role_ids"
                        :items="roles"
                        item-title="name"
                        item-value="id"
                        label="Roles"
                        multiple
                        chips
                        closable-chips
                        clear-on-select
                        hint="Roles decide what this person can see and approve."
                        persistent-hint
                        :error-messages="errors.role_ids ?? errors['role_ids.0']"
                        class="mb-2"
                    />
                    <v-switch
                        v-model="form.is_active"
                        label="Can sign in"
                        :disabled="isSelf"
                        :hint="isSelf ? 'You cannot deactivate your own account.' : 'Switch off to block sign-in without deleting the user.'"
                        persistent-hint
                        :error-messages="errors.is_active"
                    />
                </v-form>
            </v-card-text>

            <v-card-actions class="pa-6 pt-2">
                <v-spacer />
                <v-btn variant="text" @click="open = false">Cancel</v-btn>
                <v-btn type="submit" form="user-form" color="primary" variant="flat" :loading="saving">
                    {{ editing ? 'Save changes' : 'Add user' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>
