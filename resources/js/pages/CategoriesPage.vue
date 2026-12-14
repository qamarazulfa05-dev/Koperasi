<script setup>
import { onMounted, reactive, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import ModalDialog from '@/components/ModalDialog.vue';

const toast = useToastStore();
const loading = ref(true);
const categories = ref([]);
const modalOpen = ref(false);
const saving = ref(false);
const editing = ref(null);
const form = reactive({ name: '' });

async function load() {
    loading.value = true;
    try {
        const { data } = await client.get('/categories');
        categories.value = data.data || [];
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal memuat kategori.'));
    } finally {
        loading.value = false;
    }
}

function openCreate() {
    editing.value = null;
    form.name = '';
    modalOpen.value = true;
}

function openEdit(category) {
    editing.value = category;
    form.name = category.name;
    modalOpen.value = true;
}

async function save() {
    if (!form.name.trim()) return toast.error('Nama kategori wajib diisi.');
    saving.value = true;
    try {
        if (editing.value) {
            await client.put(`/categories/${editing.value.id}`, { name: form.name.trim() });
            toast.success('Kategori diperbarui.');
        } else {
            await client.post('/categories', { name: form.name.trim() });
            toast.success('Kategori ditambahkan.');
        }
        modalOpen.value = false;
        await load();
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal menyimpan kategori.'));
    } finally {
        saving.value = false;
    }
}

async function remove(category) {
    if (!confirm(`Hapus kategori "${category.name}"?`)) return;
    try {
        await client.delete(`/categories/${category.id}`);
        toast.success('Kategori dihapus.');
        await load();
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal menghapus kategori.'));
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-slate-900">Manajemen Kategori</h2>
                <p class="text-slate-500">Kelola kategori barang koperasi.</p>
            </div>
            <button class="px-4 py-2.5 rounded-xl bg-brand-600 text-white font-medium hover:bg-brand-700" @click="openCreate">Tambah Kategori</button>
        </div>

        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm">
            <LoadingSpinner v-if="loading" />
            <div v-else-if="!categories.length" class="p-6"><EmptyState title="Belum ada kategori" description="Tambahkan kategori pertama untuk mengelompokkan barang." /></div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-brand-50 text-slate-600">
                        <tr>
                            <th class="px-6 py-3 text-left font-medium">Nama Kategori</th>
                            <th class="px-6 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="category in categories" :key="category.id" class="border-t border-brand-100">
                            <td class="px-6 py-4 font-medium text-slate-800">{{ category.name }}</td>
                            <td class="px-6 py-4">
                                <div class="flex justify-end gap-2">
                                    <button class="px-3 py-1.5 rounded-lg border border-brand-100 hover:bg-brand-50" @click="openEdit(category)">Edit</button>
                                    <button class="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50" @click="remove(category)">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <ModalDialog :show="modalOpen" :title="editing ? 'Edit Kategori' : 'Tambah Kategori'" @close="modalOpen = false">
            <form class="space-y-4" @submit.prevent="save">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Nama kategori</label>
                    <input v-model="form.name" class="w-full rounded-xl border-brand-200 focus:border-brand-500 focus:ring-brand-500" placeholder="Contoh: Minuman" />
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" class="px-4 py-2 rounded-xl border border-brand-100" @click="modalOpen = false">Batal</button>
                    <button :disabled="saving" class="px-4 py-2 rounded-xl bg-brand-600 text-white disabled:opacity-60">{{ saving ? 'Menyimpan...' : 'Simpan' }}</button>
                </div>
            </form>
        </ModalDialog>
    </div>
</template>
