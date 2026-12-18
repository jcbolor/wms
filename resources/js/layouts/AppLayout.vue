<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import { mdiChevronDoubleLeft, mdiChevronDoubleRight, mdiChevronRight, mdiLogout, mdiWarehouse } from '@mdi/js';
import { useAuthStore } from '../stores/auth';
import { useInboxStore } from '../stores/inbox';
import { initials } from '../lib/format';
import { navigation } from './navigation';

const auth = useAuthStore();
const inbox = useInboxStore();

// Keep the approvals badge current while the app is open.
inbox.refresh();
const inboxTimer = setInterval(() => inbox.refresh(), 60_000);
onBeforeUnmount(() => clearInterval(inboxTimer));
const route = useRoute();
const router = useRouter();
const { mdAndUp } = useDisplay();

// null lets Vuetify decide: open beside the content on wide screens, closed over it on narrow ones.
const drawer = ref(null);
const rail = ref(false);

const sections = computed(() => navigation
    .map((section) => ({ ...section, items: section.items.filter((item) => !item.permission || auth.canAny([item.permission].flat())) }))
    .filter((section) => section.items.length > 0));

async function signOut() {
    await auth.signOut();
    await router.push({ name: 'login' });
}
</script>

<template>
    <v-navigation-drawer
        v-model="drawer"
        :rail="rail && mdAndUp"
        mobile-breakpoint="md"
        color="primary"
        width="268"
        border="0"
    >
        <div class="d-flex align-center ga-3 px-4 py-5">
            <v-avatar color="white" rounded="lg" size="40">
                <v-icon :icon="mdiWarehouse" color="primary" />
            </v-avatar>
            <div v-if="!rail || !mdAndUp" class="overflow-hidden">
                <div class="text-subtitle-1 font-weight-bold">WarePro</div>
            </div>
        </div>

        <div v-if="!rail || !mdAndUp" class="mx-3 mb-2 px-3 py-2 rounded-lg" style="background: rgba(255, 255, 255, 0.08)">
            <div class="text-uppercase font-weight-bold" style="font-size: 0.65rem; letter-spacing: 0.08em; opacity: 0.6">Company</div>
            <div class="text-body-2 font-weight-medium text-truncate">{{ auth.user?.customer.name }}</div>
        </div>

        <v-list nav class="app-nav" color="white" density="comfortable">
            <template v-for="section in sections" :key="section.title">
                <v-list-subheader v-if="!rail || !mdAndUp" class="text-uppercase text-caption font-weight-bold" style="color: rgba(255, 255, 255, 0.6)">
                    {{ section.title }}
                </v-list-subheader>
                <v-list-item
                    v-for="item in section.items"
                    :key="item.title"
                    :to="item.to"
                    :prepend-icon="item.icon"
                    :title="item.title"
                    rounded="lg"
                >
                    <template v-if="item.badge === 'inbox' && inbox.count" #append>
                        <v-badge :content="inbox.count" color="warning" inline />
                    </template>
                </v-list-item>
            </template>
        </v-list>

        <template v-if="mdAndUp" #append>
            <div class="pa-2">
                <v-btn
                    block
                    variant="text"
                    color="white"
                    :prepend-icon="rail ? undefined : mdiChevronDoubleLeft"
                    :icon="rail ? mdiChevronDoubleRight : undefined"
                    @click="rail = !rail"
                >
                    <template v-if="!rail">Collapse</template>
                </v-btn>
            </div>
        </template>
    </v-navigation-drawer>

    <v-app-bar flat border="b" color="surface" height="64">
        <v-app-bar-nav-icon v-if="!mdAndUp" color="primary" @click="drawer = !drawer" />

        <div class="d-flex align-center ga-1 ml-4 text-body-1 overflow-hidden">
            <template v-if="route.meta.section">
                <span class="text-medium-emphasis d-none d-sm-inline">{{ route.meta.section }}</span>
                <v-icon :icon="mdiChevronRight" size="18" class="text-medium-emphasis d-none d-sm-inline" />
            </template>
            <span class="font-weight-medium text-primary text-truncate">{{ route.meta.title }}</span>
        </div>

        <v-spacer />

        <v-menu location="bottom end" offset="8">
            <template #activator="{ props }">
                <v-btn v-bind="props" variant="text" class="mr-2 px-2" height="48">
                    <v-avatar color="primary" size="36" class="text-body-2 font-weight-bold">
                        {{ initials(auth.user?.name) }}
                    </v-avatar>
                    <div class="d-none d-sm-flex flex-column align-start ml-3" style="line-height: 1.2">
                        <span class="text-body-2 font-weight-medium">{{ auth.user?.name }}</span>
                        <span class="text-caption text-medium-emphasis">{{ auth.user?.roles.join(', ') || 'No role' }}</span>
                    </div>
                </v-btn>
            </template>

            <v-card min-width="280">
                <v-card-item>
                    <v-card-title class="text-body-1 font-weight-bold">{{ auth.user?.name }}</v-card-title>
                    <v-card-subtitle>{{ auth.user?.email }}</v-card-subtitle>
                </v-card-item>
                <v-card-text class="pt-0">
                    <div class="text-caption text-medium-emphasis mb-2">{{ auth.user?.customer.name }}</div>
                    <div class="d-flex flex-wrap ga-1">
                        <v-chip v-for="role in auth.user?.roles" :key="role" size="small" color="primary" variant="tonal">
                            {{ role }}
                        </v-chip>
                    </div>
                </v-card-text>
                <v-divider />
                <v-list density="compact">
                    <v-list-item :prepend-icon="mdiLogout" title="Sign out" @click="signOut" />
                </v-list>
            </v-card>
        </v-menu>
    </v-app-bar>

    <v-main>
        <v-container fluid class="pa-4 pa-md-8" style="max-width: 1440px">
            <router-view v-slot="{ Component }">
                <v-fade-transition mode="out-in">
                    <component :is="Component" />
                </v-fade-transition>
            </router-view>
        </v-container>
    </v-main>
</template>
