<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('price_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('video_game_id');
            $table->decimal('target_price', 12, 2);
            $table->string('currency', 8)->default('USD');
            $table->string('region_code', 8)->nullable();
            $table->string('email')->nullable();
            $table->timestamps();

            $table->index(['video_game_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_alerts');
    }
};
