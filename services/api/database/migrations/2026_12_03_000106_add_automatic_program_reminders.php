<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->boolean('program_reminders_enabled')->default(true);
            $table->boolean('program_reminders_day_enabled')->default(true);
            $table->boolean('program_reminders_hour_enabled')->default(true);
        });
        Schema::table('service_reminder_subscriptions', function (Blueprint $table): void {
            $table->string('source', 16)->default('manual')->index();
        });
        Schema::create('program_reminder_mutes', function (Blueprint $table): void {
            $table->foreignUuid('person_id')->constrained('people')->cascadeOnDelete();
            $table->foreignUuid('service_occurrence_id')->constrained('service_occurrences')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['person_id', 'service_occurrence_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_reminder_mutes');
        Schema::table('service_reminder_subscriptions', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('notification_preferences', fn (Blueprint $table) => $table->dropColumn(['program_reminders_enabled', 'program_reminders_day_enabled', 'program_reminders_hour_enabled']));
    }
};
