<script setup>
import { reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();
const route = useRoute();
const form = reactive({ email: '', password: '' });
const errors = reactive({ email: '', password: '' });

function validate() {
    errors.email = !form.email ? 'Email wajib diisi.' : !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email) ? 'Format email tidak valid.' : '';
    errors.password = !form.password ? 'Password wajib diisi.' : form.password.length < 6 ? 'Password minimal 6 karakter.' : '';
    return !errors.email && !errors.password;
}

async function submit() {
    if (!validate()) return;
    try {
        await auth.login(form);
        const redirect = route.query.redirect;
        const target = typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')
            ? redirect
            : '/dashboard';
        router.push(target);
    } catch {
        // toast handled in store
    }
}
</script>

<template>
    <div class="min-h-screen bg-brand-900 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_top,_rgba(236,75,143,0.35),_transparent_45%),linear-gradient(to_bottom,_#2b0a1a,_#7a1745)]"></div>
        <div class="relative w-full max-w-5xl grid lg:grid-cols-2 bg-white/5 border border-white/10 rounded-3xl overflow-hidden shadow-2xl backdrop-blur">
            <div class="hidden lg:flex flex-col justify-between p-10 text-white bg-gradient-to-br from-brand-600/90 to-brand-900/90">
                <div>
                    <p class="text-sm uppercase tracking-[0.25em] text-brand-100">Smart Koperasi</p>
                    <h1 class="text-4xl font-bold mt-4 leading-tight">Kelola inventaris, kasir, dan laporan dalam satu dashboard.</h1>
                    <p class="mt-4 text-brand-100/90 max-w-md">Sistem koperasi kampus dengan transaksi aman, stok terkunci, dan laporan real-time dari backend API.</p>
                </div>
            </div>
            <div class="bg-white p-8 sm:p-10">
                <div class="mb-8">
                    <p class="text-sm font-semibold text-brand-600">Selamat datang</p>
                    <h2 class="text-3xl font-bold text-slate-900 mt-1">Login ke sistem</h2>
                    <p class="text-slate-500 mt-2">Masukkan kredensial Anda untuk melanjutkan.</p>
                </div>
                <form class="space-y-5" @submit.prevent="submit">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                        <input v-model="form.email" type="email" class="w-full rounded-xl border-brand-200 focus:border-brand-500 focus:ring-brand-500" placeholder="nama@koperasi.test" />
                        <p v-if="errors.email" class="text-sm text-rose-600 mt-1">{{ errors.email }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                        <input v-model="form.password" type="password" class="w-full rounded-xl border-brand-200 focus:border-brand-500 focus:ring-brand-500" placeholder="Masukkan password" />
                        <p v-if="errors.password" class="text-sm text-rose-600 mt-1">{{ errors.password }}</p>
                    </div>
                    <button :disabled="auth.loading" class="w-full py-3 rounded-xl bg-brand-600 text-white font-semibold hover:bg-brand-700 disabled:opacity-60">
                        {{ auth.loading ? 'Memproses...' : 'Masuk' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
