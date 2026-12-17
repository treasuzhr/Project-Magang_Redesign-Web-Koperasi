<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengurus', function (Blueprint $table): void {
            $table->id();
            $table->string('periode', 32);
            $table->string('nama');
            $table->string('jabatan');
            $table->string('foto')->nullable();
            $table->unsignedInteger('urutan')->default(0);
            $table->boolean('aktif')->default(true);
            $table->foreignId('atasan_id')->nullable()->constrained('pengurus')->nullOnDelete();
            $table->timestamps();
            $table->unique(['periode', 'nama']);
            $table->index(['aktif', 'periode', 'urutan']);
        });

        Schema::create('site_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('footer_text')->nullable();
            $table->text('footer_address')->nullable();
            $table->text('contact_address')->nullable();
            $table->string('phone', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('service_hours')->nullable();
            $table->text('map_url')->nullable();
            $table->text('instagram_url')->nullable();
            $table->text('facebook_url')->nullable();
            $table->text('youtube_url')->nullable();
            $table->string('hero_image')->nullable();
            $table->string('hero_eyebrow')->nullable();
            $table->string('hero_title')->nullable();
            $table->string('hero_title_accent')->nullable();
            $table->text('hero_text')->nullable();
            $table->string('hero_button_label')->nullable();
            $table->text('hero_button_url')->nullable();
            $table->string('about_image')->nullable();
            $table->text('about_history')->nullable();
            $table->text('about_vision')->nullable();
            $table->text('about_mission')->nullable();
            $table->string('home_about_title')->nullable();
            $table->string('home_about_accent')->nullable();
            $table->text('home_about_text')->nullable();
            $table->unsignedInteger('member_count_override')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('pengurus');
    }
};
