<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnexpectedValueException;

/** Danh mục cùng nguồn với frontend tham khảo; chỉ gửi mã địa giới, không gửi địa chỉ khách hàng. */
class AdministrativeAddressCatalog
{
    private const API = 'https://www.tinhthanhpho.com/api/v1';

    /** @return array{province_city: string, ward: string} */
    public function resolve(string $provinceCode, string $wardCode): array
    {
        $provinces = $this->names('new-provinces', 100);
        $province = $provinces['code:'.$provinceCode] ?? null;

        if ($province === null) {
            throw ValidationException::withMessages([
                'provinceCode' => 'Tỉnh/thành phố không có trong danh mục hiện hành.',
            ]);
        }

        $wards = $this->names('new-provinces/'.$provinceCode.'/wards', 5000, $provinceCode);
        $ward = $wards['code:'.$wardCode] ?? null;

        if ($ward === null) {
            throw ValidationException::withMessages([
                'wardCode' => 'Xã/phường không thuộc tỉnh/thành phố đã chọn.',
            ]);
        }

        return ['province_city' => $province, 'ward' => $ward];
    }

    /** @return array<string, string> */
    private function names(string $path, int $limit, ?string $provinceCode = null): array
    {
        /** @var array<string, string> $names */
        $names = Cache::remember('customer-addresses:catalog:v1:'.$path, now()->addDay(), function () use ($path, $limit, $provinceCode): array {
            try {
                $payload = Http::acceptJson()
                    ->connectTimeout(3)
                    ->timeout(8)
                    ->get(self::API.'/'.$path, ['limit' => $limit])
                    ->throw()
                    ->json();

                if (! is_array($payload) || ($payload['success'] ?? null) !== true
                    || ! is_array($payload['data'] ?? null) || ! array_is_list($payload['data'])
                    || $payload['data'] === []) {
                    throw new UnexpectedValueException('Invalid administrative catalog response.');
                }

                $names = [];

                foreach ($payload['data'] as $item) {
                    if (! is_array($item) || ! is_string($item['code'] ?? null)
                        || preg_match($provinceCode === null ? '/\A[0-9]{2}\z/' : '/\A[0-9]{5}\z/', $item['code']) !== 1
                        || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
                        throw new UnexpectedValueException('Invalid administrative catalog item.');
                    }

                    $name = trim($item['name']);

                    if ($provinceCode !== null) {
                        if (($item['province_code'] ?? null) !== $provinceCode
                            || ! is_string($item['type'] ?? null) || trim($item['type']) === '') {
                            throw new UnexpectedValueException('Invalid ward province or type.');
                        }

                        $name = trim($item['type']).' '.$name;
                    }

                    if (mb_strlen($name) > 255 || isset($names['code:'.$item['code']])) {
                        throw new UnexpectedValueException('Invalid or duplicate administrative name.');
                    }

                    $names['code:'.$item['code']] = $name;
                }

                return $names;
            } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
                throw new HttpException(503, 'Không tải được danh mục tỉnh/thành, xã/phường. Vui lòng thử lại sau.', $exception);
            }
        });

        return $names;
    }
}
