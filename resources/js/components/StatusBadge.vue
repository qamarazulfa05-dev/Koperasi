<script setup>
import { computed } from 'vue';

const props = defineProps({ status: String });
const classes = computed(() => {
    const map = {
        tersedia: 'bg-emerald-100 text-emerald-700',
        menipis: 'bg-amber-100 text-amber-700',
        habis: 'bg-rose-100 text-rose-700',
        active: 'bg-emerald-100 text-emerald-700',
        inactive: 'bg-brand-100 text-slate-600',
    };
    return map[props.status] || 'bg-brand-100 text-slate-600';
});
</script>

<template>
    <span :class="classes" class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold capitalize">{{ status }}</span>
</template>
