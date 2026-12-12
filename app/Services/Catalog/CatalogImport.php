<?php

namespace App\Services\Catalog;

use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Normalizer;
use stdClass;

/**
 * @phpstan-type Variant array{sku: string, price: string, stock: int, options: array<string, string>, combination: string}
 * @phpstan-type Product array{row: int, slug: string, name: string, category: string, description: string, variants: array<string, Variant>}
 */
class CatalogImport
{
    public function __construct(private CatalogInput $input, private Stock $stock) {}

    /** @return array{products: int, variants: int} */
    public function import(Shop $shop, string $path, bool $xlsx): array
    {
        $products = $this->parse($path, $xlsx);

        return DB::transaction(function () use ($shop, $products): array {
            // Cùng thứ tự khóa với xóa tài khoản: user trước, shop sau.
            $owner = User::query()->whereKey($shop->owner_user_id)->lockForUpdate()->first();
            abort_unless($owner?->isActive(), 403);

            $currentShop = $owner->shop()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            abort_unless($currentShop->status === ShopStatus::Active, 403, 'Chỉ cửa hàng đang hoạt động mới có thể nhập sản phẩm.');

            $categories = DB::table('categories')
                ->whereIn('slug', array_filter(array_column($products, 'category'), fn ($slug) => $slug !== ''))
                ->sharedLock()
                ->pluck('id', 'slug');
            $existing = DB::table('products')->where('status', '<>', 'ARCHIVED')
                ->whereIn('slug', array_column($products, 'slug'))->pluck('slug')->flip();
            $errors = [];

            foreach ($products as $product) {
                $row = $product['row'];
                if ($existing->has($product['slug'])) {
                    $errors["rows.$row.slug"] = 'Slug đã tồn tại. Tính năng nhập chỉ tạo sản phẩm mới.';
                }
                if ($product['category'] !== '' && ! $categories->has($product['category'])) {
                    $errors["rows.$row.category"] = 'Không tìm thấy danh mục theo slug.';
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $variantCount = 0;
            foreach ($products as $product) {
                $this->store($currentShop, $product['slug'], $product, $categories->get($product['category']), $owner);
                $variantCount += count($product['variants']);
            }

            return ['products' => count($products), 'variants' => $variantCount];
        }, 3);
    }

    /** @return array<string, Product> */
    private function parse(string $path, bool $xlsx): array
    {
        $headers = null;
        $products = [];
        $errors = [];
        $count = 0;

        foreach ($this->input->rows($path, $xlsx) as $number => $cells) {
            if ($number > 10000) {
                throw ValidationException::withMessages(['file' => 'Tệp vượt quá 10.000 dòng kể cả dòng trống.']);
            }

            if ($headers === null) {
                $headers = $this->headers($cells);

                continue;
            }

            if (array_all($cells, fn ($value) => trim($value ?? '') === '')) {
                continue;
            }

            if (++$count > CatalogSheet::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'Chỉ được nhập tối đa 1.000 dòng dữ liệu mỗi lần.']);
            }

            if ($xlsx) {
                $cells = array_pad($cells, count($headers), null);
                while (count($cells) > count($headers) && end($cells) === null) {
                    array_pop($cells);
                }
            }
            if (count($cells) !== count($headers)) {
                $errors["rows.$number.columns"] = 'Số ô không khớp với hàng tiêu đề.';

                continue;
            }

            $row = array_combine($headers, array_map(fn ($value) => $value ?? '', $cells));
            $validator = Validator::make($row, [
                'slug' => ['required', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
                'name' => ['required', 'string', 'max:255'],
                'category' => ['nullable', 'max:255', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
                'description' => ['nullable', 'string', 'max:10000'],
                'sku' => ['required', 'max:255', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
                'price' => ['required', 'regex:/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/'],
                'stock' => ['required', 'regex:/\A[0-9]{1,9}\z/', 'numeric', 'max:100000000'],
                'options' => ['nullable', 'string', 'max:4000'],
            ], [
                'slug.regex' => 'Slug chỉ gồm chữ thường không dấu, chữ số và dấu gạch nối.',
                'category.regex' => 'Danh mục phải là slug, ví dụ ao-thun.',
                'sku.regex' => 'SKU phải bắt đầu bằng chữ hoặc số và chỉ chứa chữ, số, dấu gạch nối hoặc gạch dưới.',
                'price.regex' => 'Giá phải không âm, có tối đa 12 chữ số nguyên và 2 chữ số thập phân sau dấu chấm.',
                'stock.regex' => 'Tồn kho phải là số nguyên không âm.',
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->messages() as $field => $messages) {
                    $errors["rows.$number.$field"] = $messages[0];
                }

                continue;
            }

            $options = $this->options($row['options']);
            if ($options === null) {
                $errors["rows.$number.options"] = 'Phân loại phải là đối tượng JSON, tối đa 10 cặp tên và giá trị văn bản (1–80 ký tự).';

                continue;
            }

            $slug = 'slug:'.$row['slug'];
            $product = $products[$slug] ?? [
                'row' => $number,
                'slug' => $row['slug'],
                'name' => trim($row['name']),
                'category' => $row['category'],
                'description' => $row['description'],
                'variants' => [],
            ];
            $skuKey = 'sku:'.mb_strtolower($row['sku']);
            $normalized = array_combine(array_map($this->normalize(...), array_keys($options)), array_map($this->normalize(...), $options));
            $combination = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
            $first = reset($product['variants']);
            $matchedOptions = $first === false || array_map($this->normalize(...), array_keys($first['options'])) === array_keys($normalized);

            if ($product['name'] !== trim($row['name']) || $product['category'] !== $row['category'] || $product['description'] !== $row['description']) {
                $errors["rows.$number.slug"] = 'Các dòng cùng slug phải có cùng tên, danh mục và mô tả.';
            } elseif (isset($product['variants'][$skuKey])) {
                $errors["rows.$number.sku"] = 'SKU bị trùng trong cùng sản phẩm.';
            } elseif (! $matchedOptions) {
                $errors["rows.$number.options"] = 'Mọi biến thể của cùng sản phẩm phải có cùng bộ tên phân loại.';
            } elseif (in_array($combination, array_column($product['variants'], 'combination'), true)) {
                $errors["rows.$number.options"] = 'Tổ hợp phân loại bị trùng trong cùng sản phẩm.';
            } else {
                $product['variants'][$skuKey] = [
                    'sku' => $row['sku'],
                    'price' => $row['price'],
                    'stock' => (int) $row['stock'],
                    'options' => $options,
                    'combination' => $combination,
                ];
                $products[$slug] = $product;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        if ($products === []) {
            throw ValidationException::withMessages(['file' => 'Tệp không có dòng sản phẩm để nhập.']);
        }

        return $products;
    }

    /** @param list<string|null> $cells
     * @return list<string>
     */
    private function headers(array $cells): array
    {
        $headers = array_map(fn ($value) => strtolower(trim($value ?? '')), $cells);
        $actual = $headers;
        $expected = CatalogSheet::HEADERS;
        sort($actual);
        sort($expected);

        if ($actual !== $expected) {
            throw ValidationException::withMessages(['rows.1.header' => 'Tiêu đề phải có đủ và không trùng các cột: '.implode(', ', CatalogSheet::HEADERS).'.']);
        }

        return $headers;
    }

    /** @return array<string, string>|null */
    private function options(string $cell): ?array
    {
        if (trim($cell) === '') {
            return [];
        }

        try {
            $decoded = json_decode($cell, false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! $decoded instanceof stdClass) {
            return null;
        }

        $entries = get_object_vars($decoded);
        if (count($entries) > 10) {
            return null;
        }

        $options = [];
        $names = [];
        foreach ($entries as $name => $value) {
            if (! is_string($value)) {
                return null;
            }

            $name = trim((string) $name);
            $value = trim($value);
            $key = $this->normalize($name);
            if ($name === '' || is_numeric($name) || $value === '' || mb_strlen($name) > 80 || mb_strlen($value) > 80 || isset($names[$key])) {
                return null;
            }

            $options[$name] = $value;
            $names[$key] = true;
        }

        uksort($options, fn ($a, $b) => strcmp($this->normalize($a), $this->normalize($b)));

        return $options;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(Normalizer::normalize($value, Normalizer::FORM_C) ?: $value);
    }

    /** @param Product $product */
    private function store(Shop $shop, string $slug, array $product, ?string $category, User $actor): void
    {
        $id = (string) Str::uuid();
        $now = now();

        try {
            DB::table('products')->insert([
                'id' => $id, 'shop_id' => $shop->id, 'category_id' => $category,
                'name' => $product['name'], 'slug' => $slug, 'description' => $product['description'] === '' ? null : $product['description'],
                'status' => 'DRAFT', 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(["rows.{$product['row']}.slug" => 'Slug đã tồn tại.']);
        }

        $optionIds = [];
        $valueIds = [];
        foreach ($product['variants'] as $variant) {
            $variantId = (string) Str::uuid();
            DB::table('product_variants')->insert([
                'id' => $variantId, 'product_id' => $id, 'sku' => $variant['sku'], 'price' => $variant['price'],
                'combination_key' => $variant['combination'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->stock->initialize($variantId, $variant['stock'], $actor);

            foreach ($variant['options'] as $name => $value) {
                $nameKey = $this->normalize($name);
                $valueKey = $this->normalize($value);
                if (! isset($optionIds[$nameKey])) {
                    $optionIds[$nameKey] = (string) Str::uuid();
                    DB::table('product_options')->insert([
                        'id' => $optionIds[$nameKey], 'product_id' => $id, 'name' => $name, 'sort_order' => count($optionIds) - 1,
                    ]);
                }
                if (! isset($valueIds[$nameKey][$valueKey])) {
                    $valueIds[$nameKey][$valueKey] = (string) Str::uuid();
                    DB::table('product_option_values')->insert([
                        'id' => $valueIds[$nameKey][$valueKey], 'product_option_id' => $optionIds[$nameKey],
                        'value' => $value, 'sort_order' => count($valueIds[$nameKey]) - 1,
                    ]);
                }
                DB::table('variant_option_values')->insert([
                    'variant_id' => $variantId, 'option_value_id' => $valueIds[$nameKey][$valueKey],
                ]);
            }
        }
    }
}
