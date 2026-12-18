<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import UserForm from '@/components/UserForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option, UserFormData } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{ roles: Option[] }>();

const form = useForm<UserFormData>({ name: '', email: '', role: 'staf', password: '', password_confirmation: '' });

function submit() {
    form.post(route('users.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <Head title="Tambah pengguna" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Pengguna', href: '/users' },
            { title: 'Tambah', href: '/users/create' },
        ]"
    >
        <PageHeader title="Tambah pengguna" />
        <UserForm :form="form" :roles="roles" mode="create" @submit="submit" />
    </AppLayout>
</template>
