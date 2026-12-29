<?php

namespace Tests\Feature\Orders;

use App\Models\User;
use App\Services\Points\DailyCheckIn;
use App\Services\Points\KalaPoints;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyCheckInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-12-29T03:00:00Z'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_viewing_balance_does_not_claim_or_credit_points(): void
    {
        $this->actingAs($this->customer())->getJson('/api/customer/kala-xu')->assertOk()
            ->assertJsonPath('data.balance', 0)->assertJsonPath('data.dailyCheckIn.day', 1)
            ->assertJsonPath('data.dailyCheckIn.claimedToday', false)->assertJsonPath('data.dailyCheckIn.reward', 1)
            ->assertJsonPath('data.dailyCheckIn.rewards', [1, 1, 1, 2, 2, 3, 5])
            ->assertJsonPath('data.dailyCheckIn.timezone', 'Asia/Ho_Chi_Minh');
        $this->assertDatabaseCount('kala_accounts', 0);
        $this->assertDatabaseCount('kala_transactions', 0);
        $this->assertDatabaseCount('kala_daily_check_ins', 0);
    }

    public function test_claim_is_idempotent_and_ignores_client_reward_date_and_user(): void
    {
        $user = $this->customer();
        $other = $this->customer();
        $this->actingAs($user)->postJson('/api/customer/kala-xu/check-in', [
            'points' => 999999, 'reward' => 999999, 'day' => 7, 'date' => '2099-01-01', 'userId' => $other->id,
        ])->assertOk()->assertJsonPath('data.credited', true)->assertJsonPath('data.reward', 1)
            ->assertJsonPath('data.balance', 1)->assertJsonPath('data.dailyCheckIn.claimedToday', true)
            ->assertJsonPath('data.dailyCheckIn.claimedDays', 1)->assertJsonPath('data.dailyCheckIn.date', '2026-12-29');
        $this->postJson('/api/customer/kala-xu/check-in')->assertOk()->assertJsonPath('data.credited', false)
            ->assertJsonPath('data.reward', 0)->assertJsonPath('data.balance', 1);
        $this->assertDatabaseCount('kala_daily_check_ins', 1);
        $this->assertDatabaseCount('kala_transactions', 1);
        $claim = DB::table('kala_daily_check_ins')->first();
        $this->assertDatabaseHas('kala_transactions', ['id' => $claim->transaction_id, 'delta' => 1, 'kind' => 'DAILY_CHECK_IN', 'source' => 'daily-check-in:2026-12-29']);
        $this->actingAs($other)->getJson('/api/customer/kala-xu')->assertOk()->assertJsonPath('data.balance', 0)
            ->assertJsonPath('data.dailyCheckIn.claimedToday', false)->assertJsonCount(0, 'data.transactions.data');
    }

    public function test_seven_consecutive_days_award_fifteen_points_then_start_a_new_cycle(): void
    {
        $user = $this->customer();
        $this->actingAs($user);
        $start = CarbonImmutable::now();
        $balance = 0;
        foreach ([1, 1, 1, 2, 2, 3, 5, 1] as $index => $reward) {
            $this->travelTo($start->addDays($index));
            $day = $index % 7 + 1;
            $this->getJson('/api/customer/kala-xu')->assertOk()->assertJsonPath('data.dailyCheckIn.day', $day)
                ->assertJsonPath('data.dailyCheckIn.reward', $reward)->assertJsonPath('data.dailyCheckIn.claimedToday', false);
            $balance += $reward;
            $this->postJson('/api/customer/kala-xu/check-in')->assertOk()->assertJsonPath('data.reward', $reward)
                ->assertJsonPath('data.balance', $balance)->assertJsonPath('data.dailyCheckIn.claimedDays', $day);
            if ($index === 6) {
                $this->assertSame(15, $balance);
            }
        }
        $this->assertDatabaseCount('kala_daily_check_ins', 8);
        $this->assertDatabaseCount('kala_transactions', 8);
        $this->assertSame(16, app(KalaPoints::class)->balance($user->id));
    }

    public function test_missing_a_calendar_day_resets_the_cycle_without_removing_earned_points(): void
    {
        $user = $this->customer();
        $start = CarbonImmutable::now();
        $this->actingAs($user);
        foreach ([0, 1, 2] as $day) {
            $this->travelTo($start->addDays($day));
            $this->postJson('/api/customer/kala-xu/check-in')->assertOk();
        }
        $this->travelTo($start->addDays(4));
        $this->getJson('/api/customer/kala-xu')->assertOk()->assertJsonPath('data.dailyCheckIn.day', 1)
            ->assertJsonPath('data.dailyCheckIn.claimedDays', 0)->assertJsonPath('data.dailyCheckIn.reward', 1);
        $this->postJson('/api/customer/kala-xu/check-in')->assertOk()->assertJsonPath('data.balance', 4);
    }

    public function test_day_changes_at_vietnam_midnight_instead_of_utc_midnight(): void
    {
        $this->actingAs($this->customer());
        $this->travelTo(CarbonImmutable::parse('2026-12-29T16:59:59Z'));
        $this->postJson('/api/customer/kala-xu/check-in')->assertOk()->assertJsonPath('data.dailyCheckIn.date', '2026-12-29')
            ->assertJsonPath('data.dailyCheckIn.nextClaimAt', '2026-12-29T17:00:00.000000Z');
        $this->travelTo(CarbonImmutable::parse('2026-12-29T17:00:00Z'));
        $this->getJson('/api/customer/kala-xu')->assertOk()->assertJsonPath('data.dailyCheckIn.claimedToday', false)->assertJsonPath('data.dailyCheckIn.day', 2);
        $this->postJson('/api/customer/kala-xu/check-in')->assertOk()->assertJsonPath('data.balance', 2)
            ->assertJsonPath('data.dailyCheckIn.date', '2026-12-30')->assertJsonPath('data.dailyCheckIn.day', 2);
        $this->assertDatabaseCount('kala_daily_check_ins', 2);
    }

    public function test_failed_check_in_rolls_back_the_ledger_and_retry_credits_only_once(): void
    {
        $user = $this->customer();
        $fail = true;
        DB::listen(function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert into "kala_daily_check_ins"')) {
                $fail = false;
                throw new \RuntimeException('Simulated check-in failure');
            }
        });
        try {
            app(DailyCheckIn::class)->claim($user);
            $this->fail('The simulated failure must abort the claim.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated check-in failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('kala_daily_check_ins', 0);
        $this->assertDatabaseCount('kala_transactions', 0);
        $this->assertSame(0, app(KalaPoints::class)->balance($user->id));
        $this->assertTrue(app(DailyCheckIn::class)->claim($user)['credited']);
        $this->assertFalse(app(DailyCheckIn::class)->claim($user)['credited']);
        $this->assertDatabaseCount('kala_transactions', 1);
    }

    public function test_claim_requires_an_active_verified_customer_and_has_no_caller_selected_account(): void
    {
        $this->postJson('/api/customer/kala-xu/check-in')->assertUnauthorized();
        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('CUSTOMER');
        $this->actingAs($unverified)->postJson('/api/customer/kala-xu/check-in')->assertForbidden();
        $inactive = $this->customer();
        $inactive->forceFill(['status' => 'SUSPENDED'])->save();
        $this->actingAs($inactive)->postJson('/api/customer/kala-xu/check-in')->assertForbidden();
        $owner = User::factory()->create();
        $owner->assignRole('SHOP_OWNER');
        $this->actingAs($owner)->postJson('/api/customer/kala-xu/check-in')->assertForbidden();
        $this->assertDatabaseCount('kala_transactions', 0);
    }

    private function customer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('CUSTOMER');

        return $user;
    }
}
