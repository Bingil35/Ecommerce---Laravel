<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Thông báo nghiệp vụ theo schema dùng chung; được ghi trong transaction của quyết định duyệt. */
class ModerationNotifications
{
    public function send(int $userId, string $type, ?string $reference, string $title, string $content): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId,
            'reference_type' => $type, 'reference_id' => $reference,
            'title' => Str::limit($title, 255, ''), 'content' => $content,
            'is_read' => false, 'created_at' => now(),
        ]);
    }
}
