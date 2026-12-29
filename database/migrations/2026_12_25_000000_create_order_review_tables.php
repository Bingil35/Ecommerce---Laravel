<?php

use App\Services\Orders\LegacyCommerceUpgrade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        LegacyCommerceUpgrade::extensions();
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_quotes');
    }
};
