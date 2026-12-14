<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatCurrency } from '@/utils/format';

const toast = useToastStore();
const loading = ref(true);
const products = ref([]);
const categories = ref([]);
const search = ref('');
const categoryFilter = ref('');
const modalOpen = ref(false);
const detailOpen = ref(false);
const saving = ref(false);
const editing = ref(null);
const selected = ref(null);
const form = reactive({ category_id: '', sku: '', name: '', price: '', stock: 0, is_active: true });

const filtered = computed(() => products.value);

async function load() {
    loading.value = true;
    try {
        const params = {};
        if (search.value) params.search = search.value;
        if (categoryFilter.value) params.category_id = categoryFilter.value;
        const [productsRes, categoriesRes] = await Promise.all([client.get('/products', { params }), client.get('/categories')]);
        products.value = productsRes.data.data || [];
        categories.value = categoriesRes.data.data || [];
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal memuat barang.'));
    } finally {
        loading.value = false;
    }
}

function openCreate() {
    editing.value = null;
    Object.assign(form, { category_id: categories.value[0]?.id || '', sku: '', name: '', price: '', stock: 0, is_active: true });
    modalOpen.value = true;
}

function openEdit(product) {
    editing.value = product;
    Object.assign(form, {
        category_id: product.category?.id || '',
        sku: product.sku,
        name: product.name,
        price: product.price,
        stock: product.stock,
        is_active: product.is_active,
    });
    modalOpen.value = true;
}

function openDetail(product) {
    selected.value = product;
    detailOpen.value = true;
}

async function save() {
    if (!form.category_id || !form.sku || !form.name || form.price === '' || (!editing.value && form.stock === '')) {
        return toast.error('Lengkapi semua field wajib.');
    }
    saving.value = true;
    try {
        const payload = {
            category_id: Number(form.category_id),
            sku: form.sku,
            name: form.name,
            price: Number(form.price),
            is_active: Boolean(form.is_active),
        };
        if (editing.value) {
            // Stock is intentionally omitted: it may only change through the
            // inventory adjustment endpoint so every mutation is auditable.
            await client.put(`/products/${editing.value.id}`, payload);
            toast.success('Barang diperbarui.');
        } else {
            payload.stock = Number(form.stock);
            await client.post('/products', payload);
            toast.success('Barang ditambahkan.');
        }
        modalOpen.value = false;
        await load();
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal menyimpan barang.'));
    } finally {
        saving.value = false;
    }
}

async function remove(product) {
    if (!confirm(`Hapus/nonaktifkan barang "${product.name}"?`)) return;
    try {
        const { data } = await client.delete(`/products/${product.id}`);
        toast.success(data.message || 'Barang diproses.');
        await load();
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal menghapus barang.'));
    }
}

async function toggleActive(product) {
    try {
        await client.patch(`/products/${product.id}/toggle-active`);
        toast.success('Status barang diperbarui.');
        await load();
    } catch (error) {
        toast.error(getErrorMessage(error, 'Gagal mengubah status.'));
    }
}

let searchTimer;
function onSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(load, 300);
}

onMounted(load);
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-slate-900">Manajemen Barang</h2>
                <p class="text-slate-500">Kelola data barang, harga, dan status aktif.</p>
            </div>
            <button class="px-4 py-2.5 rounded-xl bg-brand-600 text-white font-medium hover:bg-brand-700" @click="openCreate">Tambah Barang</button>
        </div>

        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm p-4 flex flex-col md:flex-row gap-3">
            <input v-model="search" class="w-full md:max-w-xs rounded-xl border-brand-200" placeholder="Cari nama atau SKU..." @input="onSearch" />
            <select v-model="categoryFilter" class="w-full md:max-w-xs rounded-xl border-brand-200" @change="load">
                <option value="">Semua kategori</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
        </div>

        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm">
            <LoadingSpinner v-if="loading" />
            <div v-else-if="!filtered.length" class="p-6"><EmptyState title="Barang tidak ditemukan" description="Coba ubah pencarian/filter atau tambah barang baru." /></div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-brand-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-3 text-left">SKU</th>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Kategori</th>
                            <th class="px-4 py-3 text-right">Harga</th>
                            <th class="px-4 py-3 text-right">Stok</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="product in filtered" :key="product.id" class="border-t border-brand-100">
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ product.sku }}</td>
                            <td class="px-4 py-3 font-medium text-slate-800">{{ product.name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ product.category?.name }}</td>
                            <td class="px-4 py-3 text-right">{{ formatCurrency(product.price) }}</td>
                            <td class="px-4 py-3 text-right">{{ product.stock }}</td>
                            <td class="px-4 py-3"><div class="flex gap-2"><StatusBadge :status="product.stock_status" /><StatusBadge :status="product.is_active ? 'active' : 'inactive'" /></div></td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2 flex-wrap">
                                    <button class="px-2.5 py-1.5 rounded-lg border" @click="openDetail(product)">Detail</button>
                                    <button class="px-2.5 py-1.5 rounded-lg border" @click="openEdit(product)">Edit</button>
                                    <button class="px-2.5 py-1.5 rounded-lg border" @click="toggleActive(product)">{{ product.is_active ? 'Nonaktif' : 'Aktifkan' }}</button>
                                    <button class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-rose-600" @click="remove(product)">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <ModalDialog :show="modalOpen" :title="editing ? 'Edit Barang' : 'Tambah Barang'" max-width="max-w-2xl" @close="modalOpen = false">
            <form class="grid sm:grid-cols-2 gap-4" @submit.prevent="save">
                <div><label class="text-sm font-medium">Kategori</label><select v-model="form.category_id" class="mt-1 w-full rounded-xl border-brand-200"><option value="">Pilih kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
                <div><label class="text-sm font-medium">SKU</label><input v-model="form.sku" class="mt-1 w-full rounded-xl border-brand-200" /></div>
                <div class="sm:col-span-2"><label class="text-sm font-medium">Nama Barang</label><input v-model="form.name" class="mt-1 w-full rounded-xl border-brand-200" /></div>
                <div><label class="text-sm font-medium">Harga</label><input v-model="form.price" type="number" min="0" step="0.01" class="mt-1 w-full rounded-xl border-brand-200" /></div>
                <div>
                    <label class="text-sm font-medium">Stok</label>
                    <input v-model="form.stock" type="number" min="0" :disabled="Boolean(editing)" class="mt-1 w-full rounded-xl border-brand-200 disabled:bg-brand-100" />
                    <p v-if="editing" class="mt-1 text-xs text-slate-500">Stok hanya berubah melalui menu Inventaris / koreksi stok.</p>
                </div>
                <label class="flex items-center gap-2 sm:col-span-2 text-sm"><input v-model="form.is_active" type="checkbox" class="rounded border-brand-200 text-brand-600" /> Aktif</label>
                <div class="sm:col-span-2 flex justify-end gap-3 pt-2">
                    <button type="button" class="px-4 py-2 rounded-xl border" @click="modalOpen = false">Batal</button>
                    <button :disabled="saving" class="px-4 py-2 rounded-xl bg-brand-600 text-white disabled:opacity-60">{{ saving ? 'Menyimpan...' : 'Simpan' }}</button>
                </div>
            </form>
        </ModalDialog>

        <ModalDialog :show="detailOpen" title="Detail Barang" @close="detailOpen = false">
            <div v-if="selected" class="space-y-3 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">SKU</span><span class="font-medium">{{ selected.sku }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Nama</span><span class="font-medium">{{ selected.name }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Kategori</span><span class="font-medium">{{ selected.category?.name }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Harga</span><span class="font-medium">{{ formatCurrency(selected.price) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Stok</span><span class="font-medium">{{ selected.stock }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Status Stok</span><StatusBadge :status="selected.stock_status" /></div>
                <div class="flex justify-between"><span class="text-slate-500">Aktif</span><StatusBadge :status="selected.is_active ? 'active' : 'inactive'" /></div>
            </div>
        </ModalDialog>
    </div>
</template>
