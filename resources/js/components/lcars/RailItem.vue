<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';

interface Props {
    code: string;
    /** Page to visit. Without it the item is a button. */
    href?: InertiaLinkProps['href'];
    current?: boolean;
}

defineProps<Props>();
</script>

<template>
    <Link
        v-if="href"
        :href="href"
        class="lc-rail__item"
        :aria-current="current ? 'page' : undefined"
    >
        <span class="lc-rail__code">{{ code }}</span>
        <slot />
    </Link>
    <button
        v-else
        type="button"
        class="lc-rail__item"
        :aria-current="current ? 'page' : undefined"
    >
        <span class="lc-rail__code">{{ code }}</span>
        <slot />
    </button>
</template>
