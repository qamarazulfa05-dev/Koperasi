<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SaleEndpointAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_validation_rejects_missing_or_invalid_payload_fields(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', ['paid_amount' => 1000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items')
            ->assertJsonPath('errors.items.0', 'Keranjang wajib berisi minimal satu barang.');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_amount')
            ->assertJsonPath('errors.paid_amount.0', 'Jumlah pembayaran wajib diisi.');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 0]],
                'paid_amount' => 1000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => 999999, 'quantity' => 1]],
                'paid_amount' => 1000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.product_id');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1000001]],
                'paid_amount' => 1000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'paid_amount' => 'bukan-angka',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_amount');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'paid_amount' => 1000,
                'idempotency_key' => str_repeat('k', 101),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_more_than_twenty_items_is_rejected_without_any_write(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 100]);
        $items = array_fill(0, 21, ['product_id' => $product->id, 'quantity' => 1]);

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/sales', ['items' => $items, 'paid_amount' => 21000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items')
            ->assertJsonPath('errors.items.0', 'Keranjang maksimal berisi 20 jenis barang.');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(100, $product->fresh()->stock);
    }

    public function test_decimal_prices_are_totaled_in_cents_without_float_drift(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 19.99, 'stock' => 10]);

        $response = $this->actingAs($kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'paid_amount' => 60,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total_amount', '59.97')
            ->assertJsonPath('data.paid_amount', '60.00')
            ->assertJsonPath('data.change_amount', '0.03')
            ->assertJsonPath('data.items.0.subtotal', '59.97');

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseHas('sales', [
            'id' => $response->json('data.id'),
            'total_amount' => 59.97,
            'change_amount' => 0.03,
        ]);
    }

    public function test_exact_payment_is_accepted_with_zero_change(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 5]);

        $this->actingAs($kasir, 'sanctum')->postJson('/api/sales', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'paid_amount' => 2000,
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', '2000.00')
            ->assertJsonPath('data.change_amount', '0.00');

        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_reusing_an_idempotency_key_with_different_items_returns_409_and_does_not_deduct_twice(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        $first = $this->actingAs($kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'cart-key-1')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'paid_amount' => 1000,
            ])
            ->assertCreated();

        $this->actingAs($kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'cart-key-1')
            ->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 2]],
                'paid_amount' => 2000,
            ])
            ->assertConflict()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Kunci idempotency sudah digunakan untuk transaksi dengan data berbeda.');

        $this->assertSame($first->json('data.id'), Sale::query()->sole()->id);
        $this->assertSame(9, $product->fresh()->stock);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_idempotency_key_is_scoped_per_kasir(): void
    {
        $kasirA = User::factory()->kasir()->create();
        $kasirB = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'paid_amount' => 1000,
        ];

        $this->actingAs($kasirA, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'shared-key')
            ->postJson('/api/sales', $payload)
            ->assertCreated();

        $this->actingAs($kasirB, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'shared-key')
            ->postJson('/api/sales', $payload)
            ->assertCreated();

        $this->assertDatabaseCount('sales', 2);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_header_idempotency_key_takes_precedence_over_body_key(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'paid_amount' => 1000,
            'idempotency_key' => 'body-key',
        ];

        $first = $this->actingAs($kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'header-key')
            ->postJson('/api/sales', $payload)
            ->assertCreated();

        $this->assertDatabaseHas('sales', ['id' => $first->json('data.id'), 'idempotency_key' => 'header-key']);
        $this->assertDatabaseMissing('sales', ['idempotency_key' => 'body-key']);

        $second = $this->actingAs($kasir, 'sanctum')
            ->withHeader('X-Idempotency-Key', 'header-key')
            ->postJson('/api/sales', $payload)
            ->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(9, $product->fresh()->stock);
    }

    public function test_invoice_collision_is_retried_without_duplicating_the_sale(): void
    {
        $kasir = User::factory()->kasir()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 5]);
        $invoice = 'INV-'.now()->format('Ymd').'-AAAAAA';

        Sale::factory()->create([
            'invoice_no' => $invoice,
            'kasir_id' => $kasir->id,
            'total_amount' => 0,
            'paid_amount' => 0,
            'change_amount' => 0,
            'sold_at' => now(),
        ]);

        Str::createRandomStringsUsingSequence(['AAAAAA', 'BBBBBB']);

        try {
            $response = $this->actingAs($kasir, 'sanctum')->postJson('/api/sales', [
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'paid_amount' => 1000,
            ])->assertCreated();
        } finally {
            Str::createRandomStringsNormally();
        }

        $this->assertNotSame($invoice, $response->json('data.invoice_no'));
        $this->assertDatabaseCount('sales', 2);
        $this->assertSame(4, $product->fresh()->stock);
    }

    public function test_sale_history_filters_by_date_and_show_missing_sale_returns_404(): void
    {
        $kasir = User::factory()->kasir()->create();
        $this->travelTo('2026-12-01 12:00:00');

        try {
            $todaySale = Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 1000,
                'paid_amount' => 1000,
                'change_amount' => 0,
                'sold_at' => now(),
            ]);
            Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 2000,
                'paid_amount' => 2000,
                'change_amount' => 0,
                'sold_at' => now()->subDays(2),
            ]);

            $this->actingAs($kasir, 'sanctum')
                ->getJson('/api/sales?from=2026-12-01&to=2026-12-01')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $todaySale->id);

            $this->actingAs($kasir, 'sanctum')
                ->getJson('/api/sales?from=&to=')
                ->assertOk()
                ->assertJsonCount(2, 'data');

            $this->actingAs($kasir, 'sanctum')
                ->getJson('/api/sales?from=2026-12-02&to=2026-12-01')
                ->assertUnprocessable()
                ->assertJsonValidationErrors('to');

            $this->actingAs($kasir, 'sanctum')
                ->getJson('/api/sales/999999')
                ->assertNotFound()
                ->assertJsonPath('success', false);
        } finally {
            $this->travelBack();
        }
    }
}
