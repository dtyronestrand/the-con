<template>
    <article>
        <!-- VIEW -->
        <div
            v-if="mode === 'view'"
            class="lc-raised flex flex-wrap gap-x-4 gap-y-3 bg-surface-100 py-3 pr-3 pl-6"
            :style="nub"
        >
            <div class="w-16 shrink-0 pt-1 font-mono text-sm text-readout">
                {{ dateLine1 }}<br />{{ dateLine2 }}
            </div>
            <div class="flex min-w-0 flex-1 basis-60 flex-col gap-2">
                <div class="flex flex-wrap items-center gap-3">
                    <h3 class="text-xl font-semibold text-ink">
                        {{ note.title || 'Untitled' }}
                    </h3>
                    <Status v-if="note.pinned" tone="info">Pinned</Status>
                </div>

                <div
                    v-if="note.content"
                    class="max-w-[68ch] text-ink"
                    v-html="note.content"
                ></div>

                <div
                    v-if="note.tasks.length || note.demoted_tasks.length"
                    class="lc-rows"
                >
                    <label
                        v-for="task in note.tasks"
                        :key="task.id"
                        class="lc-row cursor-pointer flex-wrap py-1"
                        :data-done="task.done"
                    >
                        <input
                            type="checkbox"
                            class="lc-check"
                            :checked="task.done"
                            @change="toggleDone(task)"
                        />
                        <span
                            class="min-w-0 flex-1 basis-32"
                            :class="{ 'line-through': task.done }"
                            >{{ task.name }}</span
                        >
                        <span v-if="task.done" :class="metaClass"
                            >Done {{ formatShort(task.updated_at) }}</span
                        >
                        <Status v-else-if="isOverdue(task)" tone="warn"
                            >Overdue {{ formatShort(task.due_date) }}</Status
                        >
                        <span v-else-if="task.due_date" :class="metaClass">{{
                            formatShort(task.due_date)
                        }}</span>
                    </label>
                    <div
                        v-for="(demoted, i) in note.demoted_tasks"
                        :key="'demoted-' + i"
                        class="lc-row lc-row--empty flex-wrap py-1"
                    >
                        <span class="text-ink-muted">{{ demoted.text }}</span>
                        <Status>No longer a task</Status>
                        <button
                            type="button"
                            class="lc-link"
                            @click="promote(i)"
                        >
                            Make a task
                        </button>
                    </div>
                </div>

                <div
                    v-if="note.tags.length || note.tasks.length"
                    class="font-mono text-sm text-ink-muted"
                >
                    {{ noteSummary }}
                </div>
            </div>
            <div class="lc-btn-group self-start">
                <Button
                    variant="tertiary"
                    size="sm"
                    shape="cap-left"
                    @click="togglePin"
                    >{{ note.pinned ? 'Unpin' : 'Pin' }}</Button
                >
                <Button
                    variant="secondary"
                    size="sm"
                    shape="block"
                    @click="enterEdit"
                    >Edit</Button
                >
                <Button
                    variant="destructive"
                    size="sm"
                    shape="cap-right"
                    @click="mode = 'deleting'"
                    >Delete</Button
                >
            </div>
        </div>

        <!-- DELETE CONFIRM -->
        <Alert v-else-if="mode === 'deleting'" variant="destructive">
            <AlertTitle>{{ deleteHeadline }}</AlertTitle>
            <AlertDescription>
                <template v-if="openTasks.length"
                    >{{ openTaskNames }} still open and will disappear from
                    To&nbsp;do as well.
                </template>
                This can't be undone.
            </AlertDescription>
            <div class="lc-btn-group">
                <Button
                    variant="outline"
                    shape="cap-left"
                    @click="mode = 'view'"
                    >Cancel</Button
                >
                <Button
                    v-if="note.tasks.length"
                    variant="secondary"
                    shape="block"
                    @click="destroyNote(true)"
                    >Keep the tasks</Button
                >
                <Button
                    variant="destructive"
                    shape="cap-right"
                    @click="destroyNote(false)"
                    >{{ note.tasks.length ? 'Delete all' : 'Delete' }}</Button
                >
            </div>
        </Alert>

        <!-- EDITING -->
        <div
            v-else
            class="lc-raised flex flex-wrap gap-x-4 gap-y-3 bg-surface-100 py-4 pr-4 pl-6"
            :style="nub"
        >
            <div class="w-16 shrink-0 pt-1 font-mono text-sm text-readout">
                {{ dateLine1 }}<br />{{ dateLine2 }}
            </div>
            <div class="flex min-w-0 flex-1 basis-60 flex-col gap-6">
                <div class="lc-field max-w-none">
                    <Label :for="`note-title-${note.id}`">Title</Label>
                    <Input
                        :id="`note-title-${note.id}`"
                        v-model="draft.title"
                        type="text"
                        placeholder="Untitled"
                    />
                </div>

                <div>
                    <QuillEditor
                        v-model:content="draft.content"
                        contentType="html"
                        theme="snow"
                        :toolbar="quillToolbar"
                    />
                </div>

                <div class="lc-rows">
                    <p class="lc-field__label mb-1">Tasks</p>
                    <div
                        v-for="task in note.tasks"
                        :key="task.id"
                        class="lc-rows"
                    >
                        <div
                            class="lc-row flex-wrap py-1"
                            :data-done="task.done"
                        >
                            <label
                                class="flex min-w-0 flex-1 basis-40 cursor-pointer items-center gap-3"
                            >
                                <input
                                    type="checkbox"
                                    class="lc-check"
                                    :checked="task.done"
                                    @change="toggleDone(task)"
                                />
                                <span :class="{ 'line-through': task.done }">{{
                                    task.name
                                }}</span>
                            </label>
                            <span v-if="task.done" :class="metaClass"
                                >Done {{ formatShort(task.updated_at) }}</span
                            >
                            <template v-else>
                                <Status v-if="isOverdue(task)" tone="warn"
                                    >Overdue</Status
                                >
                                <button
                                    type="button"
                                    class="lc-link"
                                    :aria-expanded="dueOpenFor === task.id"
                                    @click="
                                        dueOpenFor =
                                            dueOpenFor === task.id
                                                ? null
                                                : task.id
                                    "
                                >
                                    {{
                                        task.due_date
                                            ? formatShort(task.due_date)
                                            : 'Set due date'
                                    }}
                                </button>
                                <button
                                    type="button"
                                    class="lc-link"
                                    @click="unlink(task)"
                                >
                                    Unlink
                                </button>
                            </template>
                        </div>

                        <div
                            v-if="!task.done && dueOpenFor === task.id"
                            class="flex flex-wrap items-center gap-3 bg-ground py-3 pl-6"
                        >
                            <div class="lc-btn-group">
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    shape="cap-left"
                                    @click="setDue(task, todayIso())"
                                    >Today</Button
                                >
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    shape="block"
                                    @click="setDue(task, tomorrowIso())"
                                    >Tomorrow</Button
                                >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    shape="cap-right"
                                    @click="setDue(task, null)"
                                    >Clear</Button
                                >
                            </div>
                            <input
                                type="date"
                                class="lc-input w-52"
                                :aria-label="`Due date for ${task.name}`"
                                :value="task.due_date ?? ''"
                                @change="
                                    setDue(
                                        task,
                                        ($event.target as HTMLInputElement)
                                            .value || null,
                                    )
                                "
                            />
                            <button
                                type="button"
                                class="lc-link"
                                @click="$emit('open-todo')"
                            >
                                Open in To&nbsp;do
                            </button>
                        </div>
                    </div>

                    <div
                        v-for="(demoted, i) in note.demoted_tasks"
                        :key="'demoted-' + i"
                        class="lc-row lc-row--empty flex-wrap py-1"
                    >
                        <span class="text-ink-muted">{{ demoted.text }}</span>
                        <Status>No longer a task</Status>
                        <button
                            type="button"
                            class="lc-link"
                            @click="promote(i)"
                        >
                            Make a task
                        </button>
                    </div>

                    <input
                        v-model="newTaskName"
                        type="text"
                        placeholder="Add task"
                        aria-label="Add task to this note"
                        class="lc-row w-full placeholder:text-ink-muted focus:outline-2 focus:-outline-offset-2 focus:outline-ring"
                        @keydown.enter="addTask"
                    />
                </div>

                <div class="flex flex-wrap items-end gap-x-8 gap-y-4">
                    <div class="lc-field">
                        <Label :for="`note-tag-${note.id}`">Tags</Label>
                        <div v-if="draft.tags.length" class="lc-btn-group">
                            <Button
                                v-for="(t, i) in draft.tags"
                                :key="t"
                                variant="secondary"
                                size="sm"
                                shape="block"
                                :aria-label="`Remove tag ${t}`"
                                @click="draft.tags.splice(i, 1)"
                                >{{ t }} ×</Button
                            >
                        </div>
                        <Input
                            :id="`note-tag-${note.id}`"
                            v-model="newTag"
                            type="text"
                            placeholder="Add tag"
                            @keydown.enter.prevent="addTag"
                        />
                    </div>
                    <div
                        class="lc-field"
                        role="group"
                        :aria-labelledby="`note-color-${note.id}`"
                    >
                        <span
                            :id="`note-color-${note.id}`"
                            class="lc-field__label"
                            >Color</span
                        >
                        <div class="flex gap-1">
                            <button
                                v-for="c in colorOptions"
                                :key="c.value"
                                type="button"
                                class="h-11 w-11 cursor-pointer border-ink focus-visible:outline-3 focus-visible:outline-ring"
                                :class="{ 'border-4': draft.color === c.value }"
                                :style="{ background: c.value }"
                                :aria-label="c.name"
                                :aria-pressed="draft.color === c.value"
                                @click="draft.color = c.value"
                            ></button>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <div class="lc-btn-group">
                        <Button shape="cap-left" @click="mode = 'view'"
                            >Done</Button
                        >
                        <Button
                            variant="tertiary"
                            shape="block"
                            @click="togglePin"
                            >{{ note.pinned ? 'Unpin' : 'Pin' }}</Button
                        >
                        <Button
                            variant="outline"
                            shape="block"
                            @click="toggleArchive"
                            >{{
                                note.archived ? 'Unarchive' : 'Archive'
                            }}</Button
                        >
                        <Button
                            variant="destructive"
                            shape="cap-right"
                            @click="mode = 'deleting'"
                            >Delete</Button
                        >
                    </div>
                    <span class="font-mono text-sm text-ink-muted">{{
                        autosaveLabel
                    }}</span>
                </div>
            </div>
        </div>
    </article>
</template>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import dayjs from 'dayjs';
import { debounce } from 'lodash';
import { computed, reactive, ref, watch } from 'vue';

import Status from '@/components/lcars/Status.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { AppPageProps, Note, Task } from '@/types';

const props = defineProps<{ note: Note }>();
defineEmits<{ (e: 'open-todo'): void }>();

const page = usePage<AppPageProps>();

const mode = ref<'view' | 'editing' | 'deleting'>('view');
const dueOpenFor = ref<Task['id'] | null>(null);
const newTaskName = ref('');
const newTag = ref('');
const lastSavedAt = ref<Date | null>(null);

const metaClass =
    'ml-auto text-xs font-semibold tracking-[0.1em] whitespace-nowrap uppercase';
const colorOptions = [
    { name: 'Indigo', value: '#1034b1' },
    { name: 'Signal blue', value: '#0056c5' },
    { name: 'Sky', value: '#67abff' },
    { name: 'Pale sky', value: '#b1d9ff' },
];
const quillToolbar = [
    ['bold', 'italic', 'underline'],
    [{ list: 'bullet' }, { list: 'ordered' }],
    ['link'],
];

const draft = reactive({
    title: props.note.title ?? '',
    content: props.note.content ?? '',
    tags: [...(props.note.tags ?? [])],
    color: props.note.color,
});

// The note's color is the nub down the left edge of its row.
const nub = computed(() => ({
    boxShadow: `inset 8px 0 0 ${mode.value === 'editing' ? draft.color : props.note.color}`,
}));

const openTasks = computed(() => props.note.tasks.filter((t) => !t.done));
const openCount = computed(() => openTasks.value.length);

const noteSummary = computed(() => {
    const { tags, tasks } = props.note;
    const parts = tags.length ? [tags.map((t) => `#${t}`).join(' ')] : [];

    if (tasks.length) {
        const open = openCount.value ? `, ${openCount.value} open` : '';
        parts.push(
            `${tasks.length} task${tasks.length === 1 ? '' : 's'}${open}`,
        );
    }

    return parts.join(' · ');
});

const dateLine1 = computed(() =>
    dayjs(props.note.created_at).format('DD MMM').toUpperCase(),
);
const dateLine2 = computed(() => dayjs(props.note.created_at).format('HH:mm'));

const deleteHeadline = computed(() =>
    props.note.tasks.length
        ? `Delete this note and its ${props.note.tasks.length} task${props.note.tasks.length === 1 ? '' : 's'}?`
        : 'Delete this note?',
);
const openTaskNames = computed(() => {
    const names = openTasks.value.map((t) => `“${t.name}”`);
    if (names.length <= 1) return names.join('') + (names.length ? ' is' : '');
    return (
        names.slice(0, -1).join(', ') +
        ' and ' +
        names[names.length - 1] +
        ' are'
    );
});

const autosaveLabel = computed(() =>
    lastSavedAt.value
        ? `AUTOSAVED ${dayjs(lastSavedAt.value).format('HH:mm:ss')} · ${props.note.tasks.length} TASKS SYNCED`
        : `${props.note.tasks.length} TASKS SYNCED`,
);

function formatShort(d?: string | null) {
    return d ? dayjs(d).format('DD MMM') : '';
}
function isOverdue(task: Task) {
    return (
        !task.done &&
        !!task.due_date &&
        dayjs(task.due_date).isBefore(dayjs(), 'day')
    );
}
function todayIso() {
    return dayjs().format('YYYY-MM-DD');
}
function tomorrowIso() {
    return dayjs().add(1, 'day').format('YYYY-MM-DD');
}

function enterEdit() {
    draft.title = props.note.title ?? '';
    draft.content = props.note.content ?? '';
    draft.tags = [...(props.note.tags ?? [])];
    draft.color = props.note.color;
    mode.value = 'editing';
}

const saveNote = debounce(() => {
    router.put(
        `/notes/${props.note.id}`,
        {
            title: draft.title,
            content: draft.content,
            tags: draft.tags,
            color: draft.color,
        },
        {
            preserveScroll: true,
            onSuccess: () => (lastSavedAt.value = new Date()),
        },
    );
}, 500);

watch(draft, () => {
    if (mode.value === 'editing') saveNote();
});

function togglePin() {
    router.put(
        `/notes/${props.note.id}`,
        { pinned: !props.note.pinned },
        { preserveScroll: true },
    );
}
function toggleArchive() {
    router.put(
        `/notes/${props.note.id}`,
        { archived: !props.note.archived },
        { preserveScroll: true },
    );
}

function destroyNote(keepTasks: boolean) {
    router.delete(`/notes/${props.note.id}`, {
        data: { keep_tasks: keepTasks },
        preserveScroll: true,
    });
}

function addTag() {
    const value = newTag.value.trim().replace(/^#/, '');
    if (value && !draft.tags.includes(value)) draft.tags.push(value);
    newTag.value = '';
}

function pushTaskUpdate(task: Task, changes: Partial<Task>) {
    const merged = { ...task, ...changes };
    router.put(
        `/tasks/${task.id}`,
        {
            id: merged.id,
            name: merged.name,
            due_date: merged.due_date,
            notes: merged.notes ?? null,
            sub_tasks: JSON.stringify(merged.sub_tasks ?? []),
            user_id: page.props.auth.user.id,
            done: merged.done,
        },
        { preserveScroll: true },
    );
}

function toggleDone(task: Task) {
    pushTaskUpdate(task, { done: !task.done });
}
function setDue(task: Task, due_date: string | null) {
    pushTaskUpdate(task, { due_date });
    dueOpenFor.value = null;
}
function unlink(task: Task) {
    router.delete(`/tasks/${task.id}`, { preserveScroll: true });
}
function addTask() {
    const name = newTaskName.value.trim();
    if (!name) return;
    router.post(
        `/notes/${props.note.id}/tasks`,
        { name },
        { preserveScroll: true, onSuccess: () => (newTaskName.value = '') },
    );
}
function promote(index: number) {
    router.post(
        `/notes/${props.note.id}/promote`,
        { index },
        { preserveScroll: true },
    );
}
</script>
