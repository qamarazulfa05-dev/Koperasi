<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/utils/format';

const toast = useToastStore();
const loading = ref(true);
const products = ref([]);
const movements = ref([]);
const selectedProductId = ref('');
const modalOpen = ref(false);
const saving = ref(false);
const form = reactive({ product_id: '', type: 'in', quantity: 1, note: '' });

const selectedProduct = computed(() => products.value.find((p) => String(p.id) === String(selectedProductId.value)));

async function loadProducts() {
  const { data } = await client.get('/products', { params: { is_active: 1 } });
  products.value = (data.data || []).filter((p) => p.is_active);
  if (!selectedProductId.value && products.value.length) {
    selectedProductId.value = String(products.value[0].id);
  }
}

async function loadMovements() {
  if (!selectedProductId.value) {
    movements.value = [];
    return;
  }
  const { data } = await client.get(`/products/${selectedProductId.value}/stock-movements`);
  movements.value = data.data || [];
}

async function load() {
  loading.value = true;
  try {
    await loadProducts();
    await loadMovements();
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat data inventaris.'));
  } finally {
    loading.value = false;
  }
}

function openAdjust(product = null) {
  form.product_id = String(product?.id || selectedProductId.value || '');
  form.type = 'in';
  form.quantity = 1;
  form.note = '';
  modalOpen.value = true;
}

async function submitAdjust() {
  const qty = Number(form.quantity);
  if (!form.product_id) return toast.error('Pilih barang.');
  if (!Number.isInteger(qty) || qty <= 0) return toast.error('Jumlah harus bilangan bulat lebih dari 0.');
  if (!form.note.trim()) return toast.error('Alasan/catatan wajib diisi.');

  saving.value = true;
  try {
    const quantity_change = form.type === 'in' ? qty : -qty;
    await client.post(`/products/${form.product_id}/stock-adjustment`, {
      quantity_change,
      note: form.note.trim(),
    });
    toast.success('Perubahan stok berhasil dicatat.');
    modalOpen.value = false;
    selectedProductId.value = String(form.product_id);
    await loadProducts();
    await loadMovements();
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal mencatat perubahan stok.'));
  } finally {
    saving.value = false;
  }
}

async function onProductChange() {
  try {
    await loadMovements();
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat riwayat stok.'));
  }
}

onMounted(load);
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900">Inventaris</h2>
        <p class="text-slate-500">Catat stok masuk/keluar dan pantau riwayat mutasi.</p>
      </div>
      <button class="px-4 py-2.5 rounded-xl bg-brand-600 text-white font-medium hover:bg-brand-700" @click="openAdjust()">
        Koreksi Stok
      </button>
    </div>

    <LoadingSpinner v-if="loading" />

    <template v-else>
      <div class="grid lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm p-5 space-y-4">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Pilih Barang</label>
            <select v-model="selectedProductId" class="w-full rounded-xl border-brand-200" @change="onProductChange">
              <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.name }} ({{ p.sku }})</option>
            </select>
          </div>

          <div v-if="selectedProduct" class="rounded-xl bg-brand-50 p-4 space-y-3 text-sm">
            <div class="flex justify-between"><span class="text-slate-500">SKU</span><span class="font-medium">{{ selectedProduct.sku }}</span></div>
            <div class="flex justify-between"><span class="text-slate-500">Kategori</span><span class="font-medium">{{ selectedProduct.category?.name || '-' }}</span></div>
            <div class="flex justify-between"><span class="text-slate-500">Stok Saat Ini</span><span class="font-bold text-slate-900">{{ selectedProduct.stock }}</span></div>
            <div class="flex justify-between items-center"><span class="text-slate-500">Status</span><StatusBadge :status="selectedProduct.stock_status" /></div>
            <button class="w-full mt-2 px-4 py-2 rounded-xl border border-brand-100 hover:bg-white" @click="openAdjust(selectedProduct)">
              Stok Masuk / Keluar
            </button>
          </div>
          <EmptyState v-else title="Belum ada barang" description="Tambahkan barang terlebih dahulu." />
        </div>

        <div class="lg:col-span-2 bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
          <div class="px-6 py-4 border-b border-brand-100">
            <h3 class="font-semibold text-slate-900">Riwayat Mutasi Stok</h3>
            <p class="text-sm text-slate-500">{{ selectedProduct?.name || 'Pilih barang untuk melihat mutasi' }}</p>
          </div>
          <div v-if="!movements.length" class="p-6">
            <EmptyState title="Belum ada mutasi" description="Mutasi stok akan muncul setelah ada penyesuaian atau transaksi." />
          </div>
          <div v-else class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-brand-50 text-slate-600">
                <tr>
                  <th class="px-4 py-3 text-left">Waktu</th>
                  <th class="px-4 py-3 text-left">Tipe</th>
                  <th class="px-4 py-3 text-right">Perubahan</th>
                  <th class="px-4 py-3 text-right">Stok Akhir</th>
                  <th class="px-4 py-3 text-left">Ref/Catatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="m in movements" :key="m.id" class="border-t border-brand-100">
                  <td class="px-4 py-3 text-slate-600 whitespace-nowrap">{{ formatDate(m.created_at) }}</td>
                  <td class="px-4 py-3">
                    <span :class="m.type === 'sale' ? 'bg-brand-100 text-brand-700' : 'bg-violet-100 text-violet-700'" class="px-2 py-1 rounded-full text-xs font-semibold capitalize">
                      {{ m.type }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right font-semibold" :class="m.quantity_change > 0 ? 'text-emerald-600' : 'text-rose-600'">
                    {{ m.quantity_change > 0 ? '+' : '' }}{{ m.quantity_change }}
                  </td>
                  <td class="px-4 py-3 text-right">{{ m.stock_after }}</td>
                  <td class="px-4 py-3 text-slate-600">
                    <span v-if="m.sale_invoice_no" class="font-mono text-xs">{{ m.sale_invoice_no }}</span>
                    <span v-else>{{ m.note || '-' }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </template>

    <ModalDialog :show="modalOpen" title="Koreksi Stok" @close="modalOpen = false">
      <form class="space-y-4" @submit.prevent="submitAdjust">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Barang</label>
          <select v-model="form.product_id" class="w-full rounded-xl border-brand-200">
            <option value="">Pilih barang</option>
            <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.name }} (stok: {{ p.stock }})</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Jenis Perubahan</label>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" :class="form.type === 'in' ? 'bg-emerald-600 text-white border-emerald-600' : 'border-brand-100'" class="px-4 py-2 rounded-xl border font-medium" @click="form.type = 'in'">Stok Masuk (+)</button>
            <button type="button" :class="form.type === 'out' ? 'bg-rose-600 text-white border-rose-600' : 'border-brand-100'" class="px-4 py-2 rounded-xl border font-medium" @click="form.type = 'out'">Stok Keluar (-)</button>
          </div>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Jumlah</label>
          <input v-model.number="form.quantity" type="number" min="1" class="w-full rounded-xl border-brand-200" />
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Catatan / Alasan</label>
          <textarea v-model="form.note" rows="3" class="w-full rounded-xl border-brand-200" placeholder="Contoh: Barang datang dari supplier / koreksi selisih opname"></textarea>
        </div>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" class="px-4 py-2 rounded-xl border border-brand-100" @click="modalOpen = false">Batal</button>
          <button :disabled="saving" class="px-4 py-2 rounded-xl bg-brand-600 text-white disabled:opacity-60">{{ saving ? 'Menyimpan...' : 'Simpan' }}</button>
        </div>
      </form>
    </ModalDialog>
  </div>
</template>
