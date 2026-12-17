<?php

namespace Tests\Feature\Catalog;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CatalogSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class CatalogDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_owner_can_download_both_templates_and_only_their_own_catalog(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('SHOP_OWNER');
        $shop = Shop::factory()->create(['owner_user_id' => $owner->id]);
        $other = Shop::factory()->create();

        $this->seedVariant($shop, 'own-product', '=Sản phẩm Việt', '0007');
        $this->seedVariant($other, 'other-product', 'Sản phẩm shop khác', 'OTHER-1');

        $this->actingAs($owner)
            ->get(route('shop-owner.products.template', 'csv'))
            ->assertOk()
            ->assertDownload('product-import-template.csv')
            ->assertStreamedContent("\xEF\xBB\xBF".implode(',', CatalogSheet::HEADERS)."\r\n");

        $this->assertSame([CatalogSheet::HEADERS], $this->readExcel(
            $this->get(route('shop-owner.products.template', 'xlsx'))
                ->assertOk()
                ->assertDownload('product-import-template.xlsx')
                ->streamedContent()
        ));

        $csv = $this->get(route('shop-owner.products.export', 'csv').'?shop_id='.$other->id)
            ->assertOk()->assertDownload('products.csv')->streamedContent();
        $this->assertStringContainsString("own-product,\"'=Sản phẩm Việt\",,,0007,12.50,3", $csv);
        $this->assertStringNotContainsString('OTHER-1', $csv);

        $xlsx = $this->get(route('shop-owner.products.export', 'xlsx'))
            ->assertOk()->assertDownload('products.xlsx')->streamedContent();
        $this->assertSame([
            CatalogSheet::HEADERS,
            ['own-product', '=Sản phẩm Việt', '', '', '0007', '12.50', '3', ''],
        ], $this->readExcel($xlsx));
    }

    public function test_downloads_require_a_verified_shop_owner_with_an_owned_shop(): void
    {
        $url = route('shop-owner.products.export', 'csv');
        $this->getJson($url)->assertUnauthorized();

        $customer = User::factory()->create();
        $customer->assignRole('CUSTOMER');
        $this->actingAs($customer)->getJson($url)->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('ADMIN');
        $this->actingAs($admin)->getJson($url)->assertForbidden();

        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('SHOP_OWNER');
        Shop::factory()->create(['owner_user_id' => $unverified->id]);
        $this->actingAs($unverified)->getJson($url)->assertForbidden();

        $owner = User::factory()->create();
        $owner->assignRole('SHOP_OWNER');
        $this->actingAs($owner)->getJson($url)->assertNotFound();
    }

    private function seedVariant(Shop $shop, string $slug, string $name, string $sku): void
    {
        $product = (string) Str::uuid();
        $variant = (string) Str::uuid();

        DB::table('products')->insert(['id' => $product, 'shop_id' => $shop->id, 'slug' => $slug, 'name' => $name]);
        DB::table('product_variants')->insert([
            'id' => $variant, 'product_id' => $product, 'sku' => $sku, 'price' => 12.5,
            'combination_key' => hash('sha256', '[]'),
        ]);
        DB::table('inventories')->insert(['id' => (string) Str::uuid(), 'variant_id' => $variant, 'quantity' => 3]);
    }

    /** @return list<array<int, mixed>> */
    private function readExcel(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog-download-');
        $this->assertIsString($path);
        file_put_contents($path, $content);

        $reader = new Reader;
        try {
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }

            return $rows;
        } finally {
            $reader->close();
            unlink($path);
        }
    }
}
