<template>
    <Section title="Planner" :count="rangeLabel">
        <template #actions>
            <div class="lc-btn-group">
                <Button
                    variant="tertiary"
                    size="sm"
                    shape="block"
                    @click="shiftDay(-1)"
                    >Earlier</Button
                >
                <Button
                    variant="tertiary"
                    size="sm"
                    shape="cap-right"
                    @click="shiftDay(1)"
                    >Later</Button
                >
            </div>
        </template>

        <div class="grid gap-x-1 gap-y-6 md:grid-cols-2 xl:grid-cols-4">
            <div
                v-for="column in columns"
                :key="column.key"
                class="lc-rows min-w-0"
            >
                <h3 class="lc-block-head">
                    {{ column.title }}
                    <span v-if="column.day" class="font-normal">{{
                        column.day
                    }}</span>
                </h3>
                <Task
                    v-for="task in column.tasks"
                    :key="task.id"
                    :task="task"
                />
                <TaskInput
                    :due_date="column.dueDate"
                    :label="`Add task: ${column.title}`"
                />
                <div
                    v-for="i in Math.max(0, 7 - column.tasks.length)"
                    :key="i"
                    class="lc-row lc-row--empty hidden md:flex"
                ></div>
            </div>
        </div>

        <a
            v-if="!isGoogleConnected"
            href="/auth/google"
            :class="buttonVariants({ variant: 'secondary' })"
            class="self-start"
        >
            Connect Google Calendar
        </a>
    </Section>
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import dayjs from 'dayjs';
import { computed, onMounted, watch } from 'vue';

import type { Task as TaskType } from '@/types';

import { useDateState } from '../../composables/useDateState';
import Section from '../lcars/Section.vue';
import { Button, buttonVariants } from '../ui/button';

import Task from './tasks/Task.vue';
import TaskInput from './tasks/TaskInput.vue';

interface Props {
    tasks?: TaskType[];
    isGoogleConnected?: boolean;
}
const props = defineProps<Props>();
const { selectedYear, selectedMonth, selectedDate, setSelectedDate } =
    useDateState();
const somedayTasks = computed(
    () => props.tasks?.filter((task) => !task.due_date) ?? [],
);
const weekView = computed(() => {
    const selectedDay = dayjs(
        `${selectedYear.value}-${selectedMonth.value + 1}-${selectedDate.value}`,
    );

    return Array.from({ length: 3 }, (_, i) => selectedDay.add(i, 'day'));
});

const rangeLabel = computed(
    () =>
        `${weekView.value[0].format('D MMM')} – ${weekView.value[2].format('D MMM')}`,
);

const columns = computed(() => [
    ...weekView.value.map((day) => {
        const date = day.format('YYYY-MM-DD');

        return {
            key: date,
            title: day.format('dddd'),
            day: day.format('DD'),
            dueDate: date as string | null,
            tasks: (props.tasks ?? []).filter(
                (task) =>
                    task.due_date &&
                    dayjs(task.due_date).format('YYYY-MM-DD') === date,
            ),
        };
    }),
    {
        key: 'someday',
        title: 'Someday',
        day: null,
        dueDate: null,
        tasks: somedayTasks.value,
    },
]);

const shiftDay = (days: number) =>
    setSelectedDate(
        selectedYear.value,
        selectedMonth.value,
        selectedDate.value + days,
    );

const syncGoogleTasks = async () => {
    if (!props.isGoogleConnected) return;

    const selectedDay = dayjs(
        `${selectedYear.value}-${selectedMonth.value + 1}-${selectedDate.value}`,
    );

    try {
        await axios.post('/google/sync-tasks', {
            start_date: selectedDay.format('YYYY-MM-DD'),
            end_date: selectedDay.add(6, 'day').format('YYYY-MM-DD'),
        });
        // Reload page to get updated tasks
        router.reload({ only: ['auth'] });
    } catch (e) {
        console.error('Failed to sync google calendar', e);
    }
};

watch([selectedYear, selectedMonth, selectedDate], () => {
    syncGoogleTasks();
});

onMounted(() => {
    syncGoogleTasks();
});
</script>
