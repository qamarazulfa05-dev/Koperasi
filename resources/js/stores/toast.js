import { defineStore } from 'pinia';
import { ref } from 'vue';

export const useToastStore = defineStore('toast', () => {
    const toasts = ref([]);
    let id = 0;

    function push(type, message, timeout = 3500) {
        const toast = { id: ++id, type, message };
        toasts.value.push(toast);
        setTimeout(() => remove(toast.id), timeout);
    }

    function remove(toastId) {
        toasts.value = toasts.value.filter((toast) => toast.id !== toastId);
    }

    return {
        toasts,
        success: (message) => push('success', message),
        error: (message) => push('error', message, 5000),
        info: (message) => push('info', message),
        remove,
    };
});
