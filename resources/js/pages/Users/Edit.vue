<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import UserForm from '@/components/UserForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option, Role, UserFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    user: { id: number; name: string; email: string; role: Role; is_active: boolean };
    roles: Option[];
    canChangeRole: boolean;
}>();

const form = useForm<UserFormData>({ name: props.user.name, email: '', role: props.user.role, password: '', password_confirmation: '' });

function submit() {
    form.transform((data) => ({ name: data.name, role: data.role })).put(route('users.update', { user: props.user.id }));
}
</script>

<template>
    <Head :title="`Ubah ${user.name}`" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Pengguna', href: '/users' },
            { title: 'Ubah', href: `/users/${user.id}/edit` },
        ]"
    >
        <PageHeader title="Ubah pengguna" />
        <UserForm :form="form" :roles="roles" mode="edit" :email="user.email" :can-change-role="canChangeRole" @submit="submit" />
    </AppLayout>
</template>
