<script setup>
import { useToastStore } from '@/stores/toast';

const toast = useToastStore();
const styles = {
    success: 'bg-emerald-600',
    error: 'bg-rose-600',
    info: 'bg-brand-700',
};
</script>

<template>
    <div class="fixed top-4 right-4 z-[100] space-y-3 w-[min(24rem,calc(100vw-2rem))]">
        <div
            v-for="item in toast.toasts"
            :key="item.id"
            :class="styles[item.type]"
            class="text-white px-4 py-3 rounded-xl shadow-lg flex items-start justify-between gap-3"
        >
            <p class="text-sm leading-6">{{ item.message }}</p>
            <button class="text-white/80 hover:text-white" @click="toast.remove(item.id)">✕</button>
        </div>
    </div>
</template>
