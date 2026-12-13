<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SaveCustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\AdministrativeAddressCatalog;
use App\Services\CustomerAddressService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAddressController extends Controller
{
    public function __construct(private readonly CustomerAddressService $addresses) {}

    public function provinces(AdministrativeAddressCatalog $catalog): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách tỉnh/thành phố thành công.', $catalog->provinces());
    }

    public function wards(AdministrativeAddressCatalog $catalog, string $province): JsonResponse
    {
        return ApiResponse::success('Lấy danh sách xã/phường thành công.', $catalog->wards($province));
    }

    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $addresses = $user->addresses()->orderByDesc('is_default')->latest()->orderByDesc('id')->get();

        return ApiResponse::success('Lấy danh sách địa chỉ thành công.', CustomerAddressResource::collection($addresses)->resolve($request));
    }

    public function show(Request $request, #[CurrentUser] User $user, string $address): JsonResponse
    {
        return ApiResponse::success('Lấy địa chỉ thành công.', CustomerAddressResource::make($this->addresses->findOwned($user, $address))->resolve($request));
    }

    public function store(SaveCustomerAddressRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $address = $this->addresses->create($user, $request->addressData(), $request->boolean('isDefault'));

        return ApiResponse::success('Thêm địa chỉ thành công.', CustomerAddressResource::make($address)->resolve($request), 201);
    }

    public function update(SaveCustomerAddressRequest $request, #[CurrentUser] User $user, string $address): JsonResponse
    {
        $address = $this->addresses->update($user, $address, $request->addressData(), $request->boolean('isDefault'));

        return ApiResponse::success('Cập nhật địa chỉ thành công.', CustomerAddressResource::make($address)->resolve($request));
    }

    public function destroy(#[CurrentUser] User $user, string $address): JsonResponse
    {
        $this->addresses->delete($user, $address);

        return ApiResponse::success('Xóa địa chỉ thành công.');
    }

    public function setDefault(Request $request, #[CurrentUser] User $user, string $address): JsonResponse
    {
        $address = $this->addresses->setDefault($user, $address);

        return ApiResponse::success('Đặt địa chỉ mặc định thành công.', CustomerAddressResource::make($address)->resolve($request));
    }
}
