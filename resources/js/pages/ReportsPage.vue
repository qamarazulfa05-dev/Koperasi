<script setup>
import { onMounted, reactive, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import StatCard from '@/components/StatCard.vue';
import { formatCurrency, formatDate, monthStartDate, todayDate } from '@/utils/format';

const toast = useToastStore();
const loading = ref(true);
const tab = ref('daily');
const filters = reactive({
  date: todayDate(),
  from: monthStartDate(),
  to: todayDate(),
  limit: 10,
  product_id: '',
});

const products = ref([]);
const daily = ref({ date: '', summary: { transaction_count: 0, total_amount: '0.00' }, sales: [] });
const period = ref({ summary: { transaction_count: 0, total_amount: '0.00' }, sales: [] });
const topProducts = ref([]);
const stockMovements = ref([]);

function dateParams(...dates) {
  return dates.reduce((params, [key, value]) => {
    if (value) params[key] = value;
    return params;
  }, {});
}

async function loadDaily() {
  // An empty date input means "default to today" on the backend. Sending an
  // empty value would fail the required rule and break the whole report tab.
  const { data } = await client.get('/reports/sales/daily', { params: dateParams(['date', filters.date]) });
  daily.value = data.data;
}

async function loadPeriod() {
  const { data } = await client.get('/reports/sales', { params: dateParams(['from', filters.from], ['to', filters.to]) });
  period.value = data.data;
}

async function loadProducts() {
  const { data } = await client.get('/products');
  products.value = data.data || [];
}

async function loadTop() {
  try {
    const params = { limit: filters.limit, ...dateParams(['from', filters.from], ['to', filters.to]) };
    const { data } = await client.get('/reports/top-products', { params });
    topProducts.value = data.data || [];
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat barang terlaris.'));
  }
}

async function loadStock() {
  try {
    const params = dateParams(['from', filters.from], ['to', filters.to]);

    if (filters.product_id) {
      params.product_id = filters.product_id;
    }

    const { data } = await client.get('/reports/stock-movements', { params });
    stockMovements.value = data.data || [];
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat mutasi stok.'));
  }
}

async function load() {
  loading.value = true;
  // One failed report must not discard the other successfully loaded tabs.
  const results = await Promise.allSettled([loadDaily(), loadPeriod(), loadTop(), loadStock(), loadProducts()]);
  const failure = results.find((result) => result.status === 'rejected');
  if (failure) {
    toast.error(getErrorMessage(failure.reason, 'Gagal memuat sebagian laporan.'));
  }
  loading.value = false;
}

onMounted(load);
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900">Laporan</h2>
        <p class="text-slate-500">Laporan penjualan, barang terlaris, dan mutasi stok dari API.</p>
      </div>
      <div class="bg-white border border-brand-100 rounded-2xl p-4 flex flex-col sm:flex-row gap-3 sm:items-end">
        <div>
          <label class="block text-xs font-medium text-slate-500 mb-1">Dari</label>
          <input v-model="filters.from" type="date" class="rounded-xl border-brand-200" />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-500 mb-1">Sampai</label>
          <input v-model="filters.to" type="date" class="rounded-xl border-brand-200" />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-500 mb-1">Harian</label>
          <input v-model="filters.date" type="date" class="rounded-xl border-brand-200" />
        </div>
        <button class="px-4 py-2.5 rounded-xl bg-brand-600 text-white font-medium hover:bg-brand-700" @click="load">Muat Laporan</button>
      </div>
    </div>

    <div class="flex flex-wrap gap-2">
      <button v-for="t in [{id:'daily',l:'Penjualan Harian'},{id:'period',l:'Periode'},{id:'top',l:'Barang Terlaris'},{id:'stock',l:'Mutasi Stok'}]" :key="t.id"
        :class="tab === t.id ? 'bg-brand-600 text-white' : 'bg-white text-slate-700 border-brand-100'"
        class="px-4 py-2 rounded-xl border text-sm font-medium" @click="tab = t.id">{{ t.l }}</button>
    </div>

    <LoadingSpinner v-if="loading" />

    <template v-else>
      <div v-if="tab === 'daily'" class="space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <StatCard label="Transaksi Harian" :value="daily.summary?.transaction_count ?? 0" :hint="`Tanggal ${daily.date || filters.date}`" tone="brand" />
          <StatCard label="Total Penjualan Harian" :value="formatCurrency(daily.summary?.total_amount)" :hint="`Tanggal ${daily.date || filters.date}`" tone="emerald" />
        </div>
        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
          <div v-if="!daily.sales?.length" class="p-6"><EmptyState title="Tidak ada penjualan" description="Belum ada transaksi pada tanggal ini." /></div>
          <div v-else class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-brand-50 text-slate-600"><tr><th class="px-4 py-3 text-left">Invoice</th><th class="px-4 py-3 text-left">Kasir</th><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-right">Total</th></tr></thead>
              <tbody>
                <tr v-for="s in daily.sales" :key="s.id" class="border-t border-brand-100">
                  <td class="px-4 py-3 font-mono text-xs">{{ s.invoice_no }}</td>
                  <td class="px-4 py-3">{{ s.kasir?.name || '-' }}</td>
                  <td class="px-4 py-3">{{ formatDate(s.sold_at) }}</td>
                  <td class="px-4 py-3 text-right font-semibold">{{ formatCurrency(s.total_amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div v-else-if="tab === 'period'" class="space-y-4">
        <div class="grid sm:grid-cols-2 gap-4">
          <StatCard label="Transaksi Periode" :value="period.summary?.transaction_count ?? 0" :hint="`${filters.from} s/d ${filters.to}`" tone="amber" />
          <StatCard label="Total Penjualan Periode" :value="formatCurrency(period.summary?.total_amount)" :hint="`${filters.from} s/d ${filters.to}`" tone="rose" />
        </div>
        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
          <div v-if="!period.sales?.length" class="p-6"><EmptyState title="Tidak ada penjualan" description="Belum ada transaksi pada periode ini." /></div>
          <div v-else class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-brand-50 text-slate-600"><tr><th class="px-4 py-3 text-left">Invoice</th><th class="px-4 py-3 text-left">Kasir</th><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-right">Total</th></tr></thead>
              <tbody>
                <tr v-for="s in period.sales" :key="s.id" class="border-t border-brand-100">
                  <td class="px-4 py-3 font-mono text-xs">{{ s.invoice_no }}</td>
                  <td class="px-4 py-3">{{ s.kasir?.name || '-' }}</td>
                  <td class="px-4 py-3">{{ formatDate(s.sold_at) }}</td>
                  <td class="px-4 py-3 text-right font-semibold">{{ formatCurrency(s.total_amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div v-else-if="tab === 'top'" class="bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-brand-100 flex items-center gap-3">
          <h3 class="font-semibold text-slate-900">Barang Terlaris</h3>
          <select v-model.number="filters.limit" class="rounded-lg border-brand-200 text-sm py-1.5" @change="loadTop">
            <option :value="5">Top 5</option><option :value="10">Top 10</option><option :value="20">Top 20</option>
          </select>
        </div>
        <div v-if="!topProducts.length" class="p-6"><EmptyState title="Belum ada data" description="Belum ada penjualan pada periode ini." /></div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead class="bg-brand-50 text-slate-600"><tr><th class="px-4 py-3 text-left">Produk</th><th class="px-4 py-3 text-right">Qty Terjual</th><th class="px-4 py-3 text-right">Pendapatan</th></tr></thead>
            <tbody>
              <tr v-for="(p, i) in topProducts" :key="p.product_id" class="border-t border-brand-100">
                <td class="px-4 py-3"><span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-brand-100 text-xs font-bold mr-2">{{ i + 1 }}</span>{{ p.product_name }}</td>
                <td class="px-4 py-3 text-right font-semibold">{{ p.total_quantity }}</td>
                <td class="px-4 py-3 text-right">{{ formatCurrency(p.total_revenue) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-else class="bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-brand-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h3 class="font-semibold text-slate-900">Mutasi Stok</h3>
            <p class="text-sm text-slate-500">Ringkasan mutasi pada periode terpilih.</p>
          </div>
          <div class="flex items-center gap-2">
            <label for="stock-product-filter" class="text-sm text-slate-500">Barang</label>
            <select id="stock-product-filter" v-model="filters.product_id" class="rounded-lg border-brand-200 text-sm py-1.5" @change="loadStock">
              <option value="">Semua barang</option>
              <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.name }} ({{ p.sku }})</option>
            </select>
          </div>
        </div>
        <div v-if="!stockMovements.length" class="p-6"><EmptyState title="Belum ada mutasi" description="Tidak ada mutasi stok pada periode ini." /></div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full text-sm">
            <thead class="bg-brand-50 text-slate-600"><tr><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-left">Produk</th><th class="px-4 py-3 text-left">Tipe</th><th class="px-4 py-3 text-right">Perubahan</th><th class="px-4 py-3 text-right">Stok Akhir</th><th class="px-4 py-3 text-left">Ref</th></tr></thead>
            <tbody>
              <tr v-for="m in stockMovements" :key="m.id" class="border-t border-brand-100">
                <td class="px-4 py-3 whitespace-nowrap">{{ formatDate(m.created_at) }}</td>
                <td class="px-4 py-3">{{ m.product?.name || '-' }} <span class="text-xs text-slate-400 font-mono">{{ m.product?.sku }}</span></td>
                <td class="px-4 py-3"><span :class="m.type === 'sale' ? 'bg-brand-100 text-brand-700' : 'bg-violet-100 text-violet-700'" class="px-2 py-1 rounded-full text-xs font-semibold capitalize">{{ m.type }}</span></td>
                <td class="px-4 py-3 text-right font-semibold" :class="m.quantity_change > 0 ? 'text-emerald-600' : 'text-rose-600'">{{ m.quantity_change > 0 ? '+' : '' }}{{ m.quantity_change }}</td>
                <td class="px-4 py-3 text-right">{{ m.stock_after }}</td>
                <td class="px-4 py-3 text-xs text-slate-500">{{ m.sale_invoice_no || m.note || '-' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>
