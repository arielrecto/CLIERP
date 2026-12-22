<?php

namespace Tests\Feature\Foundation;

use App\Modules\Foundation\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_entries_cannot_be_edited_or_deleted(): void
    {
        $log = ActivityLog::create(['event' => 'x', 'description' => 'y']);

        try {
            $log->update(['description' => 'changed']);
            $this->fail('edit must be refused');
        } catch (LogicException) {
        }
        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_sign_in_failed_sign_in_and_period_changes_are_recorded(): void
    {
        $company = $this->makeCompany();
        $user = $this->userWithRole($company, 'Admin', ['email' => 'boss@example.com']);

        $this->post('/login', ['email' => 'boss@example.com', 'password' => 'wrong']);
        $this->post('/login', ['email' => 'boss@example.com', 'password' => 'password']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.failed']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.login', 'user_id' => $user->id]);

        $period = $company->periods()->where('number', 1)->first();
        $this->actingAs($user)->put(route('foundation.periods.update', $period), ['status' => 'closed']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'period.closed', 'user_id' => $user->id, 'company_id' => $company->id]);
    }

    public function test_page_lists_and_searches_entries(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        ActivityLog::create(['company_id' => $company->id, 'event' => 'custom.needle', 'description' => 'Find the needle']);

        $this->actingAs($admin)->get(route('foundation.activity.index', ['q' => 'needle']))
            ->assertInertia(fn (Assert $p) => $p->component('foundation/Activity')->has('logs.data', 1)->where('logs.data.0.event', 'custom.needle'));
    }

    public function test_company_entries_are_not_shown_to_other_companies(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        ActivityLog::create(['company_id' => $b->id, 'event' => 'secret.b', 'description' => 'B only']);

        $this->actingAs($this->userWithRole($a))->get(route('foundation.activity.index', ['q' => 'secret']))
            ->assertInertia(fn (Assert $p) => $p->has('logs.data', 0));
    }
}
