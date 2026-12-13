<?php

namespace Tests\Feature\Public;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Public\Concerns\BuildsPublicCatalog;
use Tests\TestCase;

/**
 * GET /api/public/categories: cây danh mục công khai (SCRUM-73).
 */
class PublicCategoryApiTest extends TestCase
{
    use BuildsPublicCatalog;
    use RefreshDatabase;

    // Nhóm A: luồng thành công

    public function test_active_categories_are_returned_as_a_tree_ordered_by_sort_order(): void
    {
        $fashion = $this->category('thoi-trang', sort: 2);
        $this->category('dien-tu', sort: 1);
        $this->category('ao', $fashion, sort: 5);
        $this->category('giay', $fashion, sort: 0);

        $response = $this->api('categories')->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('message', 'Lấy danh mục thành công.')
            ->assertJsonStructure(['success', 'message', 'data' => [
                '*' => ['id', 'name', 'slug', 'imageUrl', 'children' => ['*' => ['id', 'name', 'slug', 'imageUrl', 'children']]],
            ]]);

        $tree = $response->json('data');
        $this->assertSame(['dien-tu', 'thoi-trang'], array_column($tree, 'slug'));
        $this->assertSame($fashion, $tree[1]['id']);
        $this->assertSame(['giay', 'ao'], array_column($tree[1]['children'], 'slug'));
        $this->assertSame([], $tree[0]['children']);
    }

    public function test_category_payload_does_not_expose_internal_columns(): void
    {
        $this->category('ao');

        $this->api('categories')->assertOk()
            ->assertJsonMissingPath('data.0.status')->assertJsonMissingPath('data.0.parent_id')
            ->assertJsonMissingPath('data.0.sort_order')->assertJsonMissingPath('data.0.path');
    }

    // Nhóm B: quy tắc hiển thị

    public function test_inactive_category_is_not_listed_publicly(): void
    {
        $this->category('ao');
        $this->category('quan', status: 'INACTIVE');
        $this->category('vay', status: 'PENDING');

        $this->assertSame(['ao'], $this->slugs($this->api('categories'), 'data'));
    }

    public function test_active_child_of_inactive_parent_is_hidden_together_with_its_parent(): void
    {
        $parent = $this->category('thoi-trang', status: 'INACTIVE');
        $child = $this->category('ao', $parent);
        $this->category('ao-thun', $child);

        // Hành vi hiện tại: cây chỉ đi từ gốc qua các mục ACTIVE, nên cả nhánh con bị ẩn, không bị "đẩy lên" gốc.
        $this->assertSame([], $this->api('categories')->assertOk()->json('data'));
    }

    // Nhóm F: trường hợp biên

    public function test_empty_database_returns_an_empty_category_list(): void
    {
        $this->api('categories')->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Lấy danh mục thành công.', 'data' => [],
        ]);
    }

    public function test_four_level_category_tree_is_nested_correctly(): void
    {
        $level1 = $this->category('cap-1');
        $level2 = $this->category('cap-2', $level1);
        $level3 = $this->category('cap-3', $level2);
        $this->category('cap-4', $level3);

        $this->api('categories')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'cap-1')
            ->assertJsonPath('data.0.children.0.slug', 'cap-2')
            ->assertJsonPath('data.0.children.0.children.0.slug', 'cap-3')
            ->assertJsonPath('data.0.children.0.children.0.children.0.slug', 'cap-4')
            ->assertJsonPath('data.0.children.0.children.0.children.0.children', []);
    }

    public function test_category_whose_parent_no_longer_exists_is_skipped_without_error(): void
    {
        $this->category('ao');
        // Khóa ngoại parent_id chặn việc này trong vận hành bình thường; tắt tạm để giả lập dữ liệu hỏng.
        $this->withBrokenForeignKeys(fn () => $this->category('mo-coi', '00000000-0000-0000-0000-000000000000'));

        $this->assertSame(['ao'], $this->slugs($this->api('categories'), 'data'));
        $this->api('products?category=mo-coi')->assertNotFound()->assertJson(['message' => 'Không tìm thấy danh mục.']);
    }

    public function test_categories_with_the_same_sort_order_are_ordered_by_name_then_id(): void
    {
        $this->category('c-slug', sort: 1, name: 'Cam');
        $first = $this->category('a-slug', sort: 1, name: 'Bep');
        $second = $this->category('a2-slug', sort: 1, name: 'Bep');
        $this->category('z-slug', sort: 0, name: 'Zebra');

        // Cùng sort_order thì theo tên; trùng cả tên thì theo id để thứ tự luôn xác định.
        $expected = ['z-slug', ...($first < $second ? ['a-slug', 'a2-slug'] : ['a2-slug', 'a-slug']), 'c-slug'];
        foreach (range(1, 3) as $ignored) {
            $this->assertSame($expected, $this->slugs($this->api('categories'), 'data'));
        }
    }

    public function test_vietnamese_category_names_are_returned_unchanged(): void
    {
        $this->category('do-gia-dung', name: 'Đồ gia dụng & Nhà cửa');

        $this->api('categories')->assertOk()
            ->assertJsonPath('data.0.name', 'Đồ gia dụng & Nhà cửa')
            ->assertJsonPath('data.0.slug', 'do-gia-dung');
    }

    public function test_category_tree_query_count_does_not_grow_with_depth(): void
    {
        $parent = null;
        foreach (range(1, 6) as $i) {
            $parent = $this->category("cap-$i", $parent);
        }
        foreach (range(1, 10) as $i) {
            $this->category("goc-$i");
        }

        // Cây dựng trong bộ nhớ từ một truy vấn; ngưỡng rộng để không vỡ khi thêm middleware.
        $this->assertLessThanOrEqual(3, $this->countQueries('categories'));
    }
}
