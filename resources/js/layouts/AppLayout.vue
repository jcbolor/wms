<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import { mdiLogout, mdiViewDashboardOutline } from '@mdi/js';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const { mobile } = useDisplay();

const drawer = ref(!mobile.value);
const title = computed(() => route.meta.title ?? 'WarePro');

const navItems = [
    { title: 'Dashboard', icon: mdiViewDashboardOutline, to: { name: 'dashboard' } },
];

async function signOut() {
    await auth.signOut();
    await router.push({ name: 'login' });
}
</script>

<template>
    <v-navigation-drawer v-model="drawer" :temporary="mobile">
        <v-list-item
            :title="auth.user?.customer.name"
            :subtitle="auth.user?.name"
            class="py-4"
        />
        <v-divider />
        <v-list nav density="comfortable">
            <v-list-item
                v-for="item in navItems"
                :key="item.title"
                :to="item.to"
                :prepend-icon="item.icon"
                :title="item.title"
            />
        </v-list>
        <template #append>
            <div class="pa-2">
                <v-btn block variant="tonal" :prepend-icon="mdiLogout" @click="signOut">Sign out</v-btn>
            </div>
        </template>
    </v-navigation-drawer>

    <v-app-bar color="primary" density="comfortable">
        <v-app-bar-nav-icon @click="drawer = !drawer" />
        <v-app-bar-title>{{ title }}</v-app-bar-title>
    </v-app-bar>

    <v-main>
        <v-container fluid>
            <router-view />
        </v-container>
    </v-main>
</template>
