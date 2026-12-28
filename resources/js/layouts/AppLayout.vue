<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

import Frame from '@/components/lcars/Frame.vue';
import RailItem from '@/components/lcars/RailItem.vue';
import { buttonVariants } from '@/components/ui/button';
import { useActiveUrl } from '@/composables/useActiveUrl';
import { toUrl } from '@/lib/utils';
import { home, logout } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import { show as showTwoFactor } from '@/routes/two-factor';
import { edit as editPassword } from '@/routes/user-password';

const sections = [
    { code: '05', title: 'Profile', href: editProfile() },
    { code: '06', title: 'Password', href: editPassword() },
    { code: '07', title: 'Two-factor', href: showTwoFactor() },
];

const { urlIsActive } = useActiveUrl();

const current = computed(() => sections.find((s) => urlIsActive(s.href)));

const handleLogout = () => {
    router.flushAll();
};
</script>

<template>
    <Frame :title="current?.title ?? 'Settings'" :code="current?.code">
        <template #rail>
            <RailItem code="00" :href="home()">Console</RailItem>
            <RailItem
                v-for="section in sections"
                :key="toUrl(section.href)"
                :code="section.code"
                :href="section.href"
                :current="section === current"
                >{{ section.title }}</RailItem
            >
        </template>

        <slot />

        <Link
            :href="logout()"
            as="button"
            :class="buttonVariants({ variant: 'secondary' })"
            class="self-start"
            data-test="logout-button"
            @click="handleLogout"
            >Log out</Link
        >
    </Frame>
</template>
