<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SQLite rebuilds the table and must be able to toggle FK enforcement outside a transaction.
    public $withinTransaction = false;

    public function up(): void
    {
        $this->changeShopOwner(nullable: true);
    }

    public function down(): void
    {
        if (DB::table('shops')->whereNull('owner_user_id')->exists()) {
            throw new RuntimeException('Cannot restore required shop owners without losing archived shops.');
        }

        $this->changeShopOwner(nullable: false);
    }

    private function changeShopOwner(bool $nullable): void
    {
        Schema::table('shops', function (Blueprint $table) use ($nullable) {
            $table->dropForeign(['owner_user_id']);
            $table->foreignId('owner_user_id')->nullable($nullable)->change();
            $table->foreign('owner_user_id')->references('id')->on('users')
                ->onDelete($nullable ? 'restrict' : 'cascade');
        });
    }
};
