<template>
    <input
        v-model="taskName"
        type="text"
        class="lc-row w-full placeholder:text-ink-muted focus:outline-2 focus:-outline-offset-2 focus:outline-ring"
        placeholder="Add task"
        :aria-label="props.label ?? 'Add task'"
        @blur="handleBlur"
    />
</template>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

interface Props {
    taskName?: string;
    label?: string;
    due_date?: string | null;
    done?: boolean;
}
const props = defineProps<Props>();
const page = usePage();
const taskName = ref(props.taskName || '');
const user = ref(page.props.auth.user);
watch(
    () => [taskName.value, props.due_date, props.done] as const,
    ([name, due_date, done]) => {
        console.log('Component values:', {
            taskName: name,
            due_date,
            done,
        });
    },
    { immediate: true },
);

const handleBlur = () => {
    if (taskName.value.trim()) {
        router.post(
            '/tasks/store',
            {
                name: taskName.value,
                due_date: props.due_date,
                done: props.done,
                user_id: user.value.id,
            },
            {
                onSuccess: () => {
                    taskName.value = '';
                },
            },
        );
    }
};
</script>
