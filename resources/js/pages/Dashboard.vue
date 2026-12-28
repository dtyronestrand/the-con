<template>
    <ConsoleLayout
        title="Dashboard"
        code="08"
        :categories="page.props.categories"
    >
        <template #rail>
            <RailItem code="00" :href="home()">Console</RailItem>
            <RailItem code="08" :href="dashboard()" current>Dashboard</RailItem>
        </template>

        <WeatherWidget />
        <CalendarWidget
            :isConnected="page.props.isConnected"
            :events="page.props.events"
        />
    </ConsoleLayout>
</template>

<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

import CalendarWidget from '@/components/CalendarWidget.vue';
import RailItem from '@/components/lcars/RailItem.vue';
import WeatherWidget from '@/components/WeatherWidget.vue';
import ConsoleLayout from '@/layouts/ConsoleLayout.vue';
import { dashboard, home } from '@/routes';
import type { AppPageProps, Category, Event } from '@/types';

const page = usePage<
    AppPageProps & {
        categories: Category[];
        isConnected: boolean;
        events: Event[];
    }
>();
</script>
