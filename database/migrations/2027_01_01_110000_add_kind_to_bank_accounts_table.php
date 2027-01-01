<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tiap outlet punya dua akun: Rekening Utama (pembayaran digital) dan Kas Kecil (uang tunai di laci).
     * Akun lama otomatis menjadi Rekening Utama, saldonya tidak berubah.
     */
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->string('kind', 20)->default('main')->after('outlet_id');
        });

        DB::table('bank_accounts')->update(['kind' => 'main', 'name' => 'Rekening Utama']);

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->unique(['outlet_id', 'kind']);
        });

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropUnique(['outlet_id']);
        });
    }

    public function down(): void
    {
        DB::table('bank_movements')
            ->whereIn('bank_account_id', DB::table('bank_accounts')->where('kind', '!=', 'main')->select('id'))
            ->delete();
        DB::table('bank_accounts')->where('kind', '!=', 'main')->delete();

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->unique(['outlet_id']);
        });

        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropUnique(['outlet_id', 'kind']);
            $table->dropColumn('kind');
        });
    }
};
