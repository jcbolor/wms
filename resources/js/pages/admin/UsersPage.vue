<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { mdiAccountOffOutline, mdiAccountPlusOutline, mdiAccountReactivateOutline, mdiDotsVertical, mdiMagnify, mdiPencilOutline } from '@mdi/js';
import PageHeader from '../../components/PageHeader.vue';
import UserDialog from '../../components/users/UserDialog.vue';
import http from '../../plugins/http';
import { useAuthStore } from '../../stores/auth';
import { useNotifyStore } from '../../stores/notify';
import { confirm } from '../../composables/useConfirm';
import { errorMessage } from '../../lib/errors';
import { formatDateTime, initials, timeAgo } from '../../lib/format';

const auth = useAuthStore();
const notify = useNotifyStore();
const canManage = computed(() => auth.can('users.manage'));

const headers = [
    { title: 'User', key: 'name', sortable: true },
    { title: 'Roles', key: 'roles', sortable: false },
    { title: 'Status', key: 'is_active', sortable: false, width: 120 },
    { title: 'Last sign-in', key: 'last_login_at', sortable: true, width: 170 },
    { title: '', key: 'actions', sortable: false, align: 'end', width: 64 },
];

const users = ref([]);
const total = ref(0);
const loading = ref(false);
const roles = ref([]);
// Search results in the top bar open this page already filtered (?search=email).
const filters = reactive({ search: useRoute().query.search ?? '', status: 'all', role_id: null });
const page = ref(1);
const itemsPerPage = ref(25);
const sortBy = ref([{ key: 'name', order: 'asc' }]);

const dialogOpen = ref(false);
const editingUser = ref(null);

async function load() {
    loading.value = true;

    try {
        const sort = sortBy.value[0];
        const { data } = await http.get('/api/users', {
            params: {
                page: page.value,
                per_page: itemsPerPage.value,
                search: filters.search || undefined,
                status: filters.status === 'all' ? undefined : filters.status,
                role_id: filters.role_id ?? undefined,
                sort_by: sort?.key,
                sort_desc: sort?.order === 'desc' ? 1 : 0,
            },
        });
        users.value = data.data;
        total.value = data.meta.total;
    } catch (error) {
        notify.error(errorMessage(error));
    } finally {
        loading.value = false;
    }
}

/** Back to the first page; the table reloads on the page change, or we reload directly. */
function reload() {
    if (page.value !== 1) {
        page.value = 1;
    } else {
        load();
    }
}

let searchTimer;
watch(() => filters.search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reload, 300);
});
watch(() => [filters.status, filters.role_id], reload);

function openDialog(user = null) {
    editingUser.value = user;
    dialogOpen.value = true;
}

async function toggleActive(user) {
    const deactivating = user.is_active;
    const confirmed = await confirm({
        title: deactivating ? `Deactivate ${user.name}?` : `Reactivate ${user.name}?`,
        text: deactivating
            ? 'They will be signed out and cannot sign in again until reactivated. Their history stays in the audit log.'
            : 'They will be able to sign in again with their current password.',
        confirmText: deactivating ? 'Deactivate' : 'Reactivate',
        color: deactivating ? 'error' : 'primary',
    });

    if (!confirmed) {
        return;
    }

    try {
        await http.put(`/api/users/${user.id}`, { is_active: !user.is_active });
        notify.success(deactivating ? `${user.name} was deactivated.` : `${user.name} was reactivated.`);
        await load();
    } catch (error) {
        notify.error(errorMessage(error));
    }
}

onMounted(async () => {
    if (canManage.value || auth.can('roles.view')) {
        const { data } = await http.get('/api/roles');
        roles.value = data.data;
    }
});
</script>

<template>
    <div>
        <PageHeader title="Users" :subtitle="`People who can sign in to ${auth.user?.customer.name}.`">
            <template #actions>
                <v-btn v-if="canManage" color="primary" :prepend-icon="mdiAccountPlusOutline" @click="openDialog()">
                    Add user
                </v-btn>
            </template>
        </PageHeader>

        <v-card>
            <div class="d-flex flex-wrap align-center ga-3 pa-4">
                <v-text-field
                    v-model="filters.search"
                    :prepend-inner-icon="mdiMagnify"
                    placeholder="Search name or email"
                    density="compact"
                    hide-details
                    clearable
                    style="min-width: 240px; max-width: 360px"
                />
                <v-btn-toggle v-model="filters.status" mandatory density="compact" variant="outlined" color="primary" divided rounded="lg">
                    <v-btn value="all">All</v-btn>
                    <v-btn value="active">Active</v-btn>
                    <v-btn value="inactive">Inactive</v-btn>
                </v-btn-toggle>
                <v-select
                    v-if="roles.length"
                    v-model="filters.role_id"
                    :items="roles"
                    item-title="name"
                    item-value="id"
                    placeholder="Any role"
                    density="compact"
                    hide-details
                    clearable
                    style="min-width: 200px; max-width: 260px"
                />
            </div>
            <v-divider />

            <v-data-table-server
                v-model:page="page"
                v-model:items-per-page="itemsPerPage"
                v-model:sort-by="sortBy"
                must-sort
                :headers="headers"
                :items="users"
                :items-length="total"
                :loading="loading"
                :items-per-page-options="[10, 25, 50, 100]"
                mobile-breakpoint="sm"
                @update:options="load"
                @click:row="(_, { item }) => canManage && openDialog(item)"
            >
                <template #[`item.name`]="{ item }">
                    <div class="d-flex align-center ga-3 py-2">
                        <v-avatar :color="item.is_active ? 'primary' : 'grey-lighten-1'" variant="tonal" size="36" class="text-body-small font-weight-bold">
                            {{ initials(item.name) }}
                        </v-avatar>
                        <div>
                            <div class="font-weight-medium">
                                <span :class="{ 'doc-link': canManage }">{{ item.name }}</span>
                                <v-chip v-if="item.id === auth.user?.id" size="x-small" class="ml-1">You</v-chip>
                            </div>
                            <div class="text-body-small text-medium-emphasis">{{ item.email }}</div>
                        </div>
                    </div>
                </template>

                <template #[`item.roles`]="{ item }">
                    <div class="d-flex flex-wrap ga-1">
                        <v-chip v-for="role in item.roles" :key="role.id" size="small" color="primary" variant="tonal">{{ role.name }}</v-chip>
                        <span v-if="!item.roles.length" class="text-body-small text-medium-emphasis">No roles</span>
                    </div>
                </template>

                <template #[`item.is_active`]="{ item }">
                    <v-chip :color="item.is_active ? 'success' : 'default'" size="small" variant="tonal">
                        {{ item.is_active ? 'Active' : 'Inactive' }}
                    </v-chip>
                </template>

                <template #[`item.last_login_at`]="{ item }">
                    <span v-if="item.last_login_at" :title="formatDateTime(item.last_login_at)">{{ timeAgo(item.last_login_at) }}</span>
                    <span v-else class="text-medium-emphasis">Never</span>
                </template>

                <template #[`item.actions`]="{ item }">
                    <v-menu v-if="canManage" location="bottom end">
                        <template #activator="{ props }">
                            <v-btn v-bind="props" :icon="mdiDotsVertical" variant="text" size="small" @click.stop />
                        </template>
                        <v-list density="compact" min-width="180">
                            <v-list-item :prepend-icon="mdiPencilOutline" title="Edit" @click="openDialog(item)" />
                            <v-list-item
                                v-if="item.id !== auth.user?.id"
                                :prepend-icon="item.is_active ? mdiAccountOffOutline : mdiAccountReactivateOutline"
                                :title="item.is_active ? 'Deactivate' : 'Reactivate'"
                                :base-color="item.is_active ? 'error' : undefined"
                                @click="toggleActive(item)"
                            />
                        </v-list>
                    </v-menu>
                </template>

                <template #no-data>
                    <v-empty-state
                        title="No users match"
                        text="Try a different search or clear the filters."
                        class="py-10"
                    />
                </template>
            </v-data-table-server>
        </v-card>

        <UserDialog v-model="dialogOpen" :user="editingUser" :roles="roles" @saved="load" />
    </div>
</template>
