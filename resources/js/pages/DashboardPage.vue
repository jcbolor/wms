<script setup>
import { computed, onMounted, ref } from 'vue';
import { mdiArrowRight, mdiCheckCircleOutline } from '@mdi/js';
import PageHeader from '../components/PageHeader.vue';
import http from '../plugins/http';
import { useAuthStore } from '../stores/auth';
import { navigation } from '../layouts/navigation';

const auth = useAuthStore();
const tiles = ref([]);
const loading = ref(true);

const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
});

const work = computed(() => tiles.value.filter((tile) => tile.count > 0));
const allClear = computed(() => !loading.value && work.value.length === 0);

const shortcuts = computed(() => navigation
    .flatMap((section) => section.items.map((item) => ({ ...item, section: section.title })))
    .filter((item) => item.to.name !== 'dashboard' && (!item.permission || auth.canAny([item.permission].flat()))));

onMounted(async () => {
    try {
        tiles.value = (await http.get('/api/dashboard')).data.data.tiles;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <div>
        <PageHeader :title="`${greeting}, ${auth.user?.name.split(' ')[0]}`" :subtitle="`${auth.user?.customer.name} · ${auth.user?.roles.join(', ') || 'no role yet'}`" />

        <div class="text-subtitle-2 font-weight-bold text-primary mb-3">Waiting for you</div>
        <v-row class="mb-6">
            <template v-if="loading">
                <v-col v-for="n in 4" :key="n" cols="6" md="3"><v-card><v-skeleton-loader type="heading, text" /></v-card></v-col>
            </template>
            <v-col v-else-if="allClear" cols="12">
                <v-card class="pa-6 d-flex align-center ga-4">
                    <v-icon :icon="mdiCheckCircleOutline" color="success" size="36" />
                    <div>
                        <div class="text-subtitle-1 font-weight-bold">All clear</div>
                        <div class="text-body-2 text-medium-emphasis">Nothing is waiting for you right now.</div>
                    </div>
                </v-card>
            </v-col>
            <v-col v-for="tile in work" v-else :key="tile.key" cols="6" md="4" xl="3">
                <v-card :to="{ name: tile.route }" hover class="h-100">
                    <v-card-text>
                        <div class="text-h4 font-weight-bold text-primary">{{ tile.count }}</div>
                        <div class="text-body-2 text-medium-emphasis mt-1">{{ tile.label }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <div class="text-subtitle-2 font-weight-bold text-primary mb-3">Go to</div>
        <v-row>
            <v-col v-for="item in shortcuts" :key="item.title" cols="12" sm="6" lg="4" xl="3">
                <v-card :to="item.to" hover class="h-100">
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" rounded="lg" size="40"><v-icon :icon="item.icon" /></v-avatar>
                        </template>
                        <v-card-title class="text-subtitle-1 font-weight-bold text-primary">{{ item.title }}</v-card-title>
                        <v-card-subtitle>{{ item.description ?? item.section }}</v-card-subtitle>
                        <template #append><v-icon :icon="mdiArrowRight" size="18" class="text-medium-emphasis" /></template>
                    </v-card-item>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>
