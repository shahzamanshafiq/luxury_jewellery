<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer Reviews page: video reviews. The video itself lives on YouTube; this table only keeps its id, a title and an optional
 * poster picture, so nothing heavy is stored on the website. The owner adds them in Admin -> Customer reviews -> Video reviews.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('youtube_id', 20);
            $table->string('title', 160);
            $table->string('customer_name', 120)->nullable();
            $table->text('caption')->nullable();
            $table->string('poster')->nullable();
            $table->date('published_on')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_published', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('video_reviews');
    }
};
