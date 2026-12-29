<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\Points\DailyCheckIn;
use App\Services\Points\KalaPoints;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KalaPointsController
{
    public function show(Request $request, KalaPoints $points, DailyCheckIn $checkIn): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $balance = $points->balance($user->id);
        $account = DB::table('kala_accounts')->where('user_id', $user->id)->value('id');

        return ApiResponse::success('Kala Xu của bạn.', ['balance' => $balance, 'available' => max(0, $balance), 'policy' => config('kala'),
            'dailyCheckIn' => $checkIn->status($user),
            'transactions' => DB::table('kala_transactions')->where('account_id', $account)->orderByDesc('sequence')->paginate(20)]);
    }

    public function checkIn(Request $request, DailyCheckIn $checkIn): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $result = $checkIn->claim($user);

        return ApiResponse::success($result['credited'] ? 'Nhận Kala Xu điểm danh thành công.' : 'Bạn đã nhận Xu hôm nay rồi.', $result);
    }
}
