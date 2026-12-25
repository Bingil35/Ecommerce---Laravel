<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kala_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->bigInteger('balance')->default(0);
        });
        Schema::create('kala_transactions', function (Blueprint $table): void {
            $table->bigIncrements('sequence');
            $table->uuid('id')->unique();
            $table->foreignUuid('account_id')->constrained('kala_accounts')->restrictOnDelete();
            $table->bigInteger('delta');
            $table->bigInteger('balance_after');
            $table->string('kind', 40);
            $table->string('source', 120);
            $table->string('reference', 200);
            $table->uuid('reverses_id')->nullable()->unique();
            $table->dateTime('created_at');
            $table->unique(['account_id', 'kind', 'source']);
            $table->index(['account_id', 'created_at']);
        });
        // MySQL requires the referenced UUID unique index to exist before adding
        // this self-reference. Blueprint creates fluent unique indexes separately.
        Schema::table('kala_transactions', function (Blueprint $table): void {
            $table->foreign('reverses_id')->references('id')->on('kala_transactions')->restrictOnDelete();
        });
        // Enforce append-only history even when callers bypass Eloquent.
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'kala_ledger_no_'.strtolower($operation);
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER $name BEFORE $operation ON kala_transactions BEGIN SELECT RAISE(ABORT, 'Kala ledger is immutable'); END");
            } elseif (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::unprepared("CREATE TRIGGER $name BEFORE $operation ON kala_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kala ledger is immutable'");
            } else {
                throw new RuntimeException('Kala ledger requires SQLite, MySQL or MariaDB.');
            }
        }
        Schema::table('suborders', function (Blueprint $table): void {
            $table->unsignedBigInteger('points_used')->default(0);
            $table->decimal('points_discount', 18, 2)->default(0);
            $table->json('points_policy')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::unprepared('DROP TRIGGER IF EXISTS kala_ledger_no_'.$operation);
        }
        Schema::table('suborders', fn (Blueprint $table) => $table->dropColumn(['points_used', 'points_discount', 'points_policy']));
        Schema::dropIfExists('kala_transactions');
        Schema::dropIfExists('kala_accounts');
    }
};
