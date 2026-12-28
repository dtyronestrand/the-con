<template>
    <Frame title="Dashboard" code="08">
        <template #rail>
            <RailItem code="00" :href="home()">Console</RailItem>
            <RailItem code="05" :href="editProfile()">Settings</RailItem>
            <RailItem code="08" :href="dashboard()" current>Dashboard</RailItem>
        </template>

        <WeatherWidget />
        <CalendarWidget
            :isConnected="page.props.isConnected"
            :events="page.props.events"
        />
        <ServiceContainer
            :categories="page.props.categories"
            :showModal="showModal"
            @openModal="showModal = true"
            @closeModal="showModal = false"
            @serviceAdded="showModal = false"
        />
    </Frame>
</template>

<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

import CalendarWidget from '@/components/CalendarWidget.vue';
import Frame from '@/components/lcars/Frame.vue';
import RailItem from '@/components/lcars/RailItem.vue';
import ServiceContainer from '@/components/ServiceContainer.vue';
import WeatherWidget from '@/components/WeatherWidget.vue';
import { dashboard, home } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import type { AppPageProps, Category, Event } from '@/types';

const page = usePage<
    AppPageProps & {
        categories: Category[];
        isConnected: boolean;
        events: Event[];
    }
>();
const showModal = ref(false);
</script>
