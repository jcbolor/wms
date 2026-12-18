<script setup>
import { computed } from 'vue';
import { mdiArrowRight } from '@mdi/js';
import PageHeader from '../components/PageHeader.vue';
import { useAuthStore } from '../stores/auth';
import { navigation } from '../layouts/navigation';

const auth = useAuthStore();

const shortcuts = computed(() => navigation
    .flatMap((section) => section.items)
    .filter((item) => item.description && (!item.permission || auth.canAny([item.permission].flat()))));

const greeting = computed(() => {
    const hour = new Date().getHours();

    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
});
</script>

<template>
    <div>
        <PageHeader
            :title="`${greeting}, ${auth.user?.name.split(' ')[0]}`"
            :subtitle="`Signed in to ${auth.user?.customer.name}`"
        />

        <v-row v-if="shortcuts.length">
            <v-col v-for="item in shortcuts" :key="item.title" cols="12" sm="6" xl="3">
                <v-card :to="item.to" class="h-100 pa-2" hover>
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="primary" variant="tonal" rounded="lg" size="44">
                                <v-icon :icon="item.icon" />
                            </v-avatar>
                        </template>
                        <v-card-title class="text-subtitle-1 font-weight-bold text-primary">{{ item.title }}</v-card-title>
                    </v-card-item>
                    <v-card-text class="text-medium-emphasis">{{ item.description }}</v-card-text>
                    <v-card-actions>
                        <v-btn color="primary" variant="text" :append-icon="mdiArrowRight">Open</v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>

        <v-card v-else class="pa-6">
            <v-empty-state
                title="Warehouse screens are on the way"
                text="Receiving, moves, picking and counts will appear here as they are built."
            />
        </v-card>
    </div>
</template>
