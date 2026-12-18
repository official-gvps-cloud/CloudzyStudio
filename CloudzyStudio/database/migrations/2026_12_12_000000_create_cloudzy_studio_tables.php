<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloudzy_page_settings', function (Blueprint $table) {
            $table->id();
            $table->string('page_key', 120)->unique();
            $table->string('area', 20)->default('public');
            $table->string('design', 40)->default('');
            $table->string('palette', 40)->default('');
            $table->json('layout')->nullable();
            $table->json('sections')->nullable();
            $table->json('seo')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('cloudzy_page_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('page_key', 120)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('cloudzy_looks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloudzy_page_revisions');
        Schema::dropIfExists('cloudzy_page_settings');
        Schema::dropIfExists('cloudzy_looks');
    }
};
