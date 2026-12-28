<script setup lang="ts">
import { useId } from 'vue';

interface Props {
    title: string;
    count?: string;
}

defineProps<Props>();

const titleId = useId();
</script>

<template>
    <section class="lc-section" :aria-labelledby="titleId">
        <div class="lc-section__head">
            <div class="lc-section__cap"></div>
            <h2 :id="titleId" class="lc-section__title">{{ title }}</h2>
            <div class="lc-section__rule"></div>
            <span v-if="count" class="lc-section__count">{{ count }}</span>
            <slot name="actions" />
        </div>
        <slot />
    </section>
</template>
