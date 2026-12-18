<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Option, UserFormData } from '@/types';
import type { InertiaForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

/** Form pengguna. Mode create: email + kata sandi awal. Mode edit: hanya nama dan peran. */
defineProps<{
    form: InertiaForm<UserFormData>;
    roles: Option[];
    mode: 'create' | 'edit';
    email?: string;
    canChangeRole?: boolean;
}>();

defineEmits<{ submit: [] }>();

const selectClass =
    'h-[42px] w-full rounded-md border border-input bg-surface px-3 text-base text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60';
</script>

<template>
    <form class="grid max-w-xl gap-4 rounded-lg border border-line bg-surface p-[25px]" novalidate @submit.prevent="$emit('submit')">
        <FormField id="name" label="Nama" required :error="form.errors.name" v-slot="{ describedBy, invalid }">
            <Input id="name" v-model="form.name" autocomplete="off" maxlength="255" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>

        <FormField v-if="mode === 'create'" id="email" label="Email" required :error="form.errors.email" v-slot="{ describedBy, invalid }">
            <Input id="email" v-model="form.email" type="email" autocomplete="off" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </FormField>
        <div v-else class="grid gap-1.5 text-sm">
            <span class="text-[13px] font-semibold text-ink">Email</span>
            <span class="text-ink-muted">{{ email }}</span>
        </div>

        <FormField
            id="role"
            label="Peran"
            required
            :error="form.errors.role"
            :hint="mode === 'edit' && !canChangeRole ? 'Anda tidak bisa mengubah peran akun Anda sendiri.' : undefined"
            v-slot="{ describedBy, invalid }"
        >
            <select id="role" v-model="form.role" :class="selectClass" :disabled="mode === 'edit' && !canChangeRole" :aria-describedby="describedBy" :aria-invalid="invalid">
                <option value="" disabled>Pilih peran…</option>
                <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
            </select>
        </FormField>

        <template v-if="mode === 'create'">
            <FormField id="password" label="Kata sandi awal" required hint="Minimal 8 karakter. Minta pengguna menggantinya setelah masuk." :error="form.errors.password" v-slot="{ describedBy, invalid }">
                <Input id="password" v-model="form.password" type="password" autocomplete="new-password" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>
            <FormField id="password_confirmation" label="Ulangi kata sandi" required :error="form.errors.password_confirmation" v-slot="{ describedBy, invalid }">
                <Input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </FormField>
        </template>

        <div class="flex justify-end gap-2 pt-2">
            <Button variant="outline" size="header" as-child><Link :href="route('users.index')">Batal</Link></Button>
            <Button type="submit" size="header" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                {{ form.processing ? 'Menyimpan…' : mode === 'create' ? 'Tambah pengguna' : 'Simpan' }}
            </Button>
        </div>
    </form>
</template>
