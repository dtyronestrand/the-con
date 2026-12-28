<template>
    <Section title="Notes log" :count="`${pad(filteredNotes.length)} notes`">
        <form
            class="flex flex-wrap items-end gap-4"
            @submit.prevent="logCapture"
        >
            <div class="lc-field max-w-3xl min-w-0 flex-1 basis-72">
                <Label for="note-capture">New note</Label>
                <Input
                    id="note-capture"
                    v-model="capture"
                    type="text"
                    class="font-mono"
                    placeholder="call the roofer back [ ] friday #roof"
                    aria-describedby="note-capture-hint"
                />
            </div>
            <Button type="submit" :disabled="!capture.trim()">Log it</Button>
            <p id="note-capture-hint" class="basis-full text-sm text-ink-muted">
                [ ] makes a task. Dates like "friday" become due dates. #tag
                files it.
            </p>
        </form>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="lc-btn-group" role="group" aria-label="Filter notes">
                <Button
                    v-for="(item, i) in filters"
                    :key="item.key"
                    variant="tertiary"
                    :shape="
                        i === 0
                            ? 'cap-left'
                            : i === filters.length - 1
                              ? 'cap-right'
                              : 'block'
                    "
                    :aria-pressed="filter === item.key"
                    @click="filter = item.key"
                    >{{ item.label }}</Button
                >
            </div>
            <div class="lc-field w-72">
                <Label for="note-search">Find</Label>
                <Input
                    id="note-search"
                    v-model="search"
                    type="search"
                    placeholder="Title, body or task"
                />
            </div>
        </div>

        <div
            v-if="tagCounts.length"
            class="lc-btn-group"
            role="group"
            aria-label="Filter by tag"
        >
            <Button
                v-for="[tag, count] in tagCounts"
                :key="tag"
                variant="secondary"
                shape="block"
                size="sm"
                :aria-pressed="activeTag === tag"
                @click="activeTag = activeTag === tag ? null : tag"
                >{{ tag }}
                <span class="font-normal">{{ pad(count) }}</span></Button
            >
        </div>

        <div class="lc-rows">
            <NoteLogRow
                v-for="note in filteredNotes"
                :key="note.id"
                :note="note"
                @open-todo="$emit('open-todo')"
            />
            <p v-if="!filteredNotes.length" class="lc-row lc-row--empty">
                No notes match. Clear the filter or log a new one.
            </p>
        </div>
    </Section>
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import Section from '@/components/lcars/Section.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { pad } from '@/lib/utils';
import type { Note } from '@/types';

import NoteLogRow from './NoteLogRow.vue';

const props = defineProps<{ notes: Note[] }>();
defineEmits<{ (e: 'open-todo'): void }>();

const filter = ref<'all' | 'open' | 'pins' | 'archive'>('all');
const filters = [
    { key: 'all', label: 'All' },
    { key: 'open', label: 'Open items' },
    { key: 'pins', label: 'Pins' },
    { key: 'archive', label: 'Archive' },
] as const;
const activeTag = ref<string | null>(null);
const search = ref('');
const capture = ref('');

const tagCounts = computed(() => {
    const counts = new Map<string, number>();
    for (const note of props.notes) {
        if (note.archived) continue;
        for (const tag of note.tags ?? []) {
            counts.set(tag, (counts.get(tag) ?? 0) + 1);
        }
    }
    return [...counts.entries()].sort((a, b) => b[1] - a[1]);
});

const filteredNotes = computed(() => {
    let list = props.notes;

    if (filter.value === 'archive') {
        list = list.filter((n) => n.archived);
    } else {
        list = list.filter((n) => !n.archived);
        if (filter.value === 'open')
            list = list.filter((n) => n.tasks.some((t) => !t.done));
        if (filter.value === 'pins') list = list.filter((n) => n.pinned);
    }

    if (activeTag.value) {
        list = list.filter((n) =>
            (n.tags ?? []).includes(activeTag.value as string),
        );
    }

    if (search.value.trim()) {
        const q = search.value.trim().toLowerCase();
        list = list.filter(
            (n) =>
                (n.title ?? '').toLowerCase().includes(q) ||
                (n.content ?? '').toLowerCase().includes(q) ||
                n.tasks.some((t) => t.name.toLowerCase().includes(q)),
        );
    }

    return list;
});

function logCapture() {
    const text = capture.value.trim();
    if (!text) return;
    router.post(
        '/notes/quick-capture',
        { text },
        { preserveScroll: true, onSuccess: () => (capture.value = '') },
    );
}
</script>
