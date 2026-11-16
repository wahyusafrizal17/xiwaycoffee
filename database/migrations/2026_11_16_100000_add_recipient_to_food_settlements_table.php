<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_settlements', function (Blueprint $table) {
            $table->string('recipient', 120)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('food_settlements', function (Blueprint $table) {
            $table->dropColumn('recipient');
        });
    }
};
