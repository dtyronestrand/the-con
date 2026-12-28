<script setup lang="ts">
import { ref } from 'vue';

import Frame from '@/components/lcars/Frame.vue';
import RailItem from '@/components/lcars/RailItem.vue';
import ServiceContainer from '@/components/ServiceContainer.vue';
import { edit as editProfile } from '@/routes/profile';
import type { Category } from '@/types';

/**
 * The console screen: the page's own sections in the top frame, and the
 * services, always in view, in the bottom frame.
 */
interface Props {
    title: string;
    code: string;
    categories?: Category[];
}

defineProps<Props>();

const showModal = ref(false);
</script>

<template>
    <div class="lc-console">
        <Frame part="top" :title="title" :code="code">
            <template v-if="$slots.sub" #sub><slot name="sub" /></template>
            <template #rail><slot name="rail" /></template>
            <slot />
        </Frame>
        <Frame
            part="bottom"
            title="Services"
            code="04"
            label=""
            rail-label="Services and system"
        >
            <template #rail>
                <RailItem @click="showModal = true">Add service</RailItem>
                <RailItem code="05" :href="editProfile()">Settings</RailItem>
                <slot name="system" />
            </template>
            <ServiceContainer
                :categories="categories"
                :showModal="showModal"
                @closeModal="showModal = false"
                @serviceAdded="showModal = false"
            />
        </Frame>
    </div>
</template>
