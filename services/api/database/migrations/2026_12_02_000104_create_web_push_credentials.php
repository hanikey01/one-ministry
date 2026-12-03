<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('web_push_credentials', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('subject', 254);
            $table->string('public_key', 255);
            $table->text('private_key_encrypted');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_push_credentials');
    }
};
