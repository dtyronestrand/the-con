<script setup lang="ts">
import Frame from '@/components/lcars/Frame.vue';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
    }>(),
    { title: '' },
);
</script>

<template>
    <Frame :title="title">
        <div class="flex w-full max-w-[440px] flex-col gap-6">
            <p v-if="description" class="text-ink">{{ description }}</p>
            <slot />
        </div>
    </Frame>
</template>
