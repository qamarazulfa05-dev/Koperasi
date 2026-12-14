<script setup>
defineProps({
    label: String,
    value: [String, Number],
    hint: String,
    tone: { type: String, default: 'brand' },
});

const tones = {
    brand: 'bg-brand-50 text-brand-700',
    emerald: 'bg-emerald-50 text-emerald-700',
    amber: 'bg-amber-50 text-amber-700',
    rose: 'bg-rose-50 text-rose-700',
};
</script>

<template>
    <div class="bg-white rounded-2xl border border-brand-100 p-5 shadow-sm">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm text-slate-500">{{ label }}</p>
                <p class="text-2xl font-bold text-slate-900 mt-2">{{ value }}</p>
                <p v-if="hint" class="text-xs text-slate-500 mt-2">{{ hint }}</p>
            </div>
            <div :class="tones[tone]" class="h-11 w-11 rounded-xl flex items-center justify-center font-bold">●</div>
        </div>
    </div>
</template>
