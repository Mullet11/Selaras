<script setup lang="ts" generic="T extends Record<string, unknown>">
/**
 * Tabel data sederhana.
 * md ke atas: tabel biasa. Di bawah md (HP): setiap baris jadi kartu (design.md §6.3, §7).
 * Isi sel bisa diganti lewat slot bernama `cell-<key>`, contoh: <template #cell-status="{ row }">.
 */
import type { TableColumn } from '@/types';

defineProps<{
    columns: TableColumn[];
    rows: T[];
    rowKey: keyof T;
    caption?: string;
}>();
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-line bg-surface">
        <!-- Tabel (md ke atas) -->
        <table class="hidden w-full text-sm md:table">
            <caption v-if="caption" class="sr-only">{{ caption }}</caption>
            <thead class="border-b border-line bg-canvas/60 text-left text-ink-muted">
                <tr>
                    <th
                        v-for="col in columns"
                        :key="col.key"
                        scope="col"
                        class="px-4 py-3 font-semibold"
                        :class="col.align === 'right' ? 'text-right' : 'text-left'"
                    >
                        {{ col.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="String(row[rowKey])" class="border-b border-line last:border-0 hover:bg-daun-50/50">
                    <td
                        v-for="col in columns"
                        :key="col.key"
                        class="px-4 py-3 text-ink"
                        :class="col.align === 'right' ? 'text-right tabular-nums' : ''"
                    >
                        <slot :name="`cell-${col.key}`" :row="row">{{ row[col.key] }}</slot>
                    </td>
                </tr>
            </tbody>
        </table>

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
