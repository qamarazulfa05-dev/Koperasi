<script setup>
defineProps({
    show: Boolean,
    title: String,
    maxWidth: { type: String, default: 'max-w-lg' },
});
defineEmits(['close']);
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-brand-900/50" @click="$emit('close')" />
        <div :class="maxWidth" class="relative w-full bg-white rounded-2xl shadow-xl border border-brand-100 max-h-[calc(100vh-2rem)] overflow-auto">
            <div class="px-6 py-4 border-b border-brand-100 flex items-center justify-between gap-4">
                <h3 class="text-lg font-semibold text-slate-900">{{ title }}</h3>
                <button class="text-slate-400 hover:text-slate-700" @click="$emit('close')">✕</button>
            </div>
            <div class="p-6"><slot /></div>
        </div>
    </div>
</template>
