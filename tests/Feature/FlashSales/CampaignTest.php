<?php

namespace Tests\Feature\FlashSales;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Cart\Concerns\BuildsCart;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use BuildsCart, RefreshDatabase;

    public function test_shop_campaign_needs_approval_and_state_uses_server_time(): void
    {
        [$owner, $admin, $input] = $this->campaignFixture();
        $id = $this->actingAs($owner)->postJson('/api/manage/flash-sales', $input)->assertCreated()->json('data.id');
        $this->postJson('/api/manage/flash-sales/'.$id.'/actions', ['action' => 'submit', 'revision' => 1])->assertOk();
        $this->assertDatabaseHas('flash_campaigns', ['id' => $id, 'approval_status' => 'PENDING']);
        $this->actingAs($admin)->postJson('/api/manage/flash-sales/'.$id.'/actions', ['action' => 'approve', 'revision' => 2])->assertOk();
        $this->getJson('/api/manage/flash-sales')->assertJsonPath('data.data.0.state', 'SCHEDULED');
        $this->travelTo(CarbonImmutable::parse($input['startAt']));
        $this->getJson('/api/manage/flash-sales')->assertJsonPath('data.data.0.state', 'LIVE');
        $this->artisan('flash-sales:sync')->assertSuccessful();
        $this->assertDatabaseHas('flash_campaigns', ['id' => $id, 'state' => 'LIVE']);
        $this->travelTo(CarbonImmutable::parse($input['endAt']));
        $this->getJson('/api/manage/flash-sales')->assertJsonPath('data.data.0.state', 'ENDED');
    }

    public function test_invalid_price_quota_limit_time_and_duplicate_variants_are_rejected(): void
    {
        [$owner, , $input] = $this->campaignFixture();
        $this->actingAs($owner);
        foreach ([['salePrice' => '100000.00'], ['salePrice' => '0'], ['quota' => 0], ['perCustomerLimit' => 0], ['perCustomerLimit' => 11]] as $change) {
            $bad = $input;
            $bad['items'][0] = array_replace($bad['items'][0], $change);
            $this->postJson('/api/manage/flash-sales', $bad)->assertUnprocessable();
        }
        $this->postJson('/api/manage/flash-sales', array_replace($input, ['endAt' => $input['startAt']]))->assertUnprocessable();
        $this->postJson('/api/manage/flash-sales', array_replace($input, ['items' => [$input['items'][0], $input['items'][0]]]))->assertUnprocessable();
        $this->actingAs($this->customer())->postJson('/api/manage/flash-sales', $input)->assertForbidden();
    }

    public function test_ownership_revision_and_approved_campaign_editing_are_enforced(): void
    {
        [$owner, $admin, $input] = $this->campaignFixture();
        $id = $this->actingAs($owner)->postJson('/api/manage/flash-sales', $input)->json('data.id');
        $other = User::factory()->create();
        $other->assignRole('SHOP_OWNER');
        $this->actingAs($other)->putJson('/api/manage/flash-sales/'.$id, $input + ['revision' => 1])->assertForbidden();
        $this->actingAs($owner)->putJson('/api/manage/flash-sales/'.$id, $input + ['revision' => 99])->assertConflict();
        $this->actingAs($admin)->postJson('/api/manage/flash-sales/'.$id.'/actions', ['action' => 'submit', 'revision' => 1])->assertOk();
        $this->putJson('/api/manage/flash-sales/'.$id, $input + ['revision' => 2])->assertConflict();
        $this->postJson('/api/manage/flash-sales/'.$id.'/actions', ['action' => 'withdraw', 'revision' => 2])->assertOk();
        $this->putJson('/api/manage/flash-sales/'.$id, $input + ['revision' => 3])->assertOk();
        $this->assertDatabaseHas('flash_campaigns', ['id' => $id, 'approval_status' => 'DRAFT', 'revision' => 4]);
    }

    public function test_overlaps_are_blocked_and_prices_checked_again_at_approval(): void
    {
        [$owner, $admin, $input] = $this->campaignFixture();
        $first = $this->actingAs($admin)->postJson('/api/manage/flash-sales', $input)->json('data.id');
        $this->postJson('/api/manage/flash-sales/'.$first.'/actions', ['action' => 'submit', 'revision' => 1])->assertOk();
        $second = $this->postJson('/api/manage/flash-sales', $input)->json('data.id');
        $this->postJson('/api/manage/flash-sales/'.$second.'/actions', ['action' => 'submit', 'revision' => 1])->assertUnprocessable();
        $this->postJson('/api/manage/flash-sales/'.$first.'/actions', ['action' => 'withdraw', 'revision' => 2])->assertOk();
        $this->actingAs($owner)->postJson('/api/manage/flash-sales/'.$second.'/actions', ['action' => 'submit', 'revision' => 1])->assertOk();
        DB::table('product_variants')->where('id', $input['items'][0]['variantId'])->update(['price' => '50000.00']);
        $this->actingAs($admin)->postJson('/api/manage/flash-sales/'.$second.'/actions', ['action' => 'approve', 'revision' => 2])->assertUnprocessable();
    }

    /** @return array{User, User, array<string, mixed>} */
    protected function campaignFixture(): array
    {
        $shop = $this->openShop();
        $owner = $shop->owner;
        $owner->assignRole('SHOP_OWNER');
        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $variant = $this->sellable($shop, 'flash-campaign');

        return [$owner, $admin, ['shopId' => $shop->id, 'name' => 'Flash Sale', 'startAt' => now()->addHour()->toISOString(), 'endAt' => now()->addHours(2)->toISOString(),
            'items' => [['variantId' => $variant, 'salePrice' => '80000.00', 'quota' => 10, 'perCustomerLimit' => 2]]]];
    }
}
