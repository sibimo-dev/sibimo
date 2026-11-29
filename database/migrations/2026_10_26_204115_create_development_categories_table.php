<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('development_categories', function (Blueprint $table) {
            $table->id('category_id');
            $table->string('category_name')->unique();
            $table->string('slug', 50)->unique();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('development_categories');
    }
};

