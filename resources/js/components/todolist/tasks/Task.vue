<template>
    <div class="lc-row" :data-done="props.task.done">
        <button
            type="button"
            class="min-w-0 flex-1 cursor-pointer self-stretch truncate text-left focus-visible:outline-2 focus-visible:outline-current"
            :class="{ 'line-through': props.task.done }"
            :title="props.task.name"
            @click="openModal(props.task)"
        >
            {{ props.task.name }}
        </button>
        <input
            type="checkbox"
            class="lc-check"
            :checked="props.task.done"
            :aria-label="`${props.task.name} done`"
            @change="handleTaskStatus"
        />
        <TaskModal
            v-if="selectedTask"
            :task="selectedTask"
            @close="closeModal"
            @updateTask="handleTask"
        />
    </div>
</template>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

import type { Task } from '@/types';

import TaskModal from './TaskModal.vue';

interface Props {
    task: Task;
}
const props = defineProps<Props>();

const selectedTask = ref<Task | null>(null);
const page = usePage();

const handleTaskStatus = () => {
    const updatedTask = {
        ...props.task,
        done: !props.task.done,
        due: props.task.due_date,
    };
    handleTask(updatedTask);
};
const handleTask = (updatedTask: Task) => {
    const requestData = {
        id: updatedTask.id,
        name: updatedTask.name,
        due_date: updatedTask.due_date,
        notes: updatedTask.notes,
        sub_tasks: JSON.stringify(updatedTask.sub_tasks || []),
        user_id: page.props.auth.user.id,
        done: updatedTask.done,
    };
    console.log('Sending request data:', requestData);
    router.put(`/tasks/${updatedTask.id}`, requestData, {
        onSuccess: () => {
            router.reload();
        },
        onError: () => {
            console.error('Error updating task');
        },
    });
};

const openModal = (task: Task) => {
    selectedTask.value = { ...task };
};

const closeModal = () => {
    selectedTask.value = null;
};
</script>
