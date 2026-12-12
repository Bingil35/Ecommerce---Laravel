<?php

namespace App\Services\Catalog;

use App\Models\User;
use App\Services\Inventory\Stock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Normalizer;

class ProductVariants
{
    public function __construct(private Stock $stock) {}

    /**
     * @param  list<array{name:string,values:list<string>}>  $options
     * @param  list<array{id?:string,sku:string,price:string,compare_at_price?:string,status:string,stock?:int,values:list<string>}>  $variants
     */
    public function sync(string $product, array $options, array $variants, User $actor): void
    {
        $existing = DB::table('product_variants')->where('product_id', $product)->where('status', '<>', 'ARCHIVED')
            ->lockForUpdate()->get()->keyBy('id');
        $retained = array_filter(array_column($variants, 'id'));
        foreach ($retained as $id) {
            abort_unless($existing->has($id), 404);
        }
        $removed = $existing->except($retained)->pluck('id')->all();
        $this->archive($removed);

        // Giải phóng khóa duy nhất trong giao dịch để có thể hoán đổi SKU hoặc tổ hợp.
        foreach ($retained as $id) {
            DB::table('product_variants')->where('id', $id)->update(['sku' => '#'.$id, 'combination_key' => '#'.$id]);
        }
        DB::table('product_options')->where('product_id', $product)->delete();
        $values = $this->createOptions($product, $options);
        $keys = [];
        foreach ($variants as $index => $variant) {
            $selections = [];
            $ids = [];
            if (count($variant['values']) !== count($options)) {
                throw ValidationException::withMessages(["variants.$index.values" => 'Mỗi biến thể cần một giá trị cho từng thuộc tính.']);
            }
            foreach ($options as $i => $option) {
                $value = $this->normalize($variant['values'][$i]);
                if (! isset($values[$i][$value])) {
                    throw ValidationException::withMessages(["variants.$index.values" => 'Giá trị không thuộc thuộc tính đã chọn.']);
                }
                $selections[$this->normalize($option['name'])] = $value;
                $ids[] = $values[$i][$value];
            }
            ksort($selections, SORT_STRING);
            $key = hash('sha256', json_encode($selections, JSON_THROW_ON_ERROR));
            if (isset($keys[$key])) {
                throw ValidationException::withMessages(["variants.$index.values" => 'Tổ hợp thuộc tính bị trùng.']);
            }
            $keys[$key] = true;
            $fields = [
                'sku' => $variant['sku'], 'price' => $variant['price'], 'compare_at_price' => $variant['compare_at_price'] ?? null,
                'status' => $variant['status'], 'combination_key' => $key, 'updated_at' => now(),
            ];
            if (isset($variant['id'])) {
                $id = $variant['id'];
                if ($existing[$id]->combination_key !== $key || $existing[$id]->sku !== $variant['sku']) {
                    $this->assertRemovable([$id]);
                }
                DB::table('product_variants')->where('id', $id)->update($fields);
            } else {
                $id = (string) Str::uuid();
                DB::table('product_variants')->insert($fields + ['id' => $id, 'product_id' => $product, 'created_at' => now()]);
                $this->stock->initialize($id, (int) ($variant['stock'] ?? 0), $actor, fromImport: false);
            }
            DB::table('variant_option_values')->insert(array_map(
                fn ($valueId) => ['variant_id' => $id, 'option_value_id' => $valueId], $ids
            ));
        }
    }

    /** @param array<array-key,string> $ids */
    public function archive(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->assertRemovable($ids);
        DB::table('product_variants')->whereIn('id', $ids)->update([
            'status' => 'ARCHIVED',
            'archive_key' => DB::raw('id'),
            'updated_at' => now(),
        ]);
    }

    /** @param array<array-key,string> $ids */
    private function assertRemovable(array $ids): void
    {
        $inventories = DB::table('inventories')->whereIn('variant_id', $ids)->orderBy('variant_id')->lockForUpdate()->get();
        foreach ($inventories as $row) {
            if ($row->reserved_quantity > 0 || $row->sold_quantity > 0) {
                throw ValidationException::withMessages(['variants' => 'Không được xóa, đổi SKU hoặc tổ hợp của biến thể đã bán hoặc đang giữ hàng.']);
            }
        }
    }

    /**
     * @param  list<array{name:string,values:list<string>}>  $options
     * @return array<int,array<string,string>>
     */
    private function createOptions(string $product, array $options): array
    {
        $values = [];
        $names = [];
        foreach ($options as $index => $option) {
            $name = $this->normalize($option['name']);
            if (isset($names[$name]) || is_numeric($name)) {
                throw ValidationException::withMessages(["options.$index.name" => 'Tên thuộc tính trùng hoặc chỉ chứa số.']);
            }
            $names[$name] = true;
            $optionId = (string) Str::uuid();
            DB::table('product_options')->insert([
                'id' => $optionId, 'product_id' => $product, 'name' => trim($option['name']), 'sort_order' => $index,
            ]);
            $rows = [];
            foreach ($option['values'] as $position => $value) {
                $key = $this->normalize($value);
                if (isset($values[$index][$key])) {
                    throw ValidationException::withMessages(["options.$index.values" => 'Giá trị thuộc tính bị trùng.']);
                }
                $id = (string) Str::uuid();
                $values[$index][$key] = $id;
                $rows[] = ['id' => $id, 'product_option_id' => $optionId, 'value' => trim($value), 'sort_order' => $position];
            }
            DB::table('product_option_values')->insert($rows);
        }

        return $values;
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(Normalizer::normalize(trim($value), Normalizer::FORM_C) ?: trim($value));
    }
}
