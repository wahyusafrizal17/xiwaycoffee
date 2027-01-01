<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Waktu order lunas. Laporan pendapatan memakai tanggal ini, bukan tanggal order dibuat,
     * supaya order yang di-hold hari ini dan dibayar besok tercatat besok.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('completed_at');
            $table->index(['outlet_id', 'paid_at']);
        });

        // Data lama: waktu pembayaran terakhir (yang membuat order lunas).
        DB::table('orders')
            ->where('payment_status', 'paid')
            ->update([
                'paid_at' => DB::raw("(select max(payments.created_at) from payments where payments.order_id = orders.id and payments.status = 'paid')"),
            ]);

        // Order lunas tanpa baris pembayaran: pakai waktu order dibuat.
        DB::table('orders')
            ->where('payment_status', 'paid')
            ->whereNull('paid_at')
            ->update(['paid_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'paid_at']);
            $table->dropColumn('paid_at');
        });
    }
};
