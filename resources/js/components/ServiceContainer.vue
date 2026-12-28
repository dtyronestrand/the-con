<template>
    <Section title="Services" :count="`${pad(serviceCount)} links`">
        <template #actions>
            <Button size="sm" shape="cap-right" @click="emit('openModal')">
                Add service
            </Button>
        </template>

        <div v-if="!serviceCount" class="lc-row lc-row--empty">
            No services yet. Add one to link it here.
        </div>
        <div v-else class="grid gap-6 lg:grid-cols-2">
            <div v-for="category in filledCategories" :key="category.id">
                <h3 class="lc-block-head mb-3">{{ category.name }}</h3>
                <ul class="flex flex-wrap gap-3">
                    <li
                        v-for="service in category.services"
                        :key="service.id"
                        class="lc-btn-group"
                    >
                        <a
                            target="_blank"
                            :href="service.url"
                            :class="
                                buttonVariants({
                                    variant: 'secondary',
                                    shape: 'cap-left',
                                })
                            "
                            >{{ service.name }}</a
                        >
                        <Button
                            variant="outline"
                            shape="cap-right"
                            class="min-w-0"
                            :aria-label="`Edit ${service.name}`"
                            @click="editService(service)"
                        >
                            Edit
                        </Button>
                    </li>
                </ul>
            </div>
        </div>

        <Dialog
            :open="localShowModal"
            @update:open="(open) => !open && closeModal()"
        >
            <DialogContent :aria-describedby="undefined">
                <DialogTitle>
                    {{ editingService ? 'Edit service' : 'Add service' }}
                </DialogTitle>
                <form @submit.prevent="submit" class="flex flex-col gap-6">
                    <div class="lc-field">
                        <Label
                            :for="
                                newCategory
                                    ? 'new-category'
                                    : 'service-category'
                            "
                            >{{
                                newCategory ? 'New category' : 'Category'
                            }}</Label
                        >
                        <Input
                            v-if="newCategory"
                            id="new-category"
                            :model-value="form.new_category ?? ''"
                            @update:model-value="
                                form.new_category = String($event)
                            "
                            name="new_category"
                            type="text"
                            :aria-invalid="!!form.errors.new_category"
                        />
                        <select
                            v-else
                            id="service-category"
                            v-model="form.category_id"
                            class="lc-input"
                            :aria-invalid="!!form.errors.category_id"
                        >
                            <option :value="null" disabled>
                                Select a category
                            </option>
                            <option
                                v-for="cat in props.categories ?? []"
                                :value="cat.id"
                                :key="cat.id"
                            >
                                {{ cat.name }}
                            </option>
                        </select>
                        <InputError
                            :message="
                                form.errors.new_category ??
                                form.errors.category_id
                            "
                        />
                        <button
                            type="button"
                            class="lc-link justify-self-start"
                            @click="newCategory = !newCategory"
                        >
                            {{
                                newCategory
                                    ? 'Use an existing category'
                                    : 'Create a new category'
                            }}
                        </button>
                    </div>
                    <div class="lc-field">
                        <Label for="service-name">Service name</Label>
                        <Input
                            id="service-name"
                            v-model="form.name"
                            name="name"
                            type="text"
                            required
                            :aria-invalid="!!form.errors.name"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="lc-field">
                        <Label for="service-url">Service URL</Label>
                        <Input
                            id="service-url"
                            v-model="form.url"
                            type="url"
                            name="url"
                            class="font-mono"
                            required
                            :aria-invalid="!!form.errors.url"
                        />
                        <InputError :message="form.errors.url" />
                    </div>
                    <div class="lc-btn-group">
                        <Button
                            type="submit"
                            :shape="editingService ? 'cap-left' : 'pill'"
                            :disabled="form.processing"
                        >
                            {{
                                editingService ? 'Save service' : 'Add service'
                            }}
                        </Button>
                        <Button
                            v-if="editingService"
                            type="button"
                            variant="destructive"
                            shape="cap-right"
                            @click="deleteService"
                        >
                            Delete
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </Section>
</template>

<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import InputError from '@/components/InputError.vue';
import Section from '@/components/lcars/Section.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { pad } from '@/lib/utils';
import type { Category, Service } from '@/types';

const props = defineProps<{
    categories?: Category[];
    showModal?: boolean;
    service?: Service;
}>();
const filledCategories = computed(() =>
    (props.categories ?? []).filter((c) => c.services.length > 0),
);
const serviceCount = computed(() =>
    filledCategories.value.reduce((n, c) => n + c.services.length, 0),
);
const newCategory = ref(false);
const localShowModal = ref(props.showModal ?? false);
const editingService = ref<Service | null>(null);
const emit = defineEmits(['openModal', 'closeModal', 'serviceAdded']);
// Watch for changes to the edit prop
watch(
    () => props.showModal,
    (newValue) => {
        localShowModal.value = newValue ?? false;
    },
);

const form = useForm({
    new_category: null as string | null,
    name: '',
    url: '',
    icon: '',
    category_id: null as string | null,
});
const closeModal = () => {
    localShowModal.value = false;
    editingService.value = null;
    form.reset();
    form.clearErrors();
    emit('closeModal');
};

const editService = (service: Service) => {
    editingService.value = service;
    form.name = service.name;
    form.url = service.url;
    form.category_id = service.category_id;
    localShowModal.value = true;
};

const deleteService = () => {
    if (editingService.value && confirm('Delete this service?')) {
        form.delete(`/services/${editingService.value.id}`, {
            onSuccess: () => {
                emit('serviceAdded');
                editingService.value = null;
                closeModal();
            },
        });
    }
};

const submit = () => {
    if (newCategory.value) {
        form.category_id = null;
    } else {
        form.new_category = null;
    }

    if (editingService.value) {
        form.put(`/services/${editingService.value.id}`, {
            onSuccess: () => {
                emit('serviceAdded');
                editingService.value = null;
                newCategory.value = false;
                closeModal();
            },
        });
    } else {
        form.post('/services', {
            onSuccess: () => {
                emit('serviceAdded');
                newCategory.value = false;
                closeModal();
            },
        });
    }
};
</script>
