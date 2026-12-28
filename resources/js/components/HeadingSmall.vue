<script setup lang="ts">
interface Props {
    title: string;
    description?: string;
}

defineProps<Props>();
</script>

<template>
    <header class="lc-section">
        <div class="lc-section__head">
            <div class="lc-section__cap"></div>
            <h2 class="lc-section__title">{{ title }}</h2>
            <div class="lc-section__rule"></div>
        </div>
        <p v-if="description" class="text-ink-muted">
            {{ description }}
        </p>
    </header>
</template>
