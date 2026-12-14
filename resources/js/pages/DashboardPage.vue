<script setup>
import { computed, onMounted, ref } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import StatCard from '@/components/StatCard.vue';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatCurrency, formatDate } from '@/utils/format';

const auth = useAuthStore();
const toast = useToastStore();
const loading = ref(true);
const products = ref([]);
const sales = ref([]);
const reportSummary = ref(null);

const totalStock = computed(() => products.value.reduce((sum, p) => sum + Number(p.stock || 0), 0));
const lowStock = computed(() => products.value
    .filter((p) => p.is_active && Number(p.stock) <= 5)
    .sort((a, b) => a.stock - b.stock));
const recentSales = computed(() => sales.value.slice(0, 5));
const totalSalesAmount = computed(() => {
    if (reportSummary.value) return reportSummary.value.total_amount;
    return sales.value.reduce((sum, sale) => sum + Number(sale.total_amount || 0), 0).toFixed(2);
});

async function load() {
    loading.value = true;
    try {
        const [productsRes, salesRes, reportRes] = await Promise.allSettled([
            client.get('/products'),
            client.get('/sales'),
            auth.isAdmin ? client.get('/reports/sales') : Promise.resolve(null),
        ]);

        if (productsRes.status === 'fulfilled') {
            products.value = productsRes.value.data.data || [];
        }
        if (salesRes.status === 'fulfilled') {
            sales.value = salesRes.value.data.data || [];
        }
        if (reportRes.status === 'fulfilled' && reportRes.value) {
            reportSummary.value = reportRes.value.data.data?.summary || null;
        }

        const failure = [productsRes, salesRes, reportRes].find((result) => result.status === 'rejected');
        if (failure) {
            toast.error(getErrorMessage(failure.reason, 'Gagal memuat sebagian data dashboard.'));
        }
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="space-y-6">
        <div>
            <h2 class="text-2xl font-bold text-slate-900">Dashboard</h2>
            <p class="text-slate-500">Ringkasan operasional koperasi dari seluruh data yang tersedia.</p>
        </div>

        <LoadingSpinner v-if="loading" />

        <template v-else>
            <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <StatCard label="Total Jenis Barang" :value="products.length" hint="Produk terdaftar di sistem" tone="brand" />
                <StatCard label="Total Stok Barang" :value="totalStock" hint="Akumulasi seluruh stok" tone="emerald" />
                <StatCard label="Jumlah Transaksi" :value="sales.length" hint="Transaksi tercatat" tone="amber" />
                <StatCard label="Total Penjualan" :value="formatCurrency(totalSalesAmount)" hint="Berdasarkan data API" tone="rose" />
            </div>

            <div class="grid xl:grid-cols-3 gap-6">
                <div class="xl:col-span-2 bg-white rounded-2xl border border-brand-100 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-brand-100 flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-slate-900">Transaksi Terbaru</h3>
                            <p class="text-sm text-slate-500">5 transaksi terakhir dari API.</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-brand-50 text-slate-600">
                                <tr>
                                    <th class="text-left px-6 py-3 font-medium">Invoice</th>
                                    <th class="text-left px-6 py-3 font-medium">Kasir</th>
                                    <th class="text-left px-6 py-3 font-medium">Tanggal</th>
                                    <th class="text-right px-6 py-3 font-medium">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="sale in recentSales" :key="sale.id" class="border-t border-brand-100">
                                    <td class="px-6 py-3 font-medium text-slate-800">{{ sale.invoice_no }}</td>
                                    <td class="px-6 py-3 text-slate-600">{{ sale.kasir?.name || '-' }}</td>
                                    <td class="px-6 py-3 text-slate-600">{{ formatDate(sale.sold_at) }}</td>
                                    <td class="px-6 py-3 text-right font-semibold">{{ formatCurrency(sale.total_amount) }}</td>
                                </tr>
                                <tr v-if="!recentSales.length">
                                    <td colspan="4" class="px-6 py-8 text-center text-slate-500">Belum ada transaksi.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-brand-100 shadow-sm">
                    <div class="px-6 py-4 border-b border-brand-100">
                        <h3 class="font-semibold text-slate-900">Stok Menipis</h3>
                        <p class="text-sm text-slate-500">Produk dengan stok ≤ 5.</p>
                    </div>
                    <div class="p-4 space-y-3 max-h-[26rem] overflow-auto">
                        <div v-for="product in lowStock" :key="product.id" class="flex items-center justify-between gap-3 p-3 rounded-xl bg-brand-50">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-800 truncate">{{ product.name }}</p>
                                <p class="text-xs text-slate-500">{{ product.sku }} · Stok {{ product.stock }}</p>
                            </div>
                            <StatusBadge :status="product.stock_status" />
                        </div>
                        <p v-if="!lowStock.length" class="text-sm text-slate-500 text-center py-8">Semua stok aman.</p>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
