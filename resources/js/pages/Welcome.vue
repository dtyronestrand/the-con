<template>
    <ConsoleLayout
        :title="views[topView].title"
        :code="views[topView].code"
        :categories="page.props.categories"
    >
        <template #sub>
            <Readout label="Open tasks" :value="pad(openTaskCount)" />
            <Readout label="Notes" :value="pad(noteCount)" tone="accent" />
        </template>

        <template #rail>
            <RailItem
                v-for="(view, key) in views"
                :key="key"
                :code="view.code"
                :current="topView === key"
                @click="topView = key"
                >{{ view.title }}</RailItem
            >
        </template>

        <template #system>
            <RailItem @click="logout">Log out</RailItem>
            <RailItem danger @click="factoryReset">Factory reset</RailItem>
        </template>

        <div
            v-if="page.props.needsReconnect && !showReconnect"
            class="lc-row flex-wrap py-2"
            role="status"
        >
            <Status tone="warn">Sync server offline</Status>
            <span class="min-w-0 flex-1 basis-40"
                >Changes are only saved on this device.</span
            >
            <Button size="sm" @click="showReconnect = true">Reconnect</Button>
        </div>
        <Alert v-else-if="page.props.needsReconnect" variant="warning">
            <AlertTitle>Sync server offline</AlertTitle>
            <AlertDescription>
                Your changes are only saved on this device. Sign in to the sync
                server to reconnect.
            </AlertDescription>
            <Form
                v-bind="ServerConnectionController.connect.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                class="flex w-full flex-wrap items-end gap-4"
                v-slot="{ errors, processing }"
            >
                <div class="lc-field w-64">
                    <Label for="sync-email">Email</Label>
                    <Input
                        id="sync-email"
                        name="email"
                        type="email"
                        autocomplete="username"
                        :aria-invalid="!!errors.email"
                    />
                    <InputError :message="errors.email" />
                </div>
                <div class="lc-field w-64">
                    <Label for="sync-password">Password</Label>
                    <Input
                        id="sync-password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        :aria-invalid="!!errors.password"
                    />
                    <InputError :message="errors.password" />
                </div>
                <Button type="submit" :disabled="processing">Reconnect</Button>
            </Form>
        </Alert>

        <Planner
            v-if="topView === 'todo'"
            :tasks="tasks"
            :is-google-connected="page.props.isGoogleConnected"
        />
        <NotesLog
            v-else-if="topView === 'notes'"
            :notes="page.props.notes"
            @open-todo="topView = 'todo'"
        />
        <WeatherWidget v-else />
    </ConsoleLayout>
</template>

<script setup lang="ts">
import { Form, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';

import ServerConnectionController from '@/actions/App/Http/Controllers/ServerConnectionController';
import InputError from '@/components/InputError.vue';
import RailItem from '@/components/lcars/RailItem.vue';
import Readout from '@/components/lcars/Readout.vue';
import Status from '@/components/lcars/Status.vue';
import NotesLog from '@/components/notes/NotesLog.vue';
import Planner from '@/components/todolist/Planner.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WeatherWidget from '@/components/WeatherWidget.vue';
import ConsoleLayout from '@/layouts/ConsoleLayout.vue';
import { pad } from '@/lib/utils';
import type { AppPageProps, Category, Event, Note, Task } from '@/types';

const page = usePage<
    AppPageProps & {
        categories: Category[];
        isConnected: boolean;
        isGoogleConnected: boolean;
        needsReconnect: boolean;
        events: Event[];
        notes: Note[];
    }
>();
onMounted(() => {
    console.log('App Mounted: Initiating background sync');
    runSync();
    setInterval(runSync, 5 * 60 * 1000);
});

const views = {
    todo: { code: '01', title: 'To do' },
    notes: { code: '02', title: 'Notes' },
    weather: { code: '03', title: 'Weather' },
} as const;
const showReconnect = ref(false);
const topView = ref<keyof typeof views>('todo');

const tasks = computed(() => (page.props.auth.user.tasks ?? []) as Task[]);
const openTaskCount = computed(() => tasks.value.filter((t) => !t.done).length);
const noteCount = computed(
    () => (page.props.notes ?? []).filter((n) => !n.archived).length,
);

const runSync = async () => {
    try {
        await axios.post('/trigger-sync');
        console.log('sync triggered successfully');
    } catch (error) {
        console.error('Error triggering sync:', error);
    }
};
const logout = () => {
    router.post('/logout');
};
const factoryReset = () => {
    if (
        confirm(
            'Are you sure you want to factory reset? This will erase all your data.',
        )
    ) {
        router.post('/settings/factory-reset');
    }
};
</script>
