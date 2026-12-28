<script setup lang="ts">
interface Props {
    title: string;
    code?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="lc-frame">
        <div class="lc-frame__elbow">The Conn</div>
        <header class="lc-frame__head">
            <div class="lc-frame__top">
                <div class="lc-frame__bar"></div>
                <div class="lc-frame__seg"></div>
                <div class="lc-frame__seg lc-frame__seg--b"></div>
                <h1 class="lc-frame__title">
                    {{ code ? `${title} ${code}` : title }}
                </h1>
                <div class="lc-frame__cap"></div>
            </div>
            <div v-if="$slots.sub" class="lc-frame__sub">
                <slot name="sub" />
            </div>
        </header>
        <component
            :is="$slots.rail ? 'nav' : 'div'"
            class="lc-frame__rail"
            :aria-label="$slots.rail ? 'Sections' : undefined"
        >
            <div class="lc-rail">
                <slot name="rail" />
                <div class="lc-rail__fill lc-rail__end"></div>
            </div>
        </component>
        <main class="lc-frame__body">
            <slot />
        </main>
    </div>
</template>
