<script setup lang="ts">
import { format, parseISO } from 'date-fns'; // Optional: for nice date formatting
import { computed } from 'vue';

import Section from '@/components/lcars/Section.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { buttonVariants } from '@/components/ui/button';
import { pad } from '@/lib/utils';
import type { Event } from '@/types'; // Define Event type as per your data structure

const props = defineProps<{
    isConnected: boolean;
    events: Event[];
}>();

// Helper to group events by day for better UI
const groupedEvents = computed(() => {
    if (!props.events) return {};

    return props.events.reduce((groups: Record<string, Event[]>, event) => {
        const date = event.start.dateTime.split('T')[0];
        if (!groups[date]) {
            groups[date] = [];
        }
        groups[date].push(event);
        return groups;
    }, {});
});

const formatDate = (isoString: string) => {
    return format(parseISO(isoString), 'h:mm a');
};
</script>

<template>
    <Section title="Agenda" :count="`${pad(props.events?.length ?? 0)} events`">
        <Alert v-if="!isConnected">
            <AlertTitle>Calendar not connected</AlertTitle>
            <AlertDescription>
                Connect your calendar to see upcoming events.
            </AlertDescription>
            <a href="/auth/outlook" :class="buttonVariants()">
                Connect Outlook
            </a>
        </Alert>

        <div v-else-if="!events?.length" class="lc-row lc-row--empty">
            No events in the next 3 days.
        </div>

        <div v-else class="flex flex-col gap-6">
            <div v-for="(events, date) in groupedEvents" :key="date">
                <h3 class="lc-block-head mb-1">
                    {{ format(parseISO(date), 'EEEE, MMM d') }}
                </h3>
                <ul class="lc-rows">
                    <li v-for="event in events" :key="event.id">
                        <a
                            :href="event.webLink"
                            target="_blank"
                            class="lc-row flex-wrap py-2"
                        >
                            <span class="w-40 shrink-0 text-readout">
                                {{ formatDate(event.start.dateTime) }} –
                                {{ formatDate(event.end.dateTime) }}
                            </span>
                            <span>{{ event.subject }}</span>
                            <span
                                v-if="event.location.displayName"
                                class="text-ink-muted"
                            >
                                {{ event.location.displayName }}
                            </span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </Section>
</template>
