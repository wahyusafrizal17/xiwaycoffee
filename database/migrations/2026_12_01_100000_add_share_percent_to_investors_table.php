<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investors', function (Blueprint $table) {
            // Saham tetap (%). Kosong = ikut membagi sisa saham sesuai modal (termasuk topup).
            $table->decimal('share_percent', 5, 2)->nullable()->after('capital');
        });

        // Kesepakatan Des 2026: Wahyu 60%, sisa 40% dibagi Johan & Rizky sesuai modal.
        DB::table('investors')->where('name', 'Wahyu')->update(['share_percent' => 60]);
    }

    public function down(): void
    {
        Schema::table('investors', function (Blueprint $table) {
            $table->dropColumn('share_percent');
        });
    }
};
