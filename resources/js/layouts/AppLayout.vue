<script setup>
import { computed, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const mobileOpen = ref(false);

const navItems = computed(() => {
    const items = [
        { to: '/dashboard', label: 'Dashboard', roles: ['admin', 'kasir'] },
        { to: '/products', label: 'Barang', roles: ['admin'] },
        { to: '/categories', label: 'Kategori', roles: ['admin'] },
        { to: '/inventory', label: 'Inventaris', roles: ['admin'] },
        { to: '/pos', label: 'Kasir POS', roles: ['admin', 'kasir'] },
        { to: '/transactions', label: 'Riwayat', roles: ['admin', 'kasir'] },
        { to: '/reports', label: 'Laporan', roles: ['admin'] },
    ];
    return items.filter((item) => item.roles.includes(auth.user?.role));
});

async function handleLogout() {
    await auth.logout();
    router.push('/login');
}
</script>

<template>
    <div class="min-h-screen bg-brand-50 lg:flex">
        <div v-if="mobileOpen" class="fixed inset-0 bg-brand-900/40 z-30 lg:hidden" @click="mobileOpen = false" />
        <aside :class="mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" class="fixed lg:static inset-y-0 left-0 z-40 w-72 bg-brand-900 text-white transition-transform duration-200 flex flex-col">
            <div class="px-6 py-6 border-b border-white/10">
                <p class="text-xs uppercase tracking-[0.2em] text-brand-200">Smart System</p>
                <h1 class="text-xl font-bold mt-1">Koperasi Kampus</h1>
            </div>
            <nav class="p-4 space-y-1 flex-1">
                <RouterLink
                    v-for="item in navItems"
                    :key="item.to"
                    :to="item.to"
                    class="flex items-center px-4 py-3 rounded-xl text-sm font-medium transition"
                    :class="route.path.startsWith(item.to) ? 'bg-brand-600 text-white' : 'text-brand-100 hover:bg-white/10 hover:text-white'"
                    @click="mobileOpen = false"
                >
                    {{ item.label }}
                </RouterLink>
            </nav>
            <div class="p-4 border-t border-white/10">
                <div class="px-4 py-3 rounded-xl bg-white/5">
                    <p class="text-sm font-medium">{{ auth.user?.name }}</p>
                    <p class="text-xs text-brand-200 capitalize">{{ auth.user?.role }}</p>
                </div>
            </div>
        </aside>

        <div class="flex-1 min-w-0">
            <header class="sticky top-0 z-20 bg-white/90 backdrop-blur border-b border-brand-100">
                <div class="px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <button class="lg:hidden p-2 rounded-lg border border-brand-100" @click="mobileOpen = true">☰</button>
                        <div>
                            <p class="text-xs text-slate-500">Smart Koperasi</p>
                            <p class="font-semibold text-slate-800 capitalize">{{ route.name }}</p>
                        </div>
                    </div>
                    <button class="px-4 py-2 text-sm font-medium rounded-lg bg-brand-600 text-white hover:bg-brand-700" @click="handleLogout">Logout</button>
                </div>
            </header>
            <main class="px-4 sm:px-6 lg:px-8 py-6">
                <RouterView />
            </main>
        </div>
    </div>
</template>
