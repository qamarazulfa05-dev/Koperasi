import axios from 'axios';

const client = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

client.interceptors.request.use((config) => {
    const token = localStorage.getItem('koperasi_token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

client.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            localStorage.removeItem('koperasi_token');
            localStorage.removeItem('koperasi_user');
            if (window.location.pathname !== '/login') {
                window.location.href = '/login';
            }
        }
        return Promise.reject(error);
    },
);

export function getErrorMessage(error, fallback = 'Terjadi kesalahan.') {
    const data = error?.response?.data;
    const message = typeof data?.message === 'string' ? data.message.trim() : '';

    // Business exceptions carry the actionable message and structured context.
    // Only genuine validation failures should be replaced by field details.
    if (message && message !== 'Validasi gagal.') {
        return message;
    }

    if (data?.errors) {
        const details = Object.values(data.errors).flat().filter(Boolean);
        if (details.length) return details.join(' ');
    }

    return message || fallback;
}

export default client;
