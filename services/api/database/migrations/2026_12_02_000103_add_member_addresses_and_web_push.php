<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('address_line_1', 255)->nullable()->after('phone');
            $table->string('address_line_2', 255)->nullable()->after('address_line_1');
            $table->string('locality', 160)->nullable()->after('address_line_2');
            $table->string('region_name', 160)->nullable()->after('locality');
            $table->string('postal_code', 32)->nullable()->after('region_name');
            $table->char('country_code', 2)->nullable()->after('postal_code');
            $table->string('country_name', 120)->nullable()->after('country_code');
        });

        Schema::create('web_push_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('endpoint_hash', 64);
            $table->text('subscription_encrypted');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'endpoint_hash']);
            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_push_subscriptions');
        Schema::table('people', function (Blueprint $table): void {
            $table->dropColumn(['address_line_1', 'address_line_2', 'locality', 'region_name', 'postal_code', 'country_code', 'country_name']);
        });
    }
};
