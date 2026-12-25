<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Services\FlashSales\FlashSales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicFlashSalesController
{
    public function index(Request $request, FlashSales $sales): JsonResponse
    {
        $input = $request->validate(['when' => ['sometimes', 'in:live,upcoming,all'], 'productId' => ['sometimes', 'uuid']]);

        return ApiResponse::success('Flash Sale đang mở và sắp diễn ra.', ['serverNow' => now()->toISOString(), 'campaigns' => $sales->listing($input['when'] ?? 'all', $input['productId'] ?? null)]);
    }
}
