<?php

use App\Services\Orders\LegacyCommerceUpgrade;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        LegacyCommerceUpgrade::transfer();
    }

    public function down(): void
    {
        // Data conversion is intentionally preserved; restoring a pre-merge DB uses its consistent backup.
    }
};
