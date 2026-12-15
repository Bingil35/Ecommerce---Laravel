<?php

namespace Tests\Feature\Addresses;

use App\Services\AdministrativeAddressCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdministrativeAddressCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([], 403)]);
    }

    public function test_a_cold_catalog_can_resolve_addresses_with_all_external_requests_blocked(): void
    {
        Cache::flush();
        $catalog = $this->app->make(AdministrativeAddressCatalog::class);

        $this->assertSame(['province_city' => 'Hà Nội', 'ward' => 'Phường Ba Đình'], $catalog->resolve('01', '00004'));
        $this->assertSame(['province_city' => 'Hồ Chí Minh', 'ward' => 'Phường Sài Gòn'], $catalog->resolve('79', '26740'));
        Http::assertNothingSent();
    }

    public function test_the_versioned_catalog_is_complete_and_has_unique_string_codes(): void
    {
        $catalog = $this->app->make(AdministrativeAddressCatalog::class);
        $provinces = $catalog->provinces();
        $this->assertCount(34, $provinces);
        $provinceCodes = array_column($provinces, 'code');
        $this->assertSame($provinceCodes, array_values(array_unique($provinceCodes)));
        $wardCodes = [];

        foreach ($provinces as $province) {
            $this->assertMatchesRegularExpression('/\\A[0-9]{2}\\z/', $province['code']);
            $this->assertNotSame('', trim($province['name']));
            $wards = $catalog->wards($province['code']);
            $this->assertNotEmpty($wards);

            foreach ($wards as $ward) {
                if (preg_match('/\\A[0-9]{5}\\z/', $ward['code']) !== 1
                    || $ward['province_code'] !== $province['code']
                    || ! in_array($ward['type'], ['Phường', 'Xã', 'Đặc khu'], true)
                    || trim($ward['name']) === ''
                    || mb_strlen($ward['type'].' '.$ward['name']) > 255) {
                    $this->fail('Invalid administrative record: '.json_encode($ward, JSON_UNESCAPED_UNICODE));
                }

                $wardCodes[] = $ward['code'];
            }
        }

        $this->assertCount(3321, $wardCodes);
        $this->assertSame($wardCodes, array_values(array_unique($wardCodes)));
        Http::assertNothingSent();
    }

    #[DataProvider('invalidCodes')]
    public function test_unknown_or_mismatched_codes_remain_invalid(string $province, string $ward, string $field): void
    {
        try {
            $this->app->make(AdministrativeAddressCatalog::class)->resolve($province, $ward);
            $this->fail('Invalid administrative codes must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }

        Http::assertNothingSent();
    }

    public static function invalidCodes(): array
    {
        return [
            ['99', '00004', 'provinceCode'],
            ['79', '00004', 'wardCode'],
            ['01', '99999', 'wardCode'],
        ];
    }

    public function test_the_data_source_is_pinned_and_its_license_is_included(): void
    {
        $data = File::json(resource_path('data/vietnam-addresses.json'), JSON_THROW_ON_ERROR);
        $this->assertMatchesRegularExpression('/\\A[0-9a-f]{40}\\z/', $data['revision']);
        $this->assertStringContainsString('/'.$data['revision'].'/', $data['source']);
        $this->assertStringContainsString('MIT License', File::get(resource_path('data/vietnam-addresses.LICENSE')));
        $this->assertStringContainsString('Copyright (c) 2021 Thang Le Quoc', File::get(resource_path('data/vietnam-addresses.LICENSE')));
    }
}
