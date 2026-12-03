<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('service_occurrences', function (Blueprint $table): void {
            $table->string('external_zoom_join_url', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_occurrences', function (Blueprint $table): void {
            $table->dropColumn('external_zoom_join_url');
        });
    }
};
