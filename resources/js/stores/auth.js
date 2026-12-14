import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';

function readStoredUser() {
    try {
        const raw = localStorage.getItem('koperasi_user');
        return raw ? JSON.parse(raw) : null;
    } catch {
        // Corrupted local state must not white-screen the whole SPA.
        localStorage.removeItem('koperasi_user');
        return null;
    }
}

export const useAuthStore = defineStore('auth', () => {
    const token = ref(localStorage.getItem('koperasi_token') || '');
    const user = ref(readStoredUser());
    const loading = ref(false);
    const sessionValidated = ref(false);

    const isAuthenticated = computed(() => Boolean(token.value));
    const isAdmin = computed(() => user.value?.role === 'admin');

    function setSession(nextToken, nextUser) {
        token.value = nextToken;
        user.value = nextUser;
        sessionValidated.value = true;
        localStorage.setItem('koperasi_token', nextToken);
        localStorage.setItem('koperasi_user', JSON.stringify(nextUser));
    }

    function clearSession() {
        token.value = '';
        user.value = null;
        sessionValidated.value = false;
        localStorage.removeItem('koperasi_token');
        localStorage.removeItem('koperasi_user');
    }

    async function login(credentials) {
        const toast = useToastStore();
        loading.value = true;
        try {
            const { data } = await client.post('/auth/login', credentials);
            setSession(data.data.token, data.data.user);
            toast.success('Login berhasil.');
            return data.data.user;
        } catch (error) {
            toast.error(getErrorMessage(error, 'Login gagal.'));
            throw error;
        } finally {
            loading.value = false;
        }
    }

    async function fetchMe() {
        if (!token.value) {
            sessionValidated.value = true;
            return null;
        }

        try {
            const { data } = await client.get('/auth/me');
            user.value = data.data;
            localStorage.setItem('koperasi_user', JSON.stringify(data.data));
            return data.data;
        } catch {
            clearSession();
            return null;
        } finally {
            sessionValidated.value = true;
        }
    }

    async function logout() {
        const toast = useToastStore();
        try {
            await client.post('/auth/logout');
        } catch {
            // Local session is still cleared below.
        } finally {
            clearSession();
            toast.info('Anda telah logout.');
        }
    }

    return { token, user, loading, sessionValidated, isAuthenticated, isAdmin, login, fetchMe, logout };
});
