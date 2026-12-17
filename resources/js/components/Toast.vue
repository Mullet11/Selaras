<script setup lang="ts">
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleX, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

/**
 * Notifikasi singkat dari pesan flash server (`flash.success` / `flash.error`).
 * Sukses: role="status" (dibacakan sopan). Gagal: role="alert" (dibacakan segera).
 * Sukses hilang sendiri setelah 5 detik; gagal tetap tampil sampai ditutup.
 */
const page = usePage<SharedData>();

const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => page.props.flash,
    (flash) => {
        clearTimeout(timer);

        if (flash?.error) {
            message.value = { type: 'error', text: flash.error };
        } else if (flash?.success) {
            message.value = { type: 'success', text: flash.success };
            timer = setTimeout(() => (message.value = null), 5000);
        }
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <div class="pointer-events-none fixed inset-x-4 bottom-4 z-[60] flex justify-center sm:inset-x-auto sm:right-6 sm:justify-end">
        <Transition
            enter-active-class="transition duration-200"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150"
            leave-to-class="opacity-0"
        >
            <div
                v-if="message"
                :role="message.type === 'error' ? 'alert' : 'status'"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border bg-surface p-4 text-sm text-ink shadow-float"
                :class="message.type === 'error' ? 'border-status-habis-bar' : 'border-status-aman-bar'"
            >
                <CircleX v-if="message.type === 'error'" class="mt-0.5 size-5 shrink-0 text-status-habis-fg" aria-hidden="true" />
                <CircleCheck v-else class="mt-0.5 size-5 shrink-0 text-status-aman-fg" aria-hidden="true" />
                <p class="flex-1">{{ message.text }}</p>
                <button type="button" class="rounded p-0.5 text-ink-muted hover:text-ink" @click="message = null">
                    <X class="size-4" aria-hidden="true" />
                    <span class="sr-only">Tutup notifikasi</span>
                </button>
            </div>
        </Transition>
    </div>
</template>
