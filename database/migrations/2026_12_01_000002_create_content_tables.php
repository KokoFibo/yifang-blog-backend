<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_en', 60)->nullable()->index();
            $table->string('name_zh', 60)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->enum('lang', ['en', 'zh']);
            $table->string('slug', 190);
            $table->string('translation_key', 190)->index();
            $table->string('title', 255);
            $table->string('description', 600)->default('');
            $table->longText('body');
            $table->enum('format', ['md', 'html'])->default('html');
            $table->enum('content_lang', ['en', 'id', 'zh'])->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->date('pub_date');
            $table->date('updated_date')->nullable();
            $table->string('author_name', 100)->default('Yifang Admin');
            $table->string('cover_url', 700)->nullable();
            $table->string('cover_alt', 255)->nullable();
            $table->string('cover_srcset', 1500)->nullable();
            $table->string('cover_og_url', 700)->nullable();
            $table->string('og_url', 700)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['lang', 'slug'], 'uq_posts_lang_slug');
            $table->index(['lang', 'status', 'deleted_at', 'pub_date'], 'idx_posts_list');
        });

        Schema::create('post_categories', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->primary(['post_id', 'category_id']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('storage_key', 255)->unique();
            $table->string('url', 700);
            $table->enum('kind', ['cover', 'inline', 'og'])->default('inline');
            $table->string('alt', 255)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('bytes_original')->nullable();
            $table->unsignedInteger('bytes_stored')->nullable();
            $table->string('srcset', 1500)->nullable();
            $table->string('og_url', 700)->nullable();
            $table->json('variants')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['deleted_at', 'created_at'], 'idx_media_list');
        });

        Schema::create('hero_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('image_url', 700);
            $table->string('subtitle_en', 500)->nullable();
            $table->string('subtitle_zh', 500)->nullable();
            $table->string('text_color', 20)->default('#ffffff');
            $table->unsignedSmallInteger('desktop_font_size')->default(56);
            $table->unsignedSmallInteger('tablet_font_size')->default(42);
            $table->unsignedSmallInteger('mobile_font_size')->default(28);
            $table->string('font_weight', 20)->default('bold');
            $table->string('text_align', 10)->default('center');
            $table->string('vertical_position', 10)->default('center');
            $table->unsignedTinyInteger('max_width')->default(80);
            $table->unsignedSmallInteger('line_height')->default(120);
            $table->smallInteger('letter_spacing')->default(0);
            $table->string('outline_color', 20)->default('#000000');
            $table->unsignedTinyInteger('outline_width')->default(0);
            $table->boolean('shadow_enabled')->default(true);
            $table->unsignedTinyInteger('shadow_intensity')->default(60);
            $table->string('animation_type', 30)->default('fade-up');
            $table->unsignedSmallInteger('animation_duration')->default(800);
            $table->unsignedSmallInteger('animation_delay')->default(200);
            $table->string('animation_easing', 30)->default('power2.out');
            $table->string('image_focus', 10)->default('center');
            $table->boolean('snow_enabled')->default(false);
            $table->timestamp('start_at');
            $table->timestamp('end_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['start_at', 'end_at']);
        });

        // Riwayat slug: dipakai untuk redirect 301 otomatis saat slug artikel diganti
        Schema::create('slug_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->enum('lang', ['en', 'zh']);
            $table->string('old_slug', 190);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['lang', 'old_slug'], 'uq_slug_history');
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name', 120)->nullable();
            $table->string('action', 60);
            $table->string('entity', 40);
            $table->string('entity_id', 60)->nullable();
            $table->string('summary', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('slug_history');
        Schema::dropIfExists('hero_schedules');
        Schema::dropIfExists('media');
        Schema::dropIfExists('post_categories');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('categories');
    }
};
