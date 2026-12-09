<?php

namespace Tests\Feature\Addresses;

use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class CustomerAddressApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/customer/addresses';

    private bool $catalogAvailable = true;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (! $this->catalogAvailable) {
                return Http::response([], 503);
            }

            if (str_contains($request->url(), '/new-provinces/01/wards?')) {
                return Http::response(['success' => true, 'data' => [
                    ['code' => '00004', 'name' => 'Ba Đình', 'type' => 'Phường', 'province_code' => '01'],
                    ['code' => '00008', 'name' => 'Ngọc Hà', 'type' => 'Phường', 'province_code' => '01'],
                ]]);
            }

            if (str_contains($request->url(), '/new-provinces/79/wards?')) {
                return Http::response(['success' => true, 'data' => [
                    ['code' => '26734', 'name' => 'Sài Gòn', 'type' => 'Phường', 'province_code' => '79'],
                ]]);
            }

            if (str_contains($request->url(), '/new-provinces?')) {
                return Http::response(['success' => true, 'data' => [
                    ['code' => '01', 'name' => 'Hà Nội'],
                    ['code' => '79', 'name' => 'Hồ Chí Minh'],
                ]]);
            }

            return Http::response([], 404);
        });
    }

    public function test_the_first_address_is_default_and_uses_the_existing_json_contract(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $submittedId = (string) Str::uuid();

        $response = $this->actingAs($owner)->postJson(self::URL, [
            ...$this->input(),
            'recipientName' => '  Huy Phạm  ',
            'provinceCity' => 'Tên tỉnh do client sửa',
            'ward' => 'Tên phường do client sửa',
            'isDefault' => false,
            'id' => $submittedId,
            'userId' => $other->id,
            'user_id' => $other->id,
        ])->assertCreated()->assertJsonPath('success', true)
            ->assertJsonPath('data.recipientName', 'Huy Phạm')
            ->assertJsonPath('data.provinceCity', 'Hà Nội')
            ->assertJsonPath('data.provinceCode', '01')
            ->assertJsonPath('data.ward', 'Phường Ba Đình')
            ->assertJsonPath('data.wardCode', '00004')
            ->assertJsonPath('data.isDefault', true)
            ->assertJsonStructure(['message', 'data' => ['id', 'createdAt', 'updatedAt']])
            ->assertJsonMissingPath('data.user_id')->assertJsonMissingPath('data.userId');

        $address = $owner->addresses()->sole();
        $this->assertTrue(Str::isUuid($address->id));
        $this->assertNotSame($submittedId, $address->id);
        $this->assertSame($address->id, $response->json('data.id'));
        $this->assertSame(0, $other->addresses()->count());
    }

    public function test_the_real_routes_list_only_owned_addresses_with_default_first_then_newest(): void
    {
        $owner = $this->customer();
        $this->actingAs($owner)->getJson(self::URL)->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Lấy danh sách địa chỉ thành công.', 'data' => [],
        ]);

        $default = $this->address($owner, true, ['created_at' => now()->subDays(3)]);
        $older = $this->address($owner, false, ['created_at' => now()->subDays(2)]);
        $newer = $this->address($owner, false, ['created_at' => now()->subDay()]);
        $this->address($this->customer(), true);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $default->id)
            ->assertJsonPath('data.1.id', $newer->id)
            ->assertJsonPath('data.2.id', $older->id);
        $this->getJson(self::URL.'/'.$newer->id)->assertOk()->assertJsonPath('data.id', $newer->id);
        Http::assertNothingSent();
    }

    public function test_additional_addresses_preserve_the_default_unless_explicitly_selected(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        $other = $this->address($this->customer(), true);

        $this->actingAs($owner)->postJson(self::URL, $this->input())->assertCreated()->assertJsonPath('data.isDefault', false);
        $response = $this->postJson(self::URL, [...$this->input(), 'isDefault' => true])
            ->assertCreated()->assertJsonPath('data.isDefault', true);

        $this->assertFalse($original->refresh()->is_default);
        $this->assertTrue($other->refresh()->is_default);
        $this->assertSame($response->json('data.id'), $owner->addresses()->where('is_default', true)->sole()->id);
        $this->assertSame(3, $owner->addresses()->count());
    }

    public function test_updates_change_only_allowed_fields_and_cannot_unset_the_only_default(): void
    {
        $owner = $this->customer();
        $address = $this->address($owner, true);
        $other = $this->customer();

        $this->actingAs($owner)->putJson(self::URL.'/'.$address->id, [
            ...$this->input(),
            'recipientName' => 'Người nhận mới',
            'provinceCity' => 'Tên giả', 'provinceCode' => '79',
            'ward' => 'Tên giả', 'wardCode' => '26734',
            'isDefault' => false, 'is_default' => false,
            'userId' => $other->id, 'user_id' => $other->id, 'id' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.id', $address->id)
            ->assertJsonPath('data.recipientName', 'Người nhận mới')
            ->assertJsonPath('data.provinceCity', 'Hồ Chí Minh')
            ->assertJsonPath('data.ward', 'Phường Sài Gòn')
            ->assertJsonPath('data.isDefault', true);

        $this->assertSame($owner->id, $address->refresh()->user_id);
        $this->assertSame(0, $other->addresses()->count());
    }

    public function test_updating_a_non_default_address_can_select_it_as_the_new_default(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        $selected = $this->address($owner);

        $this->actingAs($owner)->putJson(self::URL.'/'.$selected->id, [...$this->input(), 'isDefault' => true])
            ->assertOk()->assertJsonPath('data.isDefault', true);

        $this->assertFalse($original->refresh()->is_default);
        $this->assertSame(1, $owner->addresses()->where('is_default', true)->count());
    }

    public function test_repeated_default_requests_are_idempotent_and_do_not_need_the_catalog(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        $selected = $this->address($owner);
        $other = $this->address($this->customer(), true);
        $this->catalogAvailable = false;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->actingAs($owner)->putJson(self::URL.'/'.$selected->id.'/default')
                ->assertOk()->assertJsonPath('data.isDefault', true);
        }

        $this->assertFalse($original->refresh()->is_default);
        $this->assertTrue($other->refresh()->is_default);
        $this->assertSame(1, $owner->addresses()->where('is_default', true)->count());
        Http::assertNothingSent();
    }

    public function test_deleting_the_default_promotes_the_newest_remaining_owned_address(): void
    {
        $owner = $this->customer();
        $default = $this->address($owner, true);
        $older = $this->address($owner, false, ['created_at' => now()->subDays(2)]);
        $newer = $this->address($owner, false, ['created_at' => now()->subDay()]);
        $other = $this->address($this->customer(), true);

        $this->actingAs($owner)->deleteJson(self::URL.'/'.$default->id)
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null);
        $this->deleteJson(self::URL.'/'.$default->id)->assertNotFound();

        $this->assertModelMissing($default);
        $this->assertFalse($older->refresh()->is_default);
        $this->assertTrue($newer->refresh()->is_default);
        $this->assertTrue($other->refresh()->is_default);
        $this->assertSame(1, $owner->addresses()->where('is_default', true)->count());
        Http::assertNothingSent();
    }

    public function test_deleting_a_non_default_or_last_address_leaves_a_consistent_book(): void
    {
        $owner = $this->customer();
        $default = $this->address($owner, true);
        $other = $this->address($owner);

        $this->actingAs($owner)->deleteJson(self::URL.'/'.$other->id)->assertOk();
        $this->assertTrue($default->refresh()->is_default);
        $this->deleteJson(self::URL.'/'.$default->id)->assertOk();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', []);
    }

    #[DataProvider('restrictedUsers')]
    public function test_all_endpoints_enforce_login_active_status_verification_and_role(?string $role, ?string $status, bool $verified, int $expected): void
    {
        $owner = $role === null ? null : $this->customer($role);

        if ($owner !== null) {
            $owner->forceFill(['status' => $status, 'email_verified_at' => $verified ? now() : null])->save();
        }

        $id = (string) Str::uuid();

        foreach ($this->operations($id) as [$method, $url]) {
            if ($owner !== null) {
                $this->actingAs($owner);
            }

            $this->json($method, $url, $this->input())->assertStatus($expected);
        }

        $this->assertDatabaseCount('useraddresses', 0);
        Http::assertNothingSent();
    }

    public static function restrictedUsers(): array
    {
        return [
            'guest' => [null, null, false, 401],
            'inactive' => ['CUSTOMER', 'INACTIVE', true, 403],
            'suspended' => ['CUSTOMER', 'SUSPENDED', true, 403],
            'banned' => ['CUSTOMER', 'BANNED', true, 403],
            'unverified' => ['CUSTOMER', 'ACTIVE', false, 403],
            'shop owner without customer role' => ['SHOP_OWNER', 'ACTIVE', true, 403],
        ];
    }

    #[DataProvider('ownerRoles')]
    public function test_even_admins_cannot_read_or_mutate_another_users_address(string $role): void
    {
        $owner = $this->customer($role);
        $owned = $this->address($owner, true);
        $foreign = $this->address($this->customer(), true);
        $before = $foreign->getAttributes();

        $this->actingAs($owner)->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $owned->id);

        foreach (array_slice($this->operations($foreign->id), 2) as [$method, $url]) {
            $this->json($method, $url, $this->input())->assertNotFound();
        }

        $this->assertSame($before, $foreign->refresh()->getAttributes());
        $this->assertTrue($owned->refresh()->is_default);
        Http::assertNothingSent();
    }

    public static function ownerRoles(): array
    {
        return [['CUSTOMER'], ['ADMIN']];
    }

    #[DataProvider('ownerRoles')]
    public function test_customers_and_admins_can_open_the_address_book_page(string $role): void
    {
        config(['inertia.ssr.enabled' => false]);

        $this->withoutVite()->actingAs($this->customer($role))->get('/account/addresses')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('settings/addresses'));

        Http::assertNothingSent();
    }

    public function test_the_address_book_page_requires_login_verification_active_status_and_role(): void
    {
        $this->get('/account/addresses')->assertRedirect(route('login'));
        $unverified = $this->customer();
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($unverified)->get('/account/addresses')->assertRedirect(route('verification.notice'));
        $this->actingAs($this->customer('SHOP_OWNER'))->get('/account/addresses')->assertForbidden();

        foreach (User::LOCKED_STATUSES as $status) {
            $owner = $this->customer();
            $owner->forceFill(['status' => $status])->save();
            $this->actingAs($owner)->get('/account/addresses')->assertForbidden();
        }
    }

    public function test_missing_and_malformed_ids_return_not_found_without_mutations(): void
    {
        $this->actingAs($this->customer());

        foreach ([(string) Str::uuid(), 'not-a-uuid'] as $id) {
            foreach (array_slice($this->operations($id), 2) as [$method, $url]) {
                $this->json($method, $url, $this->input())->assertNotFound();
            }
        }

        Http::assertNothingSent();
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_never_changes_the_book(string $field, mixed $value): void
    {
        $owner = $this->customer();
        $address = $this->address($owner, true);
        $before = $address->getAttributes();
        $input = [...$this->input(), $field => $value];

        $this->actingAs($owner)->postJson(self::URL, $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson(self::URL.'/'.$address->id, $input)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('useraddresses', 1);
        $this->assertSame($before, $address->refresh()->getAttributes());
        Http::assertNothingSent();
    }

    public static function invalidInputs(): array
    {
        return [
            ['recipientName', '   '], ['recipientName', str_repeat('a', 256)],
            ['recipientPhone', '........'], ['recipientPhone', 'abcdefghi'],
            ['recipientPhone', '1234567'], ['recipientPhone', str_repeat('1', 21)],
            ['recipientPhone', ['0912345678']], ['provinceCity', null],
            ['provinceCode', 1], ['provinceCode', '1'], ['provinceCode', '001'],
            ['provinceCode', '../'], ['ward', ''], ['wardCode', 4],
            ['wardCode', '0004'], ['addressDetail', ''], ['addressDetail', str_repeat('a', 1001)],
            ['isDefault', 'yes'], ['isDefault', null],
        ];
    }

    #[DataProvider('vietnameseValidationMessages')]
    public function test_address_validation_is_vietnamese_regardless_of_application_locale(string $field, mixed $value, string $message): void
    {
        $this->actingAs($this->customer());

        foreach (['en', 'vi'] as $locale) {
            $this->app->setLocale($locale);
            $this->postJson(self::URL, [...$this->input(), $field => $value])
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Vui lòng kiểm tra thông tin địa chỉ.')
                ->assertJsonPath('errors.'.$field.'.0', $message);
        }

        $this->assertDatabaseCount('useraddresses', 0);
        Http::assertNothingSent();
    }

    public static function vietnameseValidationMessages(): array
    {
        return [
            ['recipientName', '', 'Vui lòng nhập tên người nhận.'],
            ['recipientPhone', '', 'Vui lòng nhập số điện thoại người nhận.'],
            ['addressDetail', '', 'Vui lòng nhập địa chỉ chi tiết.'],
            ['provinceCode', '', 'Vui lòng chọn tỉnh/thành phố.'],
            ['wardCode', '', 'Vui lòng chọn xã/phường.'],
            ['recipientName', ['Tên không hợp lệ'], 'Thông tin tên người nhận phải là chuỗi ký tự.'],
            ['recipientName', str_repeat('a', 256), 'Trường tên người nhận không được vượt quá 255 ký tự.'],
            ['recipientPhone', 'abcdefghi', 'Số điện thoại người nhận không hợp lệ.'],
            ['recipientPhone', str_repeat('1', 21), 'Trường số điện thoại người nhận không được vượt quá 20 ký tự.'],
            ['provinceCode', '1', 'Mã tỉnh/thành phố phải gồm 2 chữ số.'],
            ['wardCode', '0004', 'Mã xã/phường phải gồm 5 chữ số.'],
            ['isDefault', 'yes', 'Lựa chọn địa chỉ mặc định không hợp lệ.'],
        ];
    }

    #[DataProvider('invalidAdministrativeCodes')]
    public function test_unknown_or_mismatched_administrative_codes_are_rejected(array $changes, string $field): void
    {
        $owner = $this->customer();
        $address = $this->address($owner, true);

        $this->actingAs($owner)->putJson(self::URL.'/'.$address->id, [...$this->input(), ...$changes])
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame('01', $address->refresh()->province_code);
        $this->assertSame('00004', $address->ward_code);
        $this->assertTrue($address->is_default);
    }

    public static function invalidAdministrativeCodes(): array
    {
        return [[['provinceCode' => '99'], 'provinceCode'], [['provinceCode' => '79', 'wardCode' => '00004'], 'wardCode']];
    }

    public function test_catalog_outage_cannot_partially_save_or_change_the_default(): void
    {
        $owner = $this->customer();
        $address = $this->address($owner, true);
        $before = $address->getAttributes();
        $this->catalogAvailable = false;

        $this->actingAs($owner)->postJson(self::URL, [...$this->input(), 'isDefault' => true])->assertStatus(503);
        $this->putJson(self::URL.'/'.$address->id, [...$this->input(), 'recipientName' => 'Changed'])->assertStatus(503);

        $this->assertDatabaseCount('useraddresses', 1);
        $this->assertSame($before, $address->refresh()->getAttributes());
        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_valid_cached_catalog_data_can_be_used_during_an_outage(): void
    {
        $owner = $this->customer();
        $response = $this->actingAs($owner)->postJson(self::URL, $this->input())->assertCreated();
        $this->catalogAvailable = false;

        $this->putJson(self::URL.'/'.$response->json('data.id'), [...$this->input(), 'recipientName' => 'Updated'])
            ->assertOk()->assertJsonPath('data.recipientName', 'Updated');

        Http::assertSentCount(2);
    }

    public function test_a_cancelled_insert_rolls_back_clearing_the_previous_default(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        UserAddress::saving(fn (): bool => false);

        $this->actingAs($owner)->postJson(self::URL, [...$this->input(), 'isDefault' => true])->assertServerError();

        $this->assertDatabaseCount('useraddresses', 1);
        $this->assertTrue($original->refresh()->is_default);
    }

    public function test_a_failure_after_saving_rolls_back_data_and_default_changes(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        $selected = $this->address($owner);
        $before = $selected->getAttributes();
        UserAddress::saved(function (): void {
            throw new RuntimeException('Simulated database failure after saving.');
        });

        $this->actingAs($owner)->putJson(self::URL.'/'.$selected->id, [...$this->input(), 'recipientName' => 'Changed', 'isDefault' => true])
            ->assertServerError();

        $this->assertTrue($original->refresh()->is_default);
        $this->assertSame($before, $selected->refresh()->getAttributes());
    }

    public function test_failed_replacement_restores_the_deleted_default(): void
    {
        $owner = $this->customer();
        $original = $this->address($owner, true);
        $replacement = $this->address($owner);
        UserAddress::saving(fn (): bool => false);

        $this->actingAs($owner)->deleteJson(self::URL.'/'.$original->id)->assertServerError();

        $this->assertDatabaseCount('useraddresses', 2);
        $this->assertTrue($original->refresh()->is_default);
        $this->assertFalse($replacement->refresh()->is_default);
    }

    public function test_deleting_an_account_cascades_only_its_own_addresses(): void
    {
        $owner = $this->customer();
        $address = $this->address($owner, true);
        $other = $this->address($this->customer(), true);

        $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->assertModelMissing($address);
        $this->assertModelExists($other);
    }

    public function test_the_real_write_routes_require_csrf_and_accept_the_session_token(): void
    {
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $owner = $this->customer();
        $address = $this->address($owner, true);
        $this->actingAs($owner)->withSession(['_token' => 'address-test-token']);

        foreach ($this->operations($address->id) as [$method, $url]) {
            if ($method !== 'GET') {
                $this->json($method, $url, $this->input())->assertStatus(419);
            }
        }

        $this->withHeader('X-CSRF-TOKEN', 'address-test-token')->postJson(self::URL, $this->input())->assertCreated();
    }

    private function customer(string $role = 'CUSTOMER'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function address(User $owner, bool $default = false, array $attributes = []): UserAddress
    {
        $address = new UserAddress;
        $address->forceFill([
            'recipient_name' => 'Huy Phạm', 'recipient_phone' => '0912345678',
            'province_city' => 'Hà Nội', 'province_code' => '01',
            'ward' => 'Phường Ba Đình', 'ward_code' => '00004', 'address_detail' => 'Số 10, đường A',
            'is_default' => $default, ...$attributes,
        ]);
        $address->user()->associate($owner);
        $address->save();

        return $address->refresh();
    }

    private function input(): array
    {
        return [
            'recipientName' => 'Huy Phạm', 'recipientPhone' => '0912345678',
            'provinceCity' => 'Hà Nội', 'provinceCode' => '01',
            'ward' => 'Phường Ba Đình', 'wardCode' => '00004', 'addressDetail' => 'Số 10, đường A',
        ];
    }

    private function operations(string $id): array
    {
        return [
            ['GET', self::URL], ['POST', self::URL],
            ['GET', self::URL.'/'.$id], ['PUT', self::URL.'/'.$id],
            ['DELETE', self::URL.'/'.$id], ['PUT', self::URL.'/'.$id.'/default'],
        ];
    }
}
