<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Pesanan web (scan QR): dikonfirmasi kasir dulu sebelum masuk dapur/bar.
            $table->timestamp('confirmed_at')->nullable()->after('held_at');
            $table->string('contact_phone', 30)->nullable()->after('notes');
            $table->string('customer_note', 255)->nullable()->after('contact_phone');
            $table->index(['outlet_id', 'channel', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['outlet_id', 'channel', 'confirmed_at']);
            $table->dropColumn(['confirmed_at', 'contact_phone', 'customer_note']);
        });
    }
};
