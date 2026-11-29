<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Harga per satuan bahan seperti SKM (Rp32,7433/gr) butuh lebih dari 2 desimal agar HPP sama dengan Excel.
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost', 18, 6)->default(0)->change();
            $table->decimal('purchase_price', 15, 2)->nullable()->after('cost');
            $table->decimal('pack_size', 15, 4)->nullable()->after('purchase_price');
            $table->boolean('excluded_from_ops')->default(false)->after('pack_size');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 18, 6)->nullable()->after('unit_price');
        });

        // Snapshot HPP transaksi lama memakai cost saat ini, sebelum resep baru diimpor, supaya laporan lama tidak berubah.
        DB::table('order_items')
            ->whereNull('unit_cost')
            ->whereNotNull('product_id')
            ->update(['unit_cost' => DB::raw('(SELECT products.cost FROM products WHERE products.id = order_items.product_id)')]);

        Schema::create('product_cost_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('old_purchase_price', 15, 2)->nullable();
            $table->decimal('new_purchase_price', 15, 2)->nullable();
            $table->decimal('old_pack_size', 15, 4)->nullable();
            $table->decimal('new_pack_size', 15, 4)->nullable();
            $table->decimal('old_cost', 18, 6)->nullable();
            $table->decimal('new_cost', 18, 6)->nullable();
            $table->string('reason', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('old_price', 15, 2)->nullable();
            $table->decimal('price', 15, 2);
            $table->date('effective_from');
            $table->timestamp('applied_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('product_cost_histories');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['purchase_price', 'pack_size', 'excluded_from_ops']);
            $table->decimal('cost', 15, 2)->default(0)->change();
        });
    }
};
