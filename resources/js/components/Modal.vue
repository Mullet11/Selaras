<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useMediaQuery } from '@vueuse/core';

/**
 * Modal sederhana di atas shadcn-vue.
 * Desktop/tablet: dialog di tengah. HP (< 640px): lembar dari bawah (bottom sheet), design.md §6.4.
 * Fokus terkunci di dalam modal dan tombol Esc menutup (bawaan radix-vue).
 */
defineProps<{
    title: string;
    description?: string;
}>();

const open = defineModel<boolean>('open', { default: false });
const isMobile = useMediaQuery('(max-width: 639px)');
</script>

<template>
    <Sheet v-if="isMobile" v-model:open="open">
        <SheetContent side="bottom" class="max-h-[90dvh] overflow-y-auto rounded-t-lg">
            <SheetHeader class="text-left">
                <SheetTitle>{{ title }}</SheetTitle>
                <SheetDescription v-if="description">{{ description }}</SheetDescription>
            </SheetHeader>
            <div class="py-4"><slot /></div>
            <SheetFooter v-if="$slots.footer" class="gap-2"><slot name="footer" /></SheetFooter>
        </SheetContent>
    </Sheet>

    <Dialog v-else v-model:open="open">
        <DialogContent class="rounded-lg shadow-float">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription v-if="description">{{ description }}</DialogDescription>
            </DialogHeader>
            <slot />
            <DialogFooter v-if="$slots.footer" class="gap-2"><slot name="footer" /></DialogFooter>
        </DialogContent>
    </Dialog>
</template>
