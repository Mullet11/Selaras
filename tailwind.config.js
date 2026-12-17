import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    // Mode gelap dimatikan (design.md §3.6); kelas `dark` tidak pernah dipasang.
    darkMode: ['class'],
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.{vue,js,ts,jsx,tsx}',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', ...defaultTheme.fontFamily.sans],
            },
            fontSize: {
                // Skala design.md §4 (ukuran yang berbeda dari bawaan Tailwind)
                lg: ['1.25rem', '1.75rem'],
                xl: ['1.5625rem', '2rem'],
                stock: ['1.9375rem', { lineHeight: '2.25rem', letterSpacing: '-0.01em', fontWeight: '700' }],
                'stock-lg': ['2.4375rem', { lineHeight: '2.75rem', letterSpacing: '-0.01em', fontWeight: '700' }],
            },
            borderRadius: {
                lg: 'var(--radius)',
                md: '6px', // tombol, input, select
                sm: '4px',
            },
            // Kedipan angka stok yang berubah: 600 ms, satu kali (design.md §6.1).
            // Dipakai dengan `motion-safe:` agar mati bila prefers-reduced-motion.
            keyframes: {
                flash: {
                    '0%': { backgroundColor: '#E5F2EE' },
                    '100%': { backgroundColor: 'transparent' },
                },
            },
            animation: {
                flash: 'flash 600ms ease-out 1',
            },
            boxShadow: {
                float: '0 8px 24px rgba(22,32,46,.18)', // hanya modal & toast
            },
            colors: {
                // Token "Rak dan Nota" (design.md §3.1–3.4)
                ink: { DEFAULT: '#16202E', muted: '#55606F' },
                canvas: '#EEF1F4',
                surface: '#FFFFFF',
                line: { DEFAULT: '#D3D9E0', strong: '#8A94A3' },
                daun: { 50: '#E5F2EE', 700: '#0E5E4E', 800: '#0A4A3D' },
                sasirangan: { 50: '#FFF6D9', 400: '#F2B705' },
                focus: '#1D5FD1',
                status: {
                    aman: { fg: '#17633A', bg: '#E3F3E8', bar: '#2E8B57' },
                    menipis: { fg: '#7A4B00', bg: '#FFF1CC', bar: '#F2B705' },
                    habis: { fg: '#A3201A', bg: '#FCE6E4', bar: '#C8322A' },
                    sinkron: { fg: '#1E4FB3', bg: '#E6EEFC', bar: '#3B6FD8' },
                },
                mp: { shopee: '#7A4FD6', tokopedia: '#0F7C8C', tiktok: '#B0466B' },

                // Variabel shadcn-vue (nilainya di resources/css/app.css)
                background: 'hsl(var(--background))',
                foreground: 'hsl(var(--foreground))',
                card: {
                    DEFAULT: 'hsl(var(--card))',
                    foreground: 'hsl(var(--card-foreground))',
                },
                popover: {
                    DEFAULT: 'hsl(var(--popover))',
                    foreground: 'hsl(var(--popover-foreground))',
                },
                primary: {
                    DEFAULT: 'hsl(var(--primary))',
                    foreground: 'hsl(var(--primary-foreground))',
                },
                secondary: {
                    DEFAULT: 'hsl(var(--secondary))',
                    foreground: 'hsl(var(--secondary-foreground))',
                },
                muted: {
                    DEFAULT: 'hsl(var(--muted))',
                    foreground: 'hsl(var(--muted-foreground))',
                },
                accent: {
                    DEFAULT: 'hsl(var(--accent))',
                    foreground: 'hsl(var(--accent-foreground))',
                },
                destructive: {
                    DEFAULT: 'hsl(var(--destructive))',
                    foreground: 'hsl(var(--destructive-foreground))',
                },
                border: 'hsl(var(--border))',
                input: 'hsl(var(--input))',
                ring: 'hsl(var(--ring))',
                chart: {
                    1: 'hsl(var(--chart-1))',
                    2: 'hsl(var(--chart-2))',
                    3: 'hsl(var(--chart-3))',
                    4: 'hsl(var(--chart-4))',
                    5: 'hsl(var(--chart-5))',
                },
                sidebar: {
                    DEFAULT: 'hsl(var(--sidebar-background))',
                    foreground: 'hsl(var(--sidebar-foreground))',
                    primary: 'hsl(var(--sidebar-primary))',
                    'primary-foreground': 'hsl(var(--sidebar-primary-foreground))',
                    accent: 'hsl(var(--sidebar-accent))',
                    'accent-foreground': 'hsl(var(--sidebar-accent-foreground))',
                    border: 'hsl(var(--sidebar-border))',
                    ring: 'hsl(var(--sidebar-ring))',
                },
            },
        },
    },
    plugins: [require('tailwindcss-animate')],
};
