<script setup lang="ts" generic="T extends Record<string, unknown>">
/**
 * Tabel data di dalam kartu (Figma): header 13px abu, sel 16px, garis antar-baris.
 * md ke atas: tabel biasa. Di bawah md (HP): setiap baris jadi kartu (design.md §6.3, §7).
 * Isi sel bisa diganti lewat slot bernama `cell-<key>`, contoh: <template #cell-status="{ row }">.
 * Kolom bisa diberi `class` tambahan lewat prop `colClass` (contoh lebar atau warna abu).
 * `selectedKey` menyorot satu baris; `clickable` + event `rowClick` untuk memilih baris dengan klik.
 */
import type { TableColumn } from '@/types';

defineProps<{
    columns: TableColumn[];
    rows: T[];
    rowKey: keyof T;
    caption?: string;
    colClass?: Record<string, string>;
    selectedKey?: unknown;
    clickable?: boolean;
}>();

defineEmits<{ rowClick: [row: T] }>();
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-line bg-surface">
        <!-- Tabel (md ke atas) -->
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-base">
                <caption v-if="caption" class="sr-only">{{ caption }}</caption>
                <thead class="border-b border-line text-left">
                    <tr>
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            scope="col"
                            class="px-4 py-3 text-[13px] font-semibold leading-[18px] text-ink-muted"
                            :class="col.align === 'right' ? 'text-right' : 'text-left'"
                        >
                            {{ col.label }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="String(row[rowKey])"
                        class="border-b border-line last:border-0"
                        :class="[selectedKey !== undefined && row[rowKey] === selectedKey ? 'bg-[#F3F8F6]' : 'hover:bg-[#F3F8F6]', clickable ? 'cursor-pointer' : '']"
                        @click="clickable && $emit('rowClick', row)"
                    >
                        <td
                            v-for="col in columns"
                            :key="col.key"
                            class="px-4 py-3.5 text-ink"
                            :class="[col.align === 'right' ? 'text-right tabular-nums' : '', colClass?.[col.key] ?? '']"
                        >
                            <slot :name="`cell-${col.key}`" :row="row">{{ row[col.key] }}</slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Kartu (HP) -->
        <ul class="divide-y divide-line md:hidden">
            <li v-for="row in rows" :key="String(row[rowKey])" class="p-4">
                <dl class="grid grid-cols-[auto,1fr] gap-x-4 gap-y-1.5 text-sm">
                    <template v-for="col in columns" :key="col.key">
                        <dt class="text-ink-muted">{{ col.label }}</dt>
                        <dd class="text-right text-ink" :class="col.align === 'right' ? 'tabular-nums' : ''">
                            <slot :name="`cell-${col.key}`" :row="row">{{ row[col.key] }}</slot>
                        </dd>
                    </template>
                </dl>
            </li>
        </ul>

        <div v-if="rows.length === 0" class="p-4">
            <slot name="empty" />
        </div>
    </div>
</template>
