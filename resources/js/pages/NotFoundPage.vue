<template>
    <v-main>
        <v-empty-state
            headline="404"
            title="Page not found"
            text="The page you are looking for does not exist."
        >
            <template #actions>
                <v-btn color="primary" :to="{ name: 'dashboard' }">Go to dashboard</v-btn>
            </template>
        </v-empty-state>
    </v-main>
</template>
