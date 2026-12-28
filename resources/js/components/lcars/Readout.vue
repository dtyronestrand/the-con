<script setup lang="ts">
interface Props {
    label: string;
    value: string | number;
    unit?: string;
    tone?: 'accent' | 'frame';
}

defineProps<Props>();
</script>

<template>
    <div class="lc-readout" :class="tone && `lc-readout--${tone}`">
        <div class="lc-readout__body">
            <span class="lc-readout__label">{{ label }}</span>
            <span class="lc-readout__value"
                >{{ value
                }}<span v-if="unit" class="lc-readout__unit">{{
                    unit
                }}</span></span
            >
            <slot />
        </div>
    </div>
</template>
