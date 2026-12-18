<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { mdiDeleteOutline, mdiPlus, mdiShieldAccountOutline } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage, validationErrors } from '../../lib/errors';
import { useFieldErrors } from '../../composables/useFieldErrors';

const auth = useAuthStore();
const notify = useNotifyStore();
const canManage = computed(() => auth.can('roles.manage'));

const roles = ref([]);
const permissions = ref([]);
const loading = ref(true);
const saving = ref(false);
const selectedId = ref(null);
const draft = reactive({ id: null, name: '', description: '', permission_ids: [] });
const errors = useFieldErrors(draft);
const original = ref('');

const groups = computed(() => {
    const byGroup = new Map();
    for (const permission of permissions.value) {
        byGroup.set(permission.group, [...(byGroup.get(permission.group) ?? []), permission]);
    }
    return [...byGroup].map(([name, items]) => ({ name, items }));
});

const isNew = computed(() => draft.id === null);
const dirty = computed(() => JSON.stringify(snapshot()) !== original.value);
const editorVisible = computed(() => selectedId.value !== null);

function snapshot() {
    return { name: draft.name, description: draft.description ?? '', permission_ids: [...draft.permission_ids].sort((a, b) => a - b) };
}

function select(role) {
    selectedId.value = role?.id ?? 'new';
    errors.value = {};
    Object.assign(draft, {
        id: role?.id ?? null,
        name: role?.name ?? '',
        description: role?.description ?? '',
        permission_ids: [...(role?.permission_ids ?? [])],
    });
    original.value = JSON.stringify(snapshot());
}

function toggleGroup(group, enabled) {
    const ids = group.items.map((permission) => permission.id);
    draft.permission_ids = enabled
        ? [...new Set([...draft.permission_ids, ...ids])]
        : draft.permission_ids.filter((id) => !ids.includes(id));
}

function groupState(group) {
    const held = group.items.filter((permission) => draft.permission_ids.includes(permission.id)).length;
    return { all: held === group.items.length, some: held > 0 && held < group.items.length };
}

async function load(selectId = null) {
    const [rolesResponse, permissionsResponse] = await Promise.all([
        http.get('/api/roles'),
        permissions.value.length ? Promise.resolve(null) : http.get('/api/permissions'),
    ]);
    roles.value = rolesResponse.data.data;
    if (permissionsResponse) {
        permissions.value = permissionsResponse.data.data;
    }

    const target = roles.value.find((role) => role.id === (selectId ?? selectedId.value)) ?? roles.value[0];
    select(target);
}

async function save() {
    saving.value = true;
    errors.value = {};

    try {
        const payload = { name: draft.name, description: draft.description, permission_ids: draft.permission_ids };
        const { data } = isNew.value
            ? await http.post('/api/roles', payload)
            : await http.put(`/api/roles/${draft.id}`, payload);

        notify.success(`${data.data.name} was saved.`);
        await load(data.data.id);
        if (draft.id && auth.user?.roles.includes(data.data.name)) {
            await auth.fetchUser();
        }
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
        title: `Delete ${draft.name}?`,
        text: 'The role is removed for good. Users and approval rules must not be using it.',
        confirmText: 'Delete role',
        color: 'error',
    });

    if (!confirmed) {
        return;
    }

    try {
        await http.delete(`/api/roles/${draft.id}`);
        notify.success(`${draft.name} was deleted.`);
        selectedId.value = null;
        await load();
    } catch (error) {
        notify.error(errorMessage(error));
    }
}

onMounted(async () => {
    try {
        await load();
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <div>
        <PageHeader title="Roles & permissions" subtitle="A role is a set of permissions. Give people roles on the Users page.">
            <template #actions>
                <v-btn v-if="canManage" color="primary" :prepend-icon="mdiPlus" @click="select(null)">New role</v-btn>
            </template>
        </PageHeader>

        <v-row>
            <v-col cols="12" md="4" lg="3">
                <v-card>
                    <v-skeleton-loader v-if="loading" type="list-item-two-line@4" />
                    <v-list v-else color="primary" class="py-2" density="comfortable">
                        <v-list-item
                            v-for="role in roles"
                            :key="role.id"
                            :active="selectedId === role.id"
                            :title="role.name"
                            :subtitle="`${role.users_count} ${role.users_count === 1 ? 'user' : 'users'} · ${role.permission_ids.length} permissions`"
                            rounded="lg"
                            class="mx-2"
                            @click="select(role)"
                        />
                        <v-list-item
                            v-if="selectedId === 'new'"
                            active
                            :title="draft.name || 'New role'"
                            subtitle="Not saved yet"
                            rounded="lg"
                            class="mx-2"
                        />
                    </v-list>
                </v-card>
            </v-col>

            <v-col cols="12" md="8" lg="9">
                <v-card v-if="loading">
                    <v-skeleton-loader type="article, list-item@4" />
                </v-card>

                <v-card v-else-if="editorVisible">
                    <v-card-item class="pa-6 pb-0">
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" rounded="lg" size="44">
                                <v-icon :icon="mdiShieldAccountOutline" />
                            </v-avatar>
                        </template>
                        <v-card-title class="text-title-large font-weight-bold text-primary">{{ isNew ? 'New role' : draft.name }}</v-card-title>
                        <template #append>
                            <v-chip v-if="dirty && canManage" color="warning" size="small" variant="tonal">Unsaved changes</v-chip>
                        </template>
                    </v-card-item>

                    <v-card-text class="pa-6">
                        <v-row>
                            <v-col cols="12" sm="5">
                                <v-text-field v-model="draft.name" label="Role name" :readonly="!canManage" :error-messages="errors.name" />
                            </v-col>
                            <v-col cols="12" sm="7">
                                <v-text-field v-model="draft.description" label="What this role is for" :readonly="!canManage" :error-messages="errors.description" />
                            </v-col>
                        </v-row>

                        <div class="text-title-small font-weight-bold text-primary mt-2 mb-3">Permissions</div>

                        <v-row dense>
                            <v-col v-for="group in groups" :key="group.name" cols="12" lg="6">
                                <v-sheet border rounded="lg" class="pa-4 h-100">
                                    <div class="d-flex align-center justify-space-between mb-1">
                                        <span class="font-weight-bold">{{ group.name }}</span>
                                        <v-checkbox-btn
                                            v-if="canManage"
                                            :model-value="groupState(group).all"
                                            :indeterminate="groupState(group).some"
                                            density="compact"
                                            @update:model-value="toggleGroup(group, $event)"
                                        />
                                    </div>
                                    <v-switch
                                        v-for="permission in group.items"
                                        :key="permission.id"
                                        v-model="draft.permission_ids"
                                        :value="permission.id"
                                        :label="permission.label"
                                        :readonly="!canManage"
                                        density="compact"
                                        hide-details
                                    />
                                </v-sheet>
                            </v-col>
                        </v-row>
                    </v-card-text>

                    <template v-if="canManage">
                        <v-divider />
                        <v-card-actions class="pa-4 px-6">
                            <v-btn v-if="!isNew" color="error" variant="text" :prepend-icon="mdiDeleteOutline" @click="remove">Delete</v-btn>
                            <v-spacer />
                            <v-btn v-if="dirty" variant="text" @click="isNew ? load() : select(roles.find((role) => role.id === draft.id))">Discard</v-btn>
                            <v-btn color="primary" variant="flat" :loading="saving" :disabled="!dirty" @click="save">
                                {{ isNew ? 'Create role' : 'Save changes' }}
                            </v-btn>
                        </v-card-actions>
                    </template>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>
