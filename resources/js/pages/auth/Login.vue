<template>
    <AuthLayout
        title="Log in"
        description="Enter your email and password to open the console."
    >
        <Head title="Log in" />

        <form @submit.prevent="handleSubmit" class="flex flex-col gap-6">
            <div class="lc-field">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    :aria-invalid="!!form.errors.email"
                />
                <InputError :message="form.errors.email" />
            </div>
            <div class="lc-field">
                <Label for="password">Password</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    :aria-invalid="!!form.errors.password"
                />
                <InputError :message="form.errors.password" />
            </div>
            <Button type="submit" class="self-start" :disabled="form.processing"
                >Log in</Button
            >
        </form>
    </AuthLayout>
</template>

<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';

import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';

const form = useForm({
    email: '',
    password: '',
});

const handleSubmit = () => {
    form.post('/login', {
        onSuccess: () => router.get('/'),
    });
};
</script>
