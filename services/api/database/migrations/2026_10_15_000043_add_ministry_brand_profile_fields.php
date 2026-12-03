<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL can persist before a timed-out installer request records
        // the migration. Resume the missing fields on the next attempt.
        foreach (['logo_path', 'dark_logo_path', 'contact_phone', 'public_address', 'website_label', 'social_links'] as $column) {
            if (Schema::hasColumn('ministry_settings', $column)) continue;
            Schema::table('ministry_settings', function (Blueprint $table) use ($column): void {
                match ($column) {
                    'logo_path' => $table->string('logo_path', 500)->nullable()->after('tagline'),
                    'dark_logo_path' => $table->string('dark_logo_path', 500)->nullable()->after('logo_path'),
                    'contact_phone' => $table->string('contact_phone', 40)->nullable()->after('contact_email'),
                    'public_address' => $table->text('public_address')->nullable()->after('contact_phone'),
                    'website_label' => $table->string('website_label', 160)->nullable()->after('public_address'),
                    'social_links' => $table->json('social_links')->nullable()->after('website_label'),
                };
            });
        }
    }

    public function down(): void
    {
        Schema::table('ministry_settings', function (Blueprint $table): void {
            $table->dropColumn(['logo_path', 'dark_logo_path', 'contact_phone', 'public_address', 'website_label', 'social_links']);
        });
    }
};
