import { cva, type VariantProps } from 'class-variance-authority';

export { default as Button } from './Button.vue';

export const buttonVariants = cva(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-semibold ring-offset-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-daun-700 text-white hover:bg-daun-800',
                destructive: 'bg-status-habis-bar text-white hover:bg-status-habis-fg',
                outline: 'border border-line-strong bg-surface text-ink hover:bg-canvas',
                secondary: 'border border-line-strong bg-surface text-ink hover:bg-canvas',
                // Tautan aksi teks di tabel (Figma): Ubah (hijau), Arsipkan (abu), Nonaktifkan (merah)
                text: 'text-[13px] text-daun-700 hover:underline',
                'text-muted': 'text-[13px] text-ink-muted hover:text-ink hover:underline',
                'text-danger': 'text-[13px] text-status-habis-fg hover:underline',
                ghost: 'hover:bg-accent hover:text-accent-foreground',
                link: 'text-primary underline-offset-4 hover:underline',
            },
            size: {
                default: 'h-9 px-4 py-2',
                header: 'h-10 px-4',
                inline: 'h-auto rounded-sm px-0 py-0.5',
                sm: 'h-8 rounded-md px-3 text-[13px]',
                lg: 'h-10 rounded-md px-6',
                icon: 'h-9 w-9',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export type ButtonVariants = VariantProps<typeof buttonVariants>;
