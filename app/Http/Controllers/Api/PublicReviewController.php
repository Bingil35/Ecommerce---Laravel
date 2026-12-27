<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Reviews\ProductReviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Đánh giá công khai của sản phẩm (SCRUM-98): /api/public/products/{slug}/reviews?rating=5&sort=helpful&page=2.
 */
class PublicReviewController extends Controller
{
    public function __construct(private readonly ProductReviews $reviews) {}

    public function index(Request $request, string $slug): JsonResponse
    {
        $input = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'sort' => ['nullable', 'string', Rule::in(ProductReviews::SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], [
            'rating.integer' => 'Số sao phải từ 1 đến 5.',
            'rating.between' => 'Số sao phải từ 1 đến 5.',
            'sort.in' => 'Cách sắp xếp không hợp lệ.',
            'page.integer' => 'Số trang không hợp lệ.',
            'page.min' => 'Số trang không hợp lệ.',
            'page.max' => 'Số trang không hợp lệ.',
        ]);

        return ApiResponse::success('Lấy đánh giá sản phẩm thành công.', $this->reviews->forProduct(
            $slug,
            isset($input['rating']) ? (int) $input['rating'] : null,
            (string) ($input['sort'] ?? 'newest'),
            (int) ($input['page'] ?? 1),
        ));
    }
}
