<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Garansi jasa (30 Nov 2026, aturan 41). service_types = garansi acuan (boleh kosong),
// service_items = garansi sebenarnya di servis itu, diisi atau diubah pemilik per kasus.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_days')->nullable()->after('default_price');
        });

        Schema::table('service_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_days')->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('service_items', fn (Blueprint $table) => $table->dropColumn('warranty_days'));
        Schema::table('service_types', fn (Blueprint $table) => $table->dropColumn('warranty_days'));
    }
};
