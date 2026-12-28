<template>
    <Dialog :open="!!task" @update:open="(open) => !open && closeModal()">
        <DialogContent :aria-describedby="undefined">
            <DialogTitle>Edit task</DialogTitle>
            <form
                v-if="taskToUpdate"
                @submit.prevent="saveForm"
                class="flex min-w-0 flex-col gap-6"
            >
                <div class="lc-field">
                    <Label for="task-name">Task name</Label>
                    <Input id="task-name" v-model="taskToUpdate.name" />
                </div>

                <div class="lc-rows">
                    <p class="lc-field__label mb-1">Subtasks</p>
                    <div
                        v-for="(subtask, index) in taskToUpdate.sub_tasks"
                        :key="index"
                        class="lc-row"
                    >
                        <input
                            v-model="subtask.name"
                            type="text"
                            :class="{ 'line-through': subtask.done }"
                            class="min-w-0 flex-1 bg-transparent focus:outline-none"
                            aria-label="Subtask name"
                            placeholder="Subtask name"
                        />
                        <input
                            class="lc-check"
                            :checked="subtask.done"
                            @change="subtask.done = !subtask.done"
                            type="checkbox"
                            :aria-label="`${subtask.name || 'Subtask'} done`"
                        />
                        <button
                            type="button"
                            class="lc-link"
                            @click="removeSubtask(index)"
                        >
                            Remove
                        </button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-1 self-start"
                        @click="addSubtask"
                        >Add subtask</Button
                    >
                </div>

                <div>
                    <p class="lc-field__label mb-2">Notes</p>
                    <QuillEditor
                        theme="snow"
                        v-model:content="taskToUpdate.notes"
                        contentType="html"
                    />
                </div>

                <div class="lc-btn-group">
                    <Button type="submit" shape="cap-left">Save</Button>
                    <Button
                        type="button"
                        variant="outline"
                        shape="block"
                        @click="closeModal"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        variant="destructive"
                        shape="cap-right"
                        @click="deleteTask"
                        >Delete</Button
                    >
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>

<script setup lang="ts">
import type { Task } from '@/types';

import { router } from '@inertiajs/vue3';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import { ref } from 'vue';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface Props {
    task?: Task | null;
}

const props = defineProps<Props>();
const emit = defineEmits(['close', 'updateTask']);
const taskToUpdate = ref(props.task ? { ...props.task } : null);

const addSubtask = () => {
    if (taskToUpdate.value) {
        (taskToUpdate.value.sub_tasks ??= []).push({
            name: '',
            done: false,
            id: String(Date.now()),
            due_date: null,
        });
    }
};

const removeSubtask = (index: number) => {
    taskToUpdate.value?.sub_tasks?.splice(index, 1);
};

const saveForm = () => {
    if (taskToUpdate.value) {
        console.log('Saving task with notes:', taskToUpdate.value.notes);
        emit('updateTask', taskToUpdate.value);
        closeModal();
    }
};
const deleteTask = () => {
    router.delete(`/tasks/${taskToUpdate.value?.id}`, {
        onSuccess: () => {
            closeModal();
        },
    });
};

const closeModal = () => {
    emit('close');
};
</script>
