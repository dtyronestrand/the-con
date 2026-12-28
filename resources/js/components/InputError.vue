<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <p v-show="message" class="lc-field__error" role="alert">
        {{ message }}
    </p>
</template>
