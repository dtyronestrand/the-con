<script setup lang="ts">
import { computed, useTemplateRef, watch } from 'vue';

interface Props {
    title: string;
    code?: string;
    /**
     * `full` is a whole screen. `top` and `bottom` are the two halves of a
     * console: the top one closes with its own elbow.
     */
    part?: 'full' | 'top' | 'bottom';
    label?: string;
    railLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
    part: 'full',
    label: 'The Conn',
    railLabel: 'Sections',
});

const isBottom = computed(() => props.part === 'bottom');

// A new section starts at its top, not where the last one was scrolled to.
const body = useTemplateRef<HTMLElement>('body');
watch(
    () => props.title,
    () => body.value?.scrollTo(0, 0),
);
</script>

<template>
    <component
        :is="isBottom ? 'section' : 'div'"
        class="lc-frame"
        :class="`lc-frame--${part}`"
        :aria-label="isBottom ? title : undefined"
    >
        <div class="lc-frame__elbow">{{ label }}</div>
        <header class="lc-frame__head">
            <div class="lc-frame__top">
                <div class="lc-frame__bar"></div>
                <div class="lc-frame__seg"></div>
                <div class="lc-frame__seg lc-frame__seg--b"></div>
                <component :is="isBottom ? 'h2' : 'h1'" class="lc-frame__title">
                    {{ code ? `${title} ${code}` : title }}
                </component>
                <div class="lc-frame__cap"></div>
            </div>
            <div v-if="$slots.sub" class="lc-frame__sub">
                <slot name="sub" />
            </div>
        </header>
        <component
            :is="$slots.rail ? 'nav' : 'div'"
            class="lc-frame__rail"
            :aria-label="$slots.rail ? railLabel : undefined"
        >
            <div class="lc-rail">
                <slot name="rail" />
                <div
                    class="lc-rail__fill"
                    :class="{ 'lc-rail__end': part !== 'top' }"
                ></div>
            </div>
        </component>
        <component
            :is="isBottom ? 'div' : 'main'"
            ref="body"
            class="lc-frame__body"
        >
            <slot />
        </component>
        <template v-if="part === 'top'">
            <div class="lc-frame__elbow lc-frame__elbow--end"></div>
            <div class="lc-frame__foot">
                <div class="lc-frame__bar"></div>
                <div class="lc-frame__seg"></div>
                <div class="lc-frame__cap"></div>
            </div>
        </template>
    </component>
</template>
