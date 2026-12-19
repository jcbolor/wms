<script setup>
import { mdiChevronRight } from '@mdi/js';

/**
 * The last cell of a list row that opens a record: an arrow on wide screens, "Open ›" on phones,
 * where each row is shown as a card.
 */
</script>

<template>
    <span class="row-open"><span class="row-open__label">Open</span><v-icon :icon="mdiChevronRight" size="20" /></span>
</template>
