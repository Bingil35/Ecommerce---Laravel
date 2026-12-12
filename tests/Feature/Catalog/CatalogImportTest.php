<?php

namespace Tests\Feature\Catalog;

use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CatalogSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class CatalogImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_groups_variants_and_creates_drafts_only_for_the_authenticated_shop(): void
    {
        [$user, $shop] = $this->owner();
        $otherShop = Shop::factory()->create();
        $categoryId = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $categoryId, 'name' => 'Áo thun', 'slug' => 'ao-thun']);

        $file = $this->csv([
            ['ao', 'Áo', 'ao-thun', "Mô tả sau dấu phẩy,\nxuống hàng", 'A-001', '1250.50', '8', '{"Màu":"Đỏ","Cỡ":"M"}'],
            ['ao', 'Áo', 'ao-thun', "Mô tả sau dấu phẩy,\nxuống hàng", 'A-002', '1350', '1', '{"Cỡ":"M","Màu":"Xanh"}'],
        ]);

        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), [
            'file' => $file, 'shop_id' => $otherShop->id,
        ])->assertCreated()->assertExactJson(['products' => 1, 'variants' => 2]);

        $this->assertDatabaseHas('products', ['shop_id' => $shop->id, 'slug' => 'ao', 'status' => 'DRAFT', 'category_id' => $categoryId]);
        $this->assertDatabaseMissing('products', ['shop_id' => $otherShop->id]);
        $this->assertDatabaseHas('product_variants', ['sku' => 'A-001', 'price' => 1250.50]);
        $this->assertDatabaseHas('inventories', ['quantity' => 8]);
        $this->assertDatabaseCount('product_options', 2);
        $this->assertDatabaseCount('product_option_values', 3);
        $this->assertDatabaseCount('variant_option_values', 4);
    }

    public function test_csv_reports_invalid_rows_and_does_not_write_valid_rows_from_the_same_file(): void
    {
        [$user] = $this->owner();
        $file = $this->csv([
            ['ao', 'Áo', '', '', 'A-001', '100', '8', '{"Màu":"Đỏ"}'],
            ['ao', 'Áo', '', '', 'A-001', '100', '8', '{"Màu":"Xanh"}'],
            ['ao', 'Áo', '', '', 'A-003', '200', '2', '{"màu":"đỏ"}'],
            ['ao', 'Áo', '', '', 'A-004', '200', '2', '{"Cỡ":"M"}'],
            ['ao', 'Áo', '', '', '*A-002', '-10', 'x', '[]'],
        ]);

        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $file])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.3.sku', 'rows.4.options', 'rows.5.options', 'rows.6.sku', 'rows.6.price', 'rows.6.stock']);

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('inventories', 0);
    }

    public function test_csv_preserves_literal_leading_apostrophes(): void
    {
        [$user] = $this->owner();

        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv([
            ['literal', "'@Brand", '', "'=mô tả", 'SKU', '10', '1', ''],
        ])])->assertCreated();

        $this->assertDatabaseHas('products', [
            'slug' => 'literal', 'name' => "'@Brand", 'description' => "'=mô tả",
        ]);
    }

    public function test_xlsx_can_import_text_skus_and_reports_actual_row_numbers(): void
    {
        [$user] = $this->owner();
        $url = route('shop-owner.products.import.store');
        $valid = ['ao', 'Áo', '', '', '00042', 25.5, 0, ''];
        $invalid = ['quan', 'Quần', '', '', 'P-001', 'abc', 1, ''];

        $this->actingAs($user)->postJson($url, ['file' => $this->excel([$valid, [], $invalid])])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.4.price');
        $this->assertDatabaseCount('products', 0);

        $this->postJson($url, ['file' => $this->excel([$valid])])->assertCreated();
        $this->assertDatabaseHas('product_variants', ['sku' => '00042', 'price' => 25.50]);
    }

    public function test_a_database_failure_rolls_back_rows_written_earlier_in_the_import(): void
    {
        [$user] = $this->owner();
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_catalog_inventory BEFORE INSERT ON inventories
            WHEN NEW.quantity = 13
            BEGIN
                SELECT RAISE(ABORT, 'fixture inventory constraint');
            END;
            SQL);

        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv([
            ['first', 'First', '', '', 'FIRST', '10', '1', ''],
            ['second', 'Second', '', '', 'SECOND', '10', '13', ''],
        ])])->assertServerError();

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('inventories', 0);
    }

    public function test_bad_headers_and_invalid_workbooks_are_rejected(): void
    {
        [$user] = $this->owner();
        $url = route('shop-owner.products.import.store');
        $this->actingAs($user)->postJson($url, [
            'file' => UploadedFile::fake()->createWithContent('products.csv', "slug,slug,sku\nfoo,bar,S1\n"),
        ])->assertUnprocessable()->assertJsonValidationErrors('rows.1.header');

        $this->postJson($url, [
            'file' => UploadedFile::fake()->createWithContent('products.xlsx', 'Not a workbook'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_a_slug_owned_by_another_shop_cannot_be_overwritten(): void
    {
        [$user] = $this->owner();
        $otherShop = Shop::factory()->create();
        DB::table('products')->insert([
            'id' => (string) Str::uuid(), 'shop_id' => $otherShop->id, 'slug' => 'existing', 'name' => 'Original',
        ]);

        $this->actingAs($user)->postJson(route('shop-owner.products.import.store'), ['file' => $this->csv([
            ['new', 'New', '', '', 'NEW', '10', '1', ''],
            ['existing', 'Overwrite', '', '', 'OTHER', '10', '1', ''],
        ])])->assertUnprocessable()->assertJsonValidationErrors('rows.3.slug');

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['shop_id' => $otherShop->id, 'slug' => 'existing', 'name' => 'Original']);
    }

    public function test_import_page_and_submission_are_restricted_to_shop_owners(): void
    {
        $url = route('shop-owner.products.import');
        $this->postJson($url)->assertUnauthorized();
        $customer = User::factory()->create();
        $customer->assignRole('CUSTOMER');
        $this->actingAs($customer)->postJson($url)->assertForbidden();

        [$owner] = $this->owner();
        $this->withoutVite();
        $this->actingAs($owner)->get($url)->assertInertia(fn (Assert $page) => $page->component('shop-owner/import-products'));

        $this->from($url)->post($url, ['file' => $this->csv([
            ['bad', 'Bad', '', '', 'SKU', 'abc', '1', ''],
        ])])->assertRedirect($url)->assertSessionHasErrors('rows.2.price');

        $this->post($url, ['file' => $this->csv([
            ['good', 'Good', '', '', 'SKU', '1.00', '1', ''],
        ])])->assertRedirect($url);
        $this->assertDatabaseHas('products', ['slug' => 'good']);
    }

    public function test_import_enforces_the_same_limit_shown_on_the_form(): void
    {
        [$owner] = $this->owner();
        $this->withoutVite();
        $this->actingAs($owner)->get(route('shop-owner.products.import'))
            ->assertInertia(fn (Assert $page) => $page->where('maxUploadKiB', fn (int $limit) => $limit > 0 && $limit <= 5120));

        $response = $this->get(route('shop-owner.products.import'));
        $limit = $response->inertiaProps('maxUploadKiB');
        $this->assertIsInt($limit);
        $this->postJson(route('shop-owner.products.import.store'), [
            'file' => UploadedFile::fake()->create('products.csv', $limit + 1),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    /** @return array{User, Shop} */
    private function owner(): array
    {
        $user = User::factory()->create();
        $user->assignRole('SHOP_OWNER');

        return [$user, Shop::factory()->active()->create(['owner_user_id' => $user->id])];
    }

    /** @param list<list<string>> $rows */
    private function csv(array $rows): UploadedFile
    {
        $stream = fopen('php://temp', 'w+b');
        $this->assertIsResource($stream);
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ([CatalogSheet::HEADERS, ...$rows] as $row) {
            fputcsv($stream, $row, ';', '"', '');
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return UploadedFile::fake()->createWithContent('products.csv', $content);
    }

    /** @param list<list<int|float|string>> $rows */
    private function excel(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'catalog-import-');
        $this->assertIsString($path);
        $writer = new Writer;
        $writer->openToFile($path);
        try {
            foreach ([CatalogSheet::HEADERS, ...$rows] as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            $writer->close();

            return UploadedFile::fake()->createWithContent('products.xlsx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
