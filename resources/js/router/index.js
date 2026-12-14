import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AppLayout from '@/layouts/AppLayout.vue';
import LoginPage from '@/pages/LoginPage.vue';
import DashboardPage from '@/pages/DashboardPage.vue';
import ProductsPage from '@/pages/ProductsPage.vue';
import CategoriesPage from '@/pages/CategoriesPage.vue';
import InventoryPage from '@/pages/InventoryPage.vue';
import PosPage from '@/pages/PosPage.vue';
import TransactionsPage from '@/pages/TransactionsPage.vue';
import ReportsPage from '@/pages/ReportsPage.vue';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/login', name: 'login', component: LoginPage, meta: { guest: true } },
        {
            path: '/',
            component: AppLayout,
            meta: { auth: true },
            children: [
                { path: '', redirect: '/dashboard' },
                { path: 'dashboard', name: 'dashboard', component: DashboardPage },
                { path: 'products', name: 'products', component: ProductsPage, meta: { role: 'admin' } },
                { path: 'categories', name: 'categories', component: CategoriesPage, meta: { role: 'admin' } },
                { path: 'inventory', name: 'inventory', component: InventoryPage, meta: { role: 'admin' } },
                { path: 'pos', name: 'pos', component: PosPage },
                { path: 'transactions', name: 'transactions', component: TransactionsPage },
                { path: 'reports', name: 'reports', component: ReportsPage, meta: { role: 'admin' } },
            ],
        },
        { path: '/:pathMatch(.*)*', redirect: '/dashboard' },
    ],
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    if (auth.token && !auth.sessionValidated) {
        await auth.fetchMe();
    }

    if (to.meta.auth && !auth.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (to.meta.guest && auth.isAuthenticated) {
        return { name: 'dashboard' };
    }
    if (to.meta.role && auth.user?.role !== to.meta.role) {
        return { name: 'dashboard' };
    }
    return true;
});

export default router;
