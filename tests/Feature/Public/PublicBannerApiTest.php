<?php

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/banners: banner hệ thống (systembanners) đang hoạt động (SCRUM-73).
 */
class PublicBannerApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    public function test_only_active_banners_are_listed_ordered_by_priority(): void
    {
        $this->banner('Thứ ba', 10, image: '/b3.png');
        $first = $this->banner('Thứ nhất', -5, image: '/b1.png');
        $this->banner('Thứ hai', 0, image: '/b2.png');

        $this->api('banners')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy banner thành công.')
            ->assertJsonStructure(['data' => ['*' => ['id', 'title', 'imageUrl', 'priority']]])
            ->assertJsonPath('data.0', ['id' => $first, 'title' => 'Thứ nhất', 'imageUrl' => '/b1.png', 'priority' => -5])
            ->assertJsonPath('data.1.title', 'Thứ hai')
            ->assertJsonPath('data.2.title', 'Thứ ba')
            ->assertJsonMissingPath('data.0.status');
    }

    public function test_banner_that_is_not_active_is_not_listed_publicly(): void
    {
        $this->banner('Hiện');
        foreach (['INACTIVE', 'PENDING', 'EXPIRED'] as $status) {
            $this->banner("Ẩn $status", status: $status);
        }

        $this->assertSame(['Hiện'], array_column($this->api('banners')->assertOk()->json('data'), 'title'));
    }

    public function test_active_banner_without_image_is_not_listed(): void
    {
        // Hành vi hiện tại: banner ACTIVE nhưng image_url NULL bị bỏ để không render khung ảnh trống.
        $this->banner('Có ảnh');
        $this->banner('Không ảnh', image: null);

        $this->assertSame(['Có ảnh'], array_column($this->api('banners')->assertOk()->json('data'), 'title'));
    }

    public function test_banners_with_equal_priority_keep_a_stable_order(): void
    {
        $this->banner('Bê', 1);
        $this->banner('An', 1);
        $first = $this->banner(null, 1);
        $second = $this->banner(null, 1);

        // Cùng priority thì theo title (NULL đứng trước), trùng nữa thì theo id.
        $expected = [...($first < $second ? [$first, $second] : [$second, $first])];
        foreach (range(1, 3) as $ignored) {
            $banners = $this->api('banners')->assertOk()->json('data');
            $this->assertSame([...$expected, 'An', 'Bê'], [$banners[0]['id'], $banners[1]['id'], $banners[2]['title'], $banners[3]['title']]);
            $this->assertNull($banners[0]['title']);
        }
    }

    public function test_empty_database_returns_an_empty_banner_list(): void
    {
        $this->api('banners')->assertOk()->assertJsonPath('data', []);
    }
}
