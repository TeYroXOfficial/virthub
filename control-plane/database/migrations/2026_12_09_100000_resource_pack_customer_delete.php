<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Czy klient sam usuwa maszyny z pakietu zasobów. Domyślnie nie — maszynę
 * usuwa obsługa; administrator może na to pozwolić dla wybranego pakietu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resource_packs', function (Blueprint $table) {
            $table->boolean('customer_can_delete')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('resource_packs', function (Blueprint $table) {
            $table->dropColumn('customer_can_delete');
        });
    }
};
