<script setup>
import { onMounted, reactive, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { formatCurrency, formatDate, todayDate } from '@/utils/format';

const toast = useToastStore();
const loading = ref(true);
const sales = ref([]);
const selected = ref(null);
const detailOpen = ref(false);
const detailLoading = ref(false);
const filters = reactive({ from: '', to: '' });

async function load() {
  loading.value = true;
  try {
    const params = {};
    if (filters.from) params.from = filters.from;
    if (filters.to) params.to = filters.to;
    const { data } = await client.get('/sales', { params });
    sales.value = data.data || [];
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat riwayat transaksi.'));
  } finally {
    loading.value = false;
  }
}

async function openDetail(sale) {
  detailOpen.value = true;
  detailLoading.value = true;
  selected.value = null;
  try {
    const { data } = await client.get(`/sales/${sale.id}`);
    selected.value = data.data;
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat detail transaksi.'));
    detailOpen.value = false;
  } finally {
    detailLoading.value = false;
  }
}

function setToday() {
  const t = todayDate();
  filters.from = t;
  filters.to = t;
  load();
}

function clearFilters() {
  filters.from = '';
  filters.to = '';
  load();
}

onMounted(load);
</script>

<template>
  <div class="space-y-6">
    <div>
      <h2 class="text-2xl font-bold text-slate-900">Riwayat Transaksi</h2>
      <p class="text-slate-500">Lihat daftar transaksi, filter tanggal, dan detail item.</p>
    </div>

    <div class="bg-white rounded-2xl border border-brand-100 shadow-sm p-4 flex flex-col md:flex-row gap-3 md:items-end">
      <div>
        <label class="block text-xs font-medium text-slate-500 mb-1">Dari</label>
        <input v-model="filters.from" type="date" class="rounded-xl border-brand-200" />
      </div>
      <div>
        <label class="block text-xs font-medium text-slate-500 mb-1">Sampai</label>
        <input v-model="filters.to" type="date" class="rounded-xl border-brand-200" />
      </div>
      <div class="flex gap-2">
        <button class="px-4 py-2 rounded-xl bg-brand-600 text-white font-medium hover:bg-brand-700" @click="load">Terapkan</button>
        <button class="px-4 py-2 rounded-xl border border-brand-100 hover:bg-brand-50" @click="setToday">Hari Ini</button>
        <button class="px-4 py-2 rounded-xl border border-brand-100 hover:bg-brand-50" @click="clearFilters">Reset</button>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-brand-100 shadow-sm">
      <LoadingSpinner v-if="loading" />
      <div v-else-if="!sales.length" class="p-6">
        <EmptyState title="Tidak ada transaksi" description="Belum ada transaksi pada periode/filter ini." />
      </div>
      <div v-else class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-brand-50 text-slate-600">
            <tr>
              <th class="px-4 py-3 text-left">Invoice</th>
              <th class="px-4 py-3 text-left">Tanggal</th>
              <th class="px-4 py-3 text-left">Kasir</th>
              <th class="px-4 py-3 text-right">Total</th>
              <th class="px-4 py-3 text-right">Bayar</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="sale in sales" :key="sale.id" class="border-t border-brand-100">
              <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ sale.invoice_no }}</td>
              <td class="px-4 py-3 text-slate-600">{{ formatDate(sale.sold_at) }}</td>
              <td class="px-4 py-3 text-slate-600">{{ sale.kasir?.name || '-' }}</td>
              <td class="px-4 py-3 text-right font-semibold">{{ formatCurrency(sale.total_amount) }}</td>
              <td class="px-4 py-3 text-right text-slate-600">{{ formatCurrency(sale.paid_amount) }}</td>
              <td class="px-4 py-3 text-right">
                <button class="px-3 py-1.5 rounded-lg border border-brand-100 hover:bg-brand-50" @click="openDetail(sale)">Detail</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <ModalDialog :show="detailOpen" title="Detail Transaksi" max-width="max-w-3xl" @close="detailOpen = false">
      <LoadingSpinner v-if="detailLoading" />
      <div v-else-if="selected" class="space-y-4 text-sm">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 bg-brand-50 rounded-xl p-4">
          <div><p class="text-slate-500">Invoice</p><p class="font-semibold font-mono">{{ selected.invoice_no }}</p></div>
          <div><p class="text-slate-500">Tanggal</p><p class="font-semibold">{{ formatDate(selected.sold_at) }}</p></div>
          <div><p class="text-slate-500">Kasir</p><p class="font-semibold">{{ selected.kasir?.name || '-' }}</p></div>
          <div><p class="text-slate-500">Item</p><p class="font-semibold">{{ (selected.items || []).length }}</p></div>
        </div>
        <div class="overflow-x-auto border border-brand-100 rounded-xl">
          <table class="min-w-full text-sm">
            <thead class="bg-brand-50">
              <tr>
                <th class="px-4 py-2 text-left">Barang</th>
                <th class="px-4 py-2 text-right">Harga</th>
                <th class="px-4 py-2 text-right">Qty</th>
                <th class="px-4 py-2 text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in selected.items || []" :key="item.id" class="border-t border-brand-100">
                <td class="px-4 py-2">{{ item.product_name_snapshot }}</td>
                <td class="px-4 py-2 text-right">{{ formatCurrency(item.unit_price_snapshot) }}</td>
                <td class="px-4 py-2 text-right">{{ item.quantity }}</td>
                <td class="px-4 py-2 text-right font-medium">{{ formatCurrency(item.subtotal) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="space-y-2 border-t border-brand-100 pt-4 max-w-xs ml-auto">
          <div class="flex justify-between"><span class="text-slate-500">Total</span><span class="font-bold">{{ formatCurrency(selected.total_amount) }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500">Bayar</span><span>{{ formatCurrency(selected.paid_amount) }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500">Kembalian</span><span class="font-semibold text-emerald-600">{{ formatCurrency(selected.change_amount) }}</span></div>
        </div>
      </div>
    </ModalDialog>
  </div>
</template>
