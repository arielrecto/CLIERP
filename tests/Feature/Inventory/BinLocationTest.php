<?php

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Models\BinLocation;
use App\Modules\Inventory\Models\BinStock;
use App\Modules\Inventory\Services\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\Concerns\MakesStock;
use Tests\TestCase;

class BinLocationTest extends TestCase
{
    use InteractsWithFoundation, MakesStock, RefreshDatabase;

    private function setup100(): array
    {
        $company = $this->makeCompany();
        $this->enableModules($company, 'products', 'inventory');
        $admin = $this->userWithRole($company);
        $product = $this->makeProduct($company);
        $main = $this->mainWarehouse($company);
        app(StockLedger::class)->opening($company, $product, $main, '100', '10', CarbonImmutable::parse('2026-03-01'));

        return [$company, $admin, $product, $main];
    }

    private function bins($admin, $main): void
    {
        $this->actingAs($admin)->post("/inventory/warehouses/{$main->id}/bins", ['aisles' => 'A', 'sections' => 2, 'levels' => 2, 'bins' => 1])->assertSessionHasNoErrors();
    }

    public function test_bins_are_laid_out_with_aisle_section_level_bin_codes_and_are_not_duplicated(): void
    {
        [, $admin, , $main] = $this->setup100();
        $this->bins($admin, $main);
        $this->bins($admin, $main);

        $this->assertSame(['A-01-01-01', 'A-01-02-01', 'A-02-01-01', 'A-02-02-01'], BinLocation::orderBy('code')->pluck('code')->all());
        $this->actingAs($admin)->get('/inventory/locations')->assertInertia(fn (Assert $p) => $p->component('inventory/Locations')
            ->has('bins', 4)->where('awaiting.0.quantity', '100.0000'));
    }

    public function test_put_away_is_limited_to_stock_not_yet_in_a_bin_and_can_be_moved(): void
    {
        [, $admin, $product, $main] = $this->setup100();
        $this->bins($admin, $main);
        [$a, $b] = BinLocation::orderBy('code')->take(2)->get()->all();

        $this->actingAs($admin)->post('/inventory/locations/put-away', ['bin_id' => $a->id, 'product_id' => $product->id, 'quantity' => 60])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/inventory/locations/put-away', ['bin_id' => $b->id, 'product_id' => $product->id, 'quantity' => 50])->assertSessionHasErrors('quantity');
        $this->actingAs($admin)->post('/inventory/locations/move', ['from_id' => $a->id, 'to_id' => $b->id, 'product_id' => $product->id, 'quantity' => 25])->assertSessionHasNoErrors();

        $this->assertSame('35.0000', (string) BinStock::where('bin_location_id', $a->id)->value('quantity'));
        $this->assertSame('25.0000', (string) BinStock::where('bin_location_id', $b->id)->value('quantity'));
        $this->actingAs($admin)->post('/inventory/locations/move', ['from_id' => $a->id, 'to_id' => $b->id, 'product_id' => $product->id, 'quantity' => 99])->assertSessionHasErrors('quantity');
    }

    public function test_a_bin_holding_stock_cannot_be_retired_and_issues_trim_bin_quantities(): void
    {
        [$company, $admin, $product, $main] = $this->setup100();
        $this->bins($admin, $main);
        $bin = BinLocation::orderBy('code')->firstOrFail();
        $this->actingAs($admin)->post('/inventory/locations/put-away', ['bin_id' => $bin->id, 'product_id' => $product->id, 'quantity' => 100]);

        $this->actingAs($admin)->post("/inventory/bins/{$bin->id}/retire")->assertSessionHasErrors('bin');
        $this->assertTrue($bin->fresh()->is_active);

        app(StockLedger::class)->issue($company, $product, $main, '30', CarbonImmutable::now(), 'SALE-1');
        $this->assertSame('70.0000', (string) BinStock::where('bin_location_id', $bin->id)->value('quantity'));
    }

    public function test_locations_need_permission_and_the_module(): void
    {
        [$company, , , $main] = $this->setup100();
        $viewer = $this->userWithRole($company, 'Sales');
        $this->actingAs($viewer)->post("/inventory/warehouses/{$main->id}/bins", ['aisles' => 'A', 'sections' => 1, 'levels' => 1, 'bins' => 1])->assertForbidden();
        $this->assertSame(0, BinLocation::count());
    }
}
