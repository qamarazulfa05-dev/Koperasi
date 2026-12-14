<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import client, { getErrorMessage } from '@/api/client';
import { useToastStore } from '@/stores/toast';
import LoadingSpinner from '@/components/LoadingSpinner.vue';
import EmptyState from '@/components/EmptyState.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatCurrency, formatDate, toCents } from '@/utils/format';

const toast = useToastStore();
const loading = ref(true);
const products = ref([]);
const categories = ref([]);
const search = ref('');
const categoryFilter = ref('');
const cart = ref([]);
const paidAmount = ref('');
const submitting = ref(false);
const receipt = ref(null);
const receiptOpen = ref(false);
// Kept for retries of the same checkout attempt. A network timeout must not
// lead to a duplicate sale when the cashier clicks "Simpan" again.
const idempotencyKey = ref(null);

const filteredProducts = computed(() => {
  const q = search.value.toLowerCase().trim();
  return products.value.filter((p) => {
    const matchQ = !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q);
    const matchCat = !categoryFilter.value || String(p.category?.id) === String(categoryFilter.value);
    return matchQ && matchCat;
  });
});

const subtotalCents = computed(() => cart.value.reduce((sum, item) => sum + toCents(item.price) * item.quantity, 0));
const totalCents = computed(() => subtotalCents.value); // preview only; backend remains authoritative
const paidCents = computed(() => toCents(paidAmount.value));
const changeCents = computed(() => paidCents.value - totalCents.value);
const subtotal = computed(() => subtotalCents.value / 100);
const total = computed(() => totalCents.value / 100);
const change = computed(() => changeCents.value / 100);
const canSubmit = computed(() => cart.value.length > 0 && paidAmount.value !== '' && paidCents.value >= totalCents.value && !submitting.value);

async function load() {
  loading.value = true;
  try {
    const [pRes, cRes] = await Promise.all([
      client.get('/products', { params: { is_active: 1 } }),
      client.get('/categories'),
    ]);
    products.value = (pRes.data.data || []).filter((p) => p.is_active);
    categories.value = cRes.data.data || [];
    refreshCartStock();
  } catch (error) {
    toast.error(getErrorMessage(error, 'Gagal memuat data POS.'));
  } finally {
    loading.value = false;
  }
}

/**
 * Refresh the catalogue snapshot used by cart totals and stock hints. The
 * quantity and idempotency key are intentionally preserved: if a checkout
 * committed but its response was lost, the next submit must replay the same
 * logical transaction instead of creating a second sale.
 */
function refreshCartStock() {
  const productsById = new Map(products.value.map((product) => [String(product.id), product]));

  for (const item of cart.value) {
    const product = productsById.get(String(item.product_id));

    if (!product) continue;

    item.name = product.name;
    item.sku = product.sku;
    item.price = Number(product.price);
    item.stock = Number(product.stock);
  }
}

function addToCart(product) {
  if (product.stock <= 0) return toast.error('Stok barang habis.');
  const existing = cart.value.find((i) => i.product_id === product.id);
  if (!existing && cart.value.length >= 20) return toast.error('Keranjang maksimal 20 jenis barang.');
  if (existing) {
    if (existing.quantity + 1 > product.stock) return toast.error(`Stok ${product.name} tidak cukup.`);
    existing.quantity += 1;
  } else {
    cart.value.push({
      product_id: product.id,
      name: product.name,
      sku: product.sku,
      price: Number(product.price),
      stock: product.stock,
      quantity: 1,
    });
  }
  idempotencyKey.value = null;
}

function updateQty(item, qty, input = null) {
  const n = Number(qty);

  if (!Number.isInteger(n)) {
    if (input) input.value = item.quantity;
    return;
  }

  if (n <= 0) return removeItem(item.product_id);

  if (n > item.stock) {
    toast.error(`Stok ${item.name} hanya ${item.stock}.`);
    if (input) input.value = item.quantity;
    return;
  }

  if (item.quantity === n) return;
  item.quantity = n;
  idempotencyKey.value = null;
}

function removeItem(productId) {
  idempotencyKey.value = null;
  cart.value = cart.value.filter((i) => i.product_id !== productId);
}

function clearCart() {
  if (cart.value.length && !confirm('Kosongkan keranjang?')) return;
  idempotencyKey.value = null;
  cart.value = [];
  paidAmount.value = '';
}

function generateIdempotencyKey() {
  if (window.crypto?.randomUUID) return window.crypto.randomUUID();
  return `sale-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

async function submitSale() {
  if (!cart.value.length) return toast.error('Keranjang masih kosong.');
  if (paidCents.value < totalCents.value) return toast.error('Jumlah bayar kurang dari total.');

  submitting.value = true;
  try {
    // Reuse the key for network retries of the same cart; only a successful
    // checkout (or a cart change) starts a new logical transaction.
    idempotencyKey.value = idempotencyKey.value || generateIdempotencyKey();
    const payload = {
      items: cart.value.map((i) => ({ product_id: i.product_id, quantity: i.quantity })),
      paid_amount: Number(paidAmount.value),
      idempotency_key: idempotencyKey.value,
    };
    const { data } = await client.post('/sales', payload, {
      headers: { 'X-Idempotency-Key': payload.idempotency_key },
    });
    receipt.value = data.data;
    receiptOpen.value = true;
    toast.success(data.message || 'Transaksi berhasil disimpan.');
    idempotencyKey.value = null;
    cart.value = [];
    paidAmount.value = '';
    await load(); // refresh stock
  } catch (error) {
    toast.error(getErrorMessage(error, 'Transaksi gagal.'));
    // Refresh products to reflect latest stock after failed/competing transactions
    try { await load(); } catch { /* ignore */ }
  } finally {
    submitting.value = false;
  }
}

// The paid amount is part of the authoritative payload; editing it makes the
// checkout a new logical attempt and must not reuse the previous key.
watch(paidAmount, () => {
  idempotencyKey.value = null;
});

onMounted(load);
</script>

<template>
  <div class="space-y-6">
    <div>
      <h2 class="text-2xl font-bold text-slate-900">Kasir / POS</h2>
      <p class="text-slate-500">Pilih barang, kelola keranjang, dan simpan transaksi. Total final dihitung oleh backend.</p>
    </div>

    <LoadingSpinner v-if="loading" />

    <div v-else class="grid xl:grid-cols-3 gap-6">
      <div class="xl:col-span-2 space-y-4">
        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm p-4 flex flex-col md:flex-row gap-3">
          <input v-model="search" class="w-full md:flex-1 rounded-xl border-brand-200" placeholder="Cari nama atau SKU..." />
          <select v-model="categoryFilter" class="w-full md:w-56 rounded-xl border-brand-200">
            <option value="">Semua kategori</option>
            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
        </div>

        <div class="bg-white rounded-2xl border border-brand-100 shadow-sm p-4">
          <div v-if="!filteredProducts.length">
            <EmptyState title="Produk tidak ditemukan" description="Coba ubah pencarian atau filter kategori." />
          </div>
          <div v-else class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 max-h-[65vh] overflow-auto pr-1">
            <button
              v-for="product in filteredProducts"
              :key="product.id"
              class="text-left p-4 rounded-xl border border-brand-100 hover:border-brand-400 hover:bg-brand-50/30 transition disabled:opacity-50 disabled:cursor-not-allowed"
              :disabled="product.stock <= 0"
              @click="addToCart(product)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="font-semibold text-slate-800 truncate">{{ product.name }}</p>
                  <p class="text-xs text-slate-500 font-mono">{{ product.sku }}</p>
                </div>
                <StatusBadge :status="product.stock_status" />
              </div>
              <p class="mt-3 text-brand-700 font-bold">{{ formatCurrency(product.price) }}</p>
              <p class="text-xs text-slate-500 mt-1">Stok: {{ product.stock }}</p>
            </button>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-2xl border border-brand-100 shadow-sm flex flex-col min-h-[32rem]">
        <div class="px-5 py-4 border-b border-brand-100 flex items-center justify-between">
          <div>
            <h3 class="font-semibold text-slate-900">Keranjang</h3>
            <p class="text-sm text-slate-500">{{ cart.length }} item</p>
          </div>
          <button class="text-sm text-rose-600 hover:underline" @click="clearCart">Kosongkan</button>
        </div>

        <div class="flex-1 overflow-auto p-4 space-y-3">
          <div v-if="!cart.length" class="text-sm text-slate-500 text-center py-10">Keranjang kosong. Pilih produk untuk memulai.</div>
          <div v-for="item in cart" :key="item.product_id" class="p-3 rounded-xl bg-brand-50 border border-brand-100">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="font-medium text-slate-800 truncate">{{ item.name }}</p>
                <p class="text-xs text-slate-500">{{ formatCurrency(item.price) }} / item</p>
              </div>
              <button class="text-slate-400 hover:text-rose-600" @click="removeItem(item.product_id)">✕</button>
            </div>
            <div class="mt-3 flex items-center justify-between gap-3">
              <div class="inline-flex items-center border border-brand-100 rounded-lg bg-white">
                <button class="px-3 py-1.5" @click="updateQty(item, item.quantity - 1)">-</button>
                <input :value="item.quantity" type="number" min="1" :max="item.stock" class="w-16 text-center border-0 p-1.5 focus:ring-0" @change="updateQty(item, $event.target.value, $event.target)" />
                <button class="px-3 py-1.5" @click="updateQty(item, item.quantity + 1)">+</button>
              </div>
              <p class="font-semibold text-slate-800">{{ formatCurrency((toCents(item.price) * item.quantity) / 100) }}</p>
            </div>
          </div>
        </div>

        <div class="p-5 border-t border-brand-100 space-y-3 bg-brand-50/70 rounded-b-2xl">
          <div class="flex justify-between text-sm"><span class="text-slate-500">Subtotal (estimasi)</span><span class="font-medium">{{ formatCurrency(subtotal) }}</span></div>
          <div class="flex justify-between text-base font-bold"><span>Total (estimasi)</span><span class="text-brand-700">{{ formatCurrency(total) }}</span></div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Jumlah Bayar</label>
            <input v-model="paidAmount" type="number" min="0" step="0.01" class="w-full rounded-xl border-brand-200" placeholder="Masukkan nominal bayar" />
          </div>
          <div class="flex justify-between text-sm" :class="paidAmount !== '' && change < 0 ? 'text-rose-600' : 'text-slate-600'">
            <span>Kembalian (estimasi)</span>
            <span class="font-semibold">{{ paidAmount === '' ? '-' : formatCurrency(Math.max(change, 0)) }}</span>
          </div>
          <p v-if="paidAmount !== '' && change < 0" class="text-xs text-rose-600">Jumlah bayar kurang {{ formatCurrency(Math.abs(change)) }}.</p>
          <button :disabled="!canSubmit" class="w-full py-3 rounded-xl bg-brand-600 text-white font-semibold hover:bg-brand-700 disabled:opacity-50" @click="submitSale">
            {{ submitting ? 'Memproses...' : 'Simpan Transaksi' }}
          </button>
          <p class="text-[11px] text-slate-500">Harga & total final divalidasi dan dihitung ulang oleh backend.</p>
        </div>
      </div>
    </div>

    <ModalDialog :show="receiptOpen" title="Struk Transaksi" max-width="max-w-2xl" @close="receiptOpen = false">
      <div v-if="receipt" class="space-y-4 text-sm">
        <div class="grid sm:grid-cols-2 gap-3 bg-brand-50 rounded-xl p-4">
          <div><p class="text-slate-500">Invoice</p><p class="font-semibold font-mono">{{ receipt.invoice_no }}</p></div>
          <div><p class="text-slate-500">Tanggal</p><p class="font-semibold">{{ formatDate(receipt.sold_at) }}</p></div>
          <div><p class="text-slate-500">Kasir</p><p class="font-semibold">{{ receipt.kasir?.name || '-' }}</p></div>
          <div><p class="text-slate-500">Status</p><p class="font-semibold text-emerald-600">Berhasil</p></div>
        </div>
        <div class="overflow-x-auto border border-brand-100 rounded-xl">
          <table class="min-w-full text-sm">
            <thead class="bg-brand-50"><tr><th class="px-4 py-2 text-left">Barang</th><th class="px-4 py-2 text-right">Harga</th><th class="px-4 py-2 text-right">Qty</th><th class="px-4 py-2 text-right">Subtotal</th></tr></thead>
            <tbody>
              <tr v-for="item in receipt.items || []" :key="item.id" class="border-t border-brand-100">
                <td class="px-4 py-2">{{ item.product_name_snapshot }}</td>
                <td class="px-4 py-2 text-right">{{ formatCurrency(item.unit_price_snapshot) }}</td>
                <td class="px-4 py-2 text-right">{{ item.quantity }}</td>
                <td class="px-4 py-2 text-right font-medium">{{ formatCurrency(item.subtotal) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="space-y-2 border-t border-brand-100 pt-4">
          <div class="flex justify-between"><span class="text-slate-500">Total</span><span class="font-bold">{{ formatCurrency(receipt.total_amount) }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500">Bayar</span><span>{{ formatCurrency(receipt.paid_amount) }}</span></div>
          <div class="flex justify-between"><span class="text-slate-500">Kembalian</span><span class="font-semibold text-emerald-600">{{ formatCurrency(receipt.change_amount) }}</span></div>
        </div>
        <div class="flex justify-end pt-2">
          <button class="px-4 py-2 rounded-xl bg-brand-600 text-white" @click="receiptOpen = false">Tutup</button>
        </div>
      </div>
    </ModalDialog>
  </div>
</template>
