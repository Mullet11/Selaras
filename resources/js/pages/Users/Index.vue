<script setup lang="ts">
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/composables/useFormat';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ManagedUser, TableColumn } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import ConfirmButton from '@/components/ConfirmButton.vue';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{ users: ManagedUser[] }>();

const columns: TableColumn[] = [
    { key: 'name', label: 'Nama' },
    { key: 'email', label: 'Email' },
    { key: 'role_label', label: 'Peran' },
    { key: 'is_active', label: 'Status' },
    { key: 'last_login_at', label: 'Login terakhir' },
    { key: 'actions', label: 'Aksi', align: 'right' },
];

const roleTone = { owner: 'green', admin_gudang: 'blue', staf: 'neutral' } as const;

const processingId = ref<number | null>(null);

function toggle(user: ManagedUser, done?: () => void) {
    processingId.value = user.id;
    router.patch(route(user.is_active ? 'users.deactivate' : 'users.activate', { user: user.id }), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingId.value = null;
            done?.();
        },
    });
}
</script>

<template>
    <Head title="Pengguna" />

    <AppLayout :breadcrumbs="[{ title: 'Pengguna', href: '/users' }]">
        <PageHeader title="Pengguna" subtitle="Akun tidak dihapus, cukup dinonaktifkan, agar jejak di audit log tetap utuh.">
            <Button size="header" as-child>
                <Link :href="route('users.create')"><Plus aria-hidden="true" /> Tambah pengguna</Link>
            </Button>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="users as unknown as Record<string, unknown>[]"
            row-key="id"
            caption="Daftar pengguna"
            :col-class="{ email: 'text-ink-muted', last_login_at: 'whitespace-nowrap text-ink-muted' }"
        >
            <template #cell-name="{ row }">
                <span class="font-semibold">{{ row.name }}</span>
                <span v-if="row.is_me" class="ml-1 text-sm text-ink-muted">(Anda)</span>
            </template>
            <template #cell-role_label="{ row }">
                <StatusBadge :tone="roleTone[(row as unknown as ManagedUser).role]">{{ row.role_label }}</StatusBadge>
            </template>
            <template #cell-is_active="{ row }">
                <StatusBadge :tone="row.is_active ? 'green' : 'neutral'">{{ row.is_active ? 'Aktif' : 'Nonaktif' }}</StatusBadge>
            </template>
            <template #cell-last_login_at="{ row }">{{ row.last_login_at ? formatDateTime(row.last_login_at as string) : 'Belum pernah' }}</template>
            <template #cell-actions="{ row }">
                <span class="inline-flex flex-wrap items-center justify-end gap-3">
                    <template v-if="row.is_me">
                        <span class="text-[13px] text-ink-muted">Akun utama</span>
                        <Button variant="text" size="inline" as-child>
                            <Link :href="route('users.edit', { user: row.id as number })" :aria-label="`Ubah ${row.name}`">Ubah</Link>
                        </Button>
                    </template>
                    <template v-else>
                        <Button variant="text" size="inline" as-child>
                            <Link :href="route('users.edit', { user: row.id as number })" :aria-label="`Ubah peran ${row.name}`">Ubah peran</Link>
                        </Button>
                        <ConfirmButton
                            v-if="row.is_active"
                            label="Nonaktifkan"
                            :aria-label="`Nonaktifkan ${row.name}`"
                            variant="text-danger"
                            size="inline"
                            :title="`Nonaktifkan ${row.name}?`"
                            description="Akun ini langsung keluar dan tidak bisa masuk lagi sampai diaktifkan kembali. Riwayatnya tetap tersimpan."
                            confirm-label="Nonaktifkan akun"
                            :processing="processingId === row.id"
                            @confirm="(done) => toggle(row as unknown as ManagedUser, done)"
                        />
                        <Button v-else variant="text" size="inline" :aria-label="`Aktifkan ${row.name}`" :disabled="processingId === row.id" @click="toggle(row as unknown as ManagedUser)">Aktifkan</Button>
                    </template>
                </span>
            </template>
        </DataTable>
    </AppLayout>
</template>
