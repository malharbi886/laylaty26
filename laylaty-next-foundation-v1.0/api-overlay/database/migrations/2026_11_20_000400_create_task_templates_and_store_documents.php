<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('task_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 30);
            $table->foreignId('activity_id')->nullable()->constrained('activities')->nullOnDelete();
            $table->string('title', 180);
            $table->unsignedSmallInteger('recommended_days_before')->default(30);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->unique(['event_type', 'title']);
        });

        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->foreignId('task_template_id')->nullable()->constrained('task_templates')->nullOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained('activities')->nullOnDelete();
            $table->unique(['event_id', 'task_template_id']);
        });

        Schema::create('store_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('document_type', 40);
            $table->string('original_name', 255);
            $table->string('storage_path', 512)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('review_status', 20)->default('pending');
            $table->timestamps();
            $table->index(['store_id', 'review_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_documents');
        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->dropUnique(['event_id', 'task_template_id']);
            $table->dropConstrainedForeignId('activity_id');
            $table->dropConstrainedForeignId('task_template_id');
        });
        Schema::dropIfExists('task_templates');
    }
};
