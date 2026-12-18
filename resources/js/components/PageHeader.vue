<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <div class="d-flex flex-wrap align-center ga-3 mb-4">
        <div class="flex-grow-1">
            <h1 class="text-headline-small font-weight-bold text-primary">{{ title }}</h1>
            <p v-if="subtitle" class="text-body-medium text-medium-emphasis mb-0">{{ subtitle }}</p>
        </div>
        <div class="d-flex flex-wrap ga-2">
            <slot name="actions" />
        </div>
    </div>
</template>
