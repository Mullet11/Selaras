<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowLeftRight, CircleAlert, Eye, EyeOff, LoaderCircle } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Masuk" />

    <!-- Layar Masuk (Figma): kartu 400px di tengah kanvas -->
    <div class="flex min-h-svh items-center justify-center bg-canvas p-6">
        <main class="w-full max-w-[400px] rounded-lg border border-line bg-surface p-[25px]">
            <div class="flex items-center gap-2">
                <span class="inline-flex size-8 items-center justify-center rounded-md bg-daun-700 text-white" aria-hidden="true">
                    <ArrowLeftRight class="size-5" />
                </span>
                <h1 class="text-[25px] font-bold leading-8 text-daun-700">SELARAS</h1>
            </div>
            <p class="mt-1 text-base text-ink-muted">Stok gudang dan toko online selalu selaras</p>

            <div v-if="status" role="status" class="mt-6 rounded-md border border-status-aman-bar/40 bg-status-aman-bg px-3 py-2.5 text-sm text-status-aman-fg">
                {{ status }}
            </div>

            <div
                v-if="form.errors.email"
                id="login-error"
                role="alert"
                class="mt-6 flex items-center gap-2 rounded-md border border-[#F3B7B2] bg-status-habis-bg px-3 py-2.5 text-sm text-status-habis-fg"
            >
                <CircleAlert class="size-[18px] shrink-0" aria-hidden="true" />
                {{ form.errors.email }}
            </div>

            <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
                <div class="grid gap-1.5">
                    <Label for="email" class="text-[13px] font-semibold">Email</Label>
                    <Input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autofocus
                        tabindex="1"
                        autocomplete="email"
                        placeholder="nama@contoh.com"
                        :aria-invalid="form.errors.email ? true : undefined"
                        :aria-describedby="form.errors.email ? 'login-error' : undefined"
                    />
                </div>

                <div class="grid gap-1.5">
                    <div class="flex items-center justify-between">
                        <Label for="password" class="text-[13px] font-semibold">Kata sandi</Label>
                        <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-[13px]" :tabindex="6">Lupa kata sandi?</TextLink>
                    </div>
                    <div class="relative">
                        <Input
                            id="password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            tabindex="2"
                            autocomplete="current-password"
                            placeholder="Kata sandi"
                            class="pr-11"
                        />
                        <button
                            type="button"
                            class="absolute right-1 top-1/2 inline-flex size-9 -translate-y-1/2 items-center justify-center rounded-md text-ink-muted hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                            :aria-pressed="showPassword"
                            tabindex="3"
                            @click="showPassword = !showPassword"
                        >
                            <EyeOff v-if="showPassword" class="size-5" aria-hidden="true" />
                            <Eye v-else class="size-5" aria-hidden="true" />
                        </button>
                    </div>
                    <InputError :message="form.errors.password" />
                </div>

                <Label for="remember" class="flex items-center gap-2 text-sm font-normal text-ink-muted">
                    <Checkbox id="remember" v-model:checked="form.remember" tabindex="4" />
                    <span>Ingat saya</span>
                </Label>

                <Button type="submit" size="header" class="w-full" tabindex="5" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                    Masuk
                </Button>
            </form>

            <footer class="mt-6 flex items-center justify-between border-t border-line pt-4 text-sm text-ink-muted">
                <span>UMKM Toko Kirana</span>
                <span>Terhubung ke Shopify</span>
            </footer>
        </main>
    </div>
</template>
