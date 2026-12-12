<?php

namespace Tests\Feature\Addresses;

use App\Services\AdministrativeAddressCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdministrativeAddressCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_responses_are_not_cached_and_can_be_retried(mixed $body, int $status): void
    {
        Http::fakeSequence()
            ->push($body, $status)
            ->push(['success' => true, 'data' => [['code' => '01', 'name' => 'Hà Nội']]])
            ->push(['success' => true, 'data' => [['code' => '00004', 'name' => 'Ba Đình', 'type' => 'Phường', 'province_code' => '01']]]);

        $catalog = $this->app->make(AdministrativeAddressCatalog::class);

        try {
            $catalog->resolve('01', '00004');
            $this->fail('An unavailable catalog must not be accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }

        $this->assertSame(['province_city' => 'Hà Nội', 'ward' => 'Phường Ba Đình'], $catalog->resolve('01', '00004'));
        Http::assertSentCount(3);
    }

    public static function invalidResponses(): array
    {
        return [
            [[], 503], ['not-json', 200], [['success' => false, 'data' => []], 200],
            [['success' => true, 'data' => []], 200],
            [['success' => true, 'data' => 'not-a-list'], 200],
            [['success' => true, 'data' => [['code' => 1, 'name' => 'Hà Nội']]], 200],
            [['success' => true, 'data' => [['code' => '01', 'name' => '  ']]], 200],
            [['success' => true, 'data' => [['code' => '01', 'name' => str_repeat('a', 256)]]], 200],
            [['success' => true, 'data' => [['code' => '01', 'name' => 'A'], ['code' => '01', 'name' => 'B']]], 200],
        ];
    }

    public function test_connection_failures_return_a_temporary_unavailable_error(): void
    {
        Http::fake(fn () => throw new ConnectionException('Simulated connection timeout.'));

        try {
            $this->app->make(AdministrativeAddressCatalog::class)->resolve('01', '00004');
            $this->fail('A timeout must not be accepted as valid administrative data.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
    }

    #[DataProvider('invalidWards')]
    public function test_invalid_ward_catalogs_cannot_validate_an_address(array $ward): void
    {
        Http::fakeSequence()
            ->push(['success' => true, 'data' => [['code' => '01', 'name' => 'Hà Nội']]])
            ->push(['success' => true, 'data' => [$ward]]);

        try {
            $this->app->make(AdministrativeAddressCatalog::class)->resolve('01', '00004');
            $this->fail('Invalid ward metadata must not be accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
    }

    public static function invalidWards(): array
    {
        return [
            [['code' => '00004', 'name' => 'Ba Đình', 'type' => 'Phường', 'province_code' => '79']],
            [['code' => '00004', 'name' => 'Ba Đình', 'province_code' => '01']],
            [['code' => '0004', 'name' => 'Ba Đình', 'type' => 'Phường', 'province_code' => '01']],
        ];
    }
}
