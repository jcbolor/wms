<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import {
    mdiChevronDoubleLeft, mdiChevronDoubleRight, mdiChevronDown, mdiLogout, mdiMagnify, mdiWarehouse, mdiWeatherNight, mdiWhiteBalanceSunny,
} from '@mdi/js';
import GlobalSearch from '../components/topbar/GlobalSearch.vue';
import NotificationsMenu from '../components/topbar/NotificationsMenu.vue';
import CalendarMenu from '../components/topbar/CalendarMenu.vue';
import { useAuthStore } from '../stores/auth';
import { useInboxStore } from '../stores/inbox';
import { useThemeMode } from '../composables/useThemeMode';
import { initials } from '../lib/format';
import { navigation } from './navigation';

const auth = useAuthStore();
const inbox = useInboxStore();
const router = useRouter();
const route = useRoute();

/** Highlight a section for its detail pages too (a receipt highlights Receiving). */
function isCurrent(item) {
    const path = router.resolve(item.to).path;
    return route.path === path || route.path.startsWith(`${path}/`);
}
const { mdAndUp, smAndUp } = useDisplay();
const { isDark, set: setTheme } = useThemeMode();

// null lets Vuetify decide: open beside the content on wide screens, closed over it on narrow ones.
const drawer = ref(null);
const rail = ref(false);
const searchOpen = ref(false);

const sections = computed(() => navigation
    .map((section) => ({ ...section, items: section.items.filter((item) => !item.permission || auth.canAny([item.permission].flat())) }))
    .filter((section) => section.items.length > 0));

const showCalendar = computed(() => auth.canAny(['stock_requests.view', 'stock_requests.create', 'picking.perform', 'packing.perform', 'dispatch.perform', 'deliveries.confirm']));

async function signOut() {
    await auth.signOut();
    await router.push({ name: 'login' });
}
</script>

<template>
    <v-navigation-drawer v-model="drawer" :rail="rail && mdAndUp" mobile-breakpoint="md" color="brand" width="272" border="0" class="app-drawer">
        <div class="d-flex align-center ga-3 px-4 pt-4 pb-3">
            <v-avatar color="highlight" rounded="lg" size="36">
                <v-icon :icon="mdiWarehouse" color="on-highlight" />
            </v-avatar>
            <span v-if="!rail || !mdAndUp" class="text-title-large font-weight-bold">WarePro</span>
        </div>

        <div v-if="!rail || !mdAndUp" class="mx-3 px-4 py-2 rounded-lg" style="background: rgba(255, 255, 255, 0.07)">
            <div class="text-label-small text-uppercase" style="opacity: 0.6; letter-spacing: 0.08em; line-height: 1.2">Company</div>
            <div class="text-body-medium font-weight-medium text-truncate">{{ auth.user?.customer.name }}</div>
        </div>

        <v-list nav class="app-nav px-3 pt-1" density="comfortable">
            <template v-for="section in sections" :key="section.title">
                <v-list-subheader v-if="!rail || !mdAndUp" class="app-nav-subheader text-label-small text-uppercase font-weight-bold" style="color: rgba(255, 255, 255, 0.5)">
                    {{ section.title }}
                </v-list-subheader>
                <v-list-item v-for="item in section.items" :key="item.title" :to="item.to" :active="isCurrent(item)" :prepend-icon="item.icon" :title="item.title" rounded="pill">
                    <template v-if="item.badge === 'inbox' && inbox.count" #append>
                        <v-badge :content="inbox.count" color="highlight" text-color="on-highlight" inline />
                    </template>
                </v-list-item>
            </template>
        </v-list>

        <template v-if="mdAndUp" #append>
            <div class="pa-3">
                <v-btn block variant="text" color="white" :prepend-icon="rail ? undefined : mdiChevronDoubleLeft" :icon="rail ? mdiChevronDoubleRight : undefined" @click="rail = !rail">
                    <template v-if="!rail">Collapse</template>
                </v-btn>
            </div>
        </template>
    </v-navigation-drawer>

    <v-app-bar flat color="surface" height="72" class="app-topbar">
        <v-app-bar-nav-icon v-if="!mdAndUp" @click="drawer = !drawer" />

        <div class="ml-2 ml-md-6 flex-grow-1 d-flex">
            <GlobalSearch v-if="smAndUp" />
            <v-btn v-else icon variant="text" rounded="circle" class="topbar-icon" aria-label="Search" @click="searchOpen = true"><v-icon :icon="mdiMagnify" /></v-btn>
        </div>

        <div class="d-flex align-center ga-2 mr-2 mr-md-4">
            <CalendarMenu v-if="showCalendar" />
            <NotificationsMenu />

            <div class="theme-switch d-none d-sm-flex">
                <v-btn icon size="small" rounded="circle" :variant="!isDark ? 'flat' : 'text'" :color="!isDark ? 'highlight' : undefined" aria-label="Light theme" @click="setTheme('light')">
                    <v-icon :icon="mdiWhiteBalanceSunny" size="18" />
                </v-btn>
                <v-btn icon size="small" rounded="circle" :variant="isDark ? 'flat' : 'text'" :color="isDark ? 'highlight' : undefined" aria-label="Dark theme" @click="setTheme('dark')">
                    <v-icon :icon="mdiWeatherNight" size="18" />
                </v-btn>
            </div>

            <v-menu location="bottom end" offset="8">
                <template #activator="{ props }">
                    <v-btn v-bind="props" variant="text" height="52" class="px-2" rounded="pill">
                        <v-avatar color="primary" size="38" class="text-label-large font-weight-bold">{{ initials(auth.user?.name) }}</v-avatar>
                        <div class="d-none d-md-flex flex-column align-start ml-3" style="line-height: 1.25">
                            <span class="text-body-medium font-weight-medium">{{ auth.user?.name }}</span>
                            <span class="text-body-small text-medium-emphasis">{{ auth.user?.roles.join(', ') || 'No role' }}</span>
                        </div>
                        <v-icon :icon="mdiChevronDown" size="18" class="ml-1 d-none d-md-inline" />
                    </v-btn>
                </template>

                <v-card rounded="xl" min-width="280">
                    <v-card-item>
                        <v-card-title class="text-title-medium font-weight-bold">{{ auth.user?.name }}</v-card-title>
                        <v-card-subtitle>{{ auth.user?.email }}</v-card-subtitle>
                    </v-card-item>
                    <v-card-text class="pt-0">
                        <div class="text-body-small text-medium-emphasis mb-2">{{ auth.user?.customer.name }}</div>
                        <div class="d-flex flex-wrap ga-1">
                            <v-chip v-for="role in auth.user?.roles" :key="role" size="small" color="primary" variant="tonal">{{ role }}</v-chip>
                        </div>
                    </v-card-text>
                    <v-divider />
                    <v-list density="compact" class="py-1">
                        <v-list-item class="d-sm-none" :prepend-icon="isDark ? mdiWhiteBalanceSunny : mdiWeatherNight" :title="isDark ? 'Light theme' : 'Dark theme'" @click="setTheme(isDark ? 'light' : 'dark')" />
                        <v-list-item :prepend-icon="mdiLogout" title="Sign out" @click="signOut" />
                    </v-list>
                </v-card>
            </v-menu>
        </div>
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

    <v-dialog v-model="searchOpen" fullscreen transition="dialog-bottom-transition">
        <v-card>
            <v-card-item>
                <v-card-title class="text-title-medium font-weight-bold">Search</v-card-title>
                <template #append><v-btn variant="text" @click="searchOpen = false">Close</v-btn></template>
            </v-card-item>
            <v-card-text><GlobalSearch block autofocus @navigated="searchOpen = false" /></v-card-text>
        </v-card>
    </v-dialog>
</template>
