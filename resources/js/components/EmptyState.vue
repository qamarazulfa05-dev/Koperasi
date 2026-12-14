<script setup>
defineProps({
    title: { type: String, default: 'Tidak ada data' },
    description: { type: String, default: 'Data belum tersedia.' },
});
</script>

<template>
    <div class="text-center py-12 px-4 border border-dashed border-brand-100 rounded-2xl bg-brand-50/60">
        <p class="font-semibold text-slate-700">{{ title }}</p>
        <p class="text-sm text-slate-500 mt-1">{{ description }}</p>
    </div>
</template>
