<?php

namespace App\Http\Requests\Storefront;

use App\Enums\ProductSort;
use App\Http\Requests\Shop\SaveShopRequest;
use App\Services\Storefront\ProductSearch;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Tham số tìm kiếm, lọc, sắp xếp và phân trang của GET /api/public/products (SCRUM-75).
 *
 * Tên tham số dùng camelCase như perPage có sẵn, để khớp với frontend React.
 *
 * @phpstan-import-type SearchFilters from ProductSearch
 */
class SearchProductsRequest extends FormRequest
{
    public const PER_PAGE = 24;

    public const MAX_PER_PAGE = 48;

    /** Giới hạn của DECIMAL(18,2). */
    private const MAX_PRICE = 9999999999999999;

    private const BOOLEAN = 'in:true,false,1,0';

    private const MAX_PROVINCES = 100;

    /** API công khai, không cần đăng nhập. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public static function pageRules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
        ];
    }

    /** @return array<string, list<string|Enum>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            // Nhiều danh mục / thương hiệu phân tách bằng dấu phẩy: category=ao,quan (slug không chứa dấu phẩy).
            'category' => ['nullable', 'string', 'max:1000'],
            'brand' => ['nullable', 'string', 'max:1000'],
            'shop' => ['nullable', 'string', 'max:255'],
            // Tỉnh/thành do chủ shop có thể tự gõ nên có thể chứa dấu phẩy: nhiều giá trị gửi dạng mảng
            // shopProvince[]=...; một giá trị shopProvince=... vẫn nhận (prepareForValidation đổi thành mảng).
            'shopProvince' => ['nullable', 'array', 'max:'.self::MAX_PROVINCES],
            // Cùng giới hạn với tỉnh/thành lưu ở shop, để giá trị từ /shop-locations luôn lọc lại được.
            'shopProvince.*' => ['nullable', 'string', 'max:'.SaveShopRequest::ADDRESS_PROVINCE_MAX],
            'priceMin' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            'priceMax' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_PRICE],
            'ratingMin' => ['nullable', 'numeric', 'between:0,5'],
            'inStock' => ['nullable', self::BOOLEAN],
            'featured' => ['nullable', self::BOOLEAN],
            'sort' => ['nullable', Rule::enum(ProductSort::class)],
            ...self::pageRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($province = $this->input('shopProvince'))) {
            $this->merge(['shopProvince' => [$province]]);
        }
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $min = $this->input('priceMin');
            $max = $this->input('priceMax');
            if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max && ! $validator->errors()->has('priceMax')) {
                $validator->errors()->add('priceMax', 'Giá tối đa phải lớn hơn hoặc bằng giá tối thiểu.');
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'q' => 'từ khóa', 'category' => 'danh mục', 'brand' => 'thương hiệu', 'shop' => 'cửa hàng', 'shopProvince' => 'tỉnh/thành của cửa hàng', 'shopProvince.*' => 'tỉnh/thành của cửa hàng',
            'priceMin' => 'giá tối thiểu', 'priceMax' => 'giá tối đa', 'ratingMin' => 'đánh giá tối thiểu',
            'inStock' => 'còn hàng', 'featured' => 'nổi bật', 'sort' => 'sắp xếp', 'page' => 'trang', 'perPage' => 'số mục mỗi trang',
        ];
    }

    /**
     * Bộ lọc đã chuẩn hóa; giá trị rỗng nghĩa là không lọc.
     *
     * @return SearchFilters
     */
    public function filters(): array
    {
        $data = $this->validated();
        $split = fn (?string $value, string $pattern): array => array_values(array_unique(
            preg_split($pattern, trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        $bool = fn (string $key): ?bool => isset($data[$key]) ? filter_var($data[$key], FILTER_VALIDATE_BOOLEAN) : null;

        return [
            'q' => $split($data['q'] ?? null, '/\s+/u'),
            'category' => $split($data['category'] ?? null, '/\s*,\s*/u'),
            'brand' => $split($data['brand'] ?? null, '/\s*,\s*/u'),
            'shop' => $data['shop'] ?? null,
            'shopProvince' => array_values(array_unique(array_filter($data['shopProvince'] ?? [], fn ($value) => $value !== null))),
            'priceMin' => isset($data['priceMin']) ? (string) $data['priceMin'] : null,
            'priceMax' => isset($data['priceMax']) ? (string) $data['priceMax'] : null,
            'ratingMin' => isset($data['ratingMin']) ? (string) $data['ratingMin'] : null,
            'inStock' => $bool('inStock'),
            'featured' => $bool('featured'),
            'sort' => ProductSort::tryFrom((string) ($data['sort'] ?? '')) ?? ProductSort::Relevance,
        ];
    }

    public function page(): int
    {
        return self::clampPage($this->validated('page', 1));
    }

    /**
     * Trang đã qua rule integer có thể tới PHP_INT_MAX, khi đó offset (page - 1) * perPage tràn int và truy vấn lỗi 500.
     * Kẹp về trang lớn nhất còn tính được offset: trang đó vốn đã rỗng nên kết quả không đổi.
     */
    public static function clampPage(mixed $page): int
    {
        return min((int) ($page ?? 1), intdiv(PHP_INT_MAX, self::MAX_PER_PAGE));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('perPage') ?? self::PER_PAGE);
    }
}
