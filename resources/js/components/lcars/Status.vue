<script setup lang="ts">
interface Props {
    tone?: 'ok' | 'info' | 'warn' | 'danger';
    pulse?: boolean;
}

defineProps<Props>();
</script>

<template>
    <span
        class="lc-status"
        :class="[tone && `lc-status--${tone}`, { 'lc-status--pulse': pulse }]"
    >
        <slot />
    </span>
</template>
