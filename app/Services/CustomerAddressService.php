<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAddress;
use RuntimeException;

/**
 * @phpstan-type AddressData array{recipient_name: string, recipient_phone: string, province_city: string, province_code: string, ward: string, ward_code: string, address_detail: string}
 */
class CustomerAddressService
{
    public function __construct(private readonly AdministrativeAddressCatalog $catalog) {}

    public function findOwned(User $owner, string $id): UserAddress
    {
        // Không dùng model binding không giới hạn hoặc Gate::before có ngoại lệ ADMIN.
        return $owner->addresses()->whereKey($id)->firstOrFail();
    }

    /** @param AddressData $data */
    public function create(User $owner, array $data, bool $makeDefault = false): UserAddress
    {
        $data = $this->canonicalData($data);

        return $owner->getConnection()->transaction(function () use ($owner, $data, $makeDefault): UserAddress {
            $owner = $this->lockOwner($owner);
            $address = $owner->addresses()->make($data);
            $address->is_default = $makeDefault || ! $owner->addresses()->where('is_default', true)->exists();

            if ($address->is_default) {
                $this->clearDefault($owner);
            }

            return $this->save($address);
        });
    }

    /** @param AddressData $data */
    public function update(User $owner, string $id, array $data, bool $makeDefault = false): UserAddress
    {
        $this->findOwned($owner, $id);
        $data = $this->canonicalData($data);

        return $owner->getConnection()->transaction(function () use ($owner, $id, $data, $makeDefault): UserAddress {
            $owner = $this->lockOwner($owner);
            $address = $this->findOwned($owner, $id);
            $address->fill($data);
            $address->is_default = $address->is_default || $makeDefault
                || ! $owner->addresses()->where('is_default', true)->exists();

            if ($address->is_default) {
                $this->clearDefault($owner, $address);
            }

            return $this->save($address);
        });
    }

    public function delete(User $owner, string $id): void
    {
        $owner->getConnection()->transaction(function () use ($owner, $id): void {
            $owner = $this->lockOwner($owner);
            $address = $this->findOwned($owner, $id);
            $wasDefault = $address->is_default;

            if (! $address->delete()) {
                throw new RuntimeException('Unable to delete the customer address.');
            }

            if ($wasDefault) {
                $replacement = $owner->addresses()->latest()->orderByDesc('id')->first();

                if ($replacement !== null) {
                    $this->clearDefault($owner, $replacement);
                    $replacement->is_default = true;
                    $this->save($replacement);
                }
            }
        });
    }

    public function setDefault(User $owner, string $id): UserAddress
    {
        return $owner->getConnection()->transaction(function () use ($owner, $id): UserAddress {
            $owner = $this->lockOwner($owner);
            $address = $this->findOwned($owner, $id);
            $this->clearDefault($owner, $address);
            $address->is_default = true;

            return $this->save($address);
        });
    }

    /**
     * Khóa user trước mọi thay đổi, kể cả khi sổ địa chỉ còn trống.
     * Các request của cùng chủ được tuần tự hóa trên MySQL/PostgreSQL.
     */
    private function lockOwner(User $owner): User
    {
        return $owner->newQuery()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
    }

    private function clearDefault(User $owner, ?UserAddress $except = null): void
    {
        $addresses = $owner->addresses()->where('is_default', true);

        if ($except !== null) {
            $addresses->where('id', '!=', $except->id);
        }

        $addresses->update(['is_default' => false]);
    }

    private function save(UserAddress $address): UserAddress
    {
        if (! $address->save()) {
            throw new RuntimeException('Unable to save the customer address.');
        }

        return $address;
    }

    /**
     * @param  AddressData  $data
     * @return AddressData
     */
    private function canonicalData(array $data): array
    {
        return array_replace($data, $this->catalog->resolve($data['province_code'], $data['ward_code']));
    }
}
