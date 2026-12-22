<?php

namespace Tests\Feature\Foundation;

use App\Modules\Foundation\Services\DocumentNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class PeriodAndNumberingPagesTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_generate_a_year_and_walk_a_period_through_close_and_lock(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->post(route('foundation.periods.store'), ['year' => 2031])->assertRedirect(route('foundation.periods.index', ['year' => 2031]));
        $this->actingAs($admin)->get(route('foundation.periods.index', ['year' => 2031]))
            ->assertInertia(fn (Assert $p) => $p->component('foundation/Periods')->has('periods', 12)->where('periods.0.status', 'open'));

        $period = $company->periods()->where(['year' => 2031, 'number' => 5])->first();
        $this->actingAs($admin)->put(route('foundation.periods.update', $period), ['status' => 'closed'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('foundation.periods.update', $period), ['status' => 'locked'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('foundation.periods.update', $period), ['status' => 'open'])->assertSessionHasErrors('status');
        $this->assertSame('locked', $period->fresh()->status);
    }

    public function test_periods_of_other_companies_cannot_be_changed(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $foreign = $b->periods()->first();

        $this->actingAs($this->userWithRole($a))->put(route('foundation.periods.update', $foreign), ['status' => 'closed'])->assertNotFound();
    }

    public function test_numbering_page_previews_the_next_number(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $gen = app(DocumentNumberGenerator::class);
        $gen->next($company, 'PO');
        $gen->next($company, 'PO');
        $year = now('Asia/Manila')->year;

        $this->actingAs($admin)->get(route('foundation.numbering.index'))->assertInertia(fn (Assert $p) => $p
            ->has('sequences', 19)
            ->where('sequences', fn ($rows) => collect($rows)->firstWhere('prefix', 'PO')['next'] === sprintf('PO-%d-0003', $year)));
    }
}
