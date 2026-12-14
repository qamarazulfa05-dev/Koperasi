<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReportEndpointAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_and_reports_use_the_indonesian_timezone(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales/daily')
            ->assertOk()
            ->assertJsonPath('data.date', now()->toDateString());
    }

    public function test_sales_report_rejects_invalid_dates_and_reversed_ranges(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales?from=2026-13-01&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('from');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales?from=2026-12-02&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales/daily?date=not-a-date')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_cleared_date_inputs_are_treated_as_absent(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales?from=&to=')
            ->assertOk()
            ->assertJsonPath('data.summary.transaction_count', 0);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/sales/daily?date=')
            ->assertOk()
            ->assertJsonPath('data.date', now()->toDateString());

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/top-products?from=&to=&limit=5')
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/stock-movements?from=&to=')
            ->assertOk();
    }

    public function test_top_products_limit_must_be_between_one_and_fifty(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([0, 51, 'sepuluh'] as $limit) {
            $this->actingAs($admin, 'sanctum')
                ->getJson('/api/reports/top-products?limit='.$limit)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('limit');
        }
    }

    public function test_stock_movement_report_rejects_unknown_product(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/stock-movements?product_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');
    }

    public function test_daily_report_defaults_to_today_and_includes_only_that_day(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->kasir()->create();
        $this->travelTo('2026-12-01 12:00:00');

        try {
            Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 1000,
                'paid_amount' => 1000,
                'change_amount' => 0,
                'sold_at' => now(),
            ]);
            Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 9999,
                'paid_amount' => 9999,
                'change_amount' => 0,
                'sold_at' => now()->subDay(),
            ]);

            $this->actingAs($admin, 'sanctum')
                ->getJson('/api/reports/sales/daily')
                ->assertOk()
                ->assertJsonPath('data.date', '2026-12-01')
                ->assertJsonPath('data.summary.transaction_count', 1)
                ->assertJsonPath('data.summary.total_amount', '1000.00')
                ->assertJsonCount(1, 'data.sales');
        } finally {
            $this->travelBack();
        }
    }

    public function test_period_report_calculates_summary_from_the_requested_range(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->kasir()->create();
        $this->travelTo('2026-12-01 12:00:00');

        try {
            Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 1500,
                'paid_amount' => 2000,
                'change_amount' => 500,
                'sold_at' => now(),
            ]);
            Sale::factory()->create([
                'kasir_id' => $kasir->id,
                'total_amount' => 2500,
                'paid_amount' => 2500,
                'change_amount' => 0,
                'sold_at' => now()->subDays(3),
            ]);

            $this->actingAs($admin, 'sanctum')
                ->getJson('/api/reports/sales?from=2026-12-01&to=2026-12-01')
                ->assertOk()
                ->assertJsonPath('data.summary.transaction_count', 1)
                ->assertJsonPath('data.summary.total_amount', '1500.00')
                ->assertJsonCount(1, 'data.sales');
        } finally {
            $this->travelBack();
        }
    }

    public function test_stock_movement_report_without_product_filter_returns_all_movements(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Product::factory()->create();
        $second = Product::factory()->create();

        StockMovement::factory()->create(['product_id' => $first->id]);
        StockMovement::factory()->create(['product_id' => $second->id]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/reports/stock-movements')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
