<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Danh mục được ghim phiên bản trong resources/data, dùng chung cho UI và validation.
 *
 * @phpstan-type Ward array{code: string, name: string, type: string}
 * @phpstan-type Province array{code: string, name: string, wards: list<Ward>}
 */
class AdministrativeAddressCatalog
{
    /** @var list<Province>|null */
    private ?array $catalog = null;

    /** @return list<array{code: string, name: string}> */
    public function provinces(): array
    {
        return array_map(fn (array $province): array => [
            'code' => $province['code'], 'name' => $province['name'],
        ], $this->catalog());
    }

    /** @return list<array{code: string, name: string, type: string, province_code: string}> */
    public function wards(string $provinceCode): array
    {
        return array_map(fn (array $ward): array => [
            ...$ward, 'province_code' => $provinceCode,
        ], $this->province($provinceCode)['wards']);
    }

    /** @return array{province_city: string, ward: string} */
    public function resolve(string $provinceCode, string $wardCode): array
    {
        $province = $this->province($provinceCode);

        foreach ($province['wards'] as $ward) {
            if ($ward['code'] === $wardCode) {
                return ['province_city' => $province['name'], 'ward' => $ward['type'].' '.$ward['name']];
            }
        }

        throw ValidationException::withMessages([
            'wardCode' => 'Xã/phường không thuộc tỉnh/thành phố đã chọn.',
        ]);
    }

    /** @return Province */
    private function province(string $code): array
    {
        foreach ($this->catalog() as $province) {
            if ($province['code'] === $code) {
                return $province;
            }
        }

        throw ValidationException::withMessages([
            'provinceCode' => 'Tỉnh/thành phố không có trong danh mục hiện hành.',
        ]);
    }

    /** @return list<Province> */
    private function catalog(): array
    {
        if ($this->catalog === null) {
            /** @var array{provinces: list<Province>} $data */
            $data = File::json(resource_path('data/vietnam-addresses.json'), JSON_THROW_ON_ERROR);
            $this->catalog = $data['provinces'];
        }

        return $this->catalog;
    }
}
