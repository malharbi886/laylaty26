<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('item_type', 20)->default('service');
            $table->decimal('indicative_price', 12, 2)->nullable()->comment('Informational price; no payment collection');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['store_id', 'active']);
            $table->unique(['id', 'store_id']);
        });

        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->unique(['id', 'event_id']);
        });

        Schema::create('service_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('event_id')->constrained('events')->restrictOnDelete();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->unsignedBigInteger('catalog_item_id');
            $table->unsignedBigInteger('event_task_id')->nullable();
            $table->uuid('client_request_id');
            $table->date('requested_date')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->decimal('indicative_price', 12, 2)->nullable();
            $table->string('status', 24)->default('new');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->foreign(['catalog_item_id', 'store_id'])
                ->references(['id', 'store_id'])->on('catalog_items')->restrictOnDelete();
            $table->foreign(['event_task_id', 'event_id'])
                ->references(['id', 'event_id'])->on('event_tasks')->restrictOnDelete();
            $table->unique(['customer_id', 'client_request_id']);
            $table->index(['store_id', 'status', 'created_at']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['event_id', 'status']);
        });

        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->foreignId('completed_by_request_id')->nullable()
                ->constrained('service_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('completed_by_request_id');
        });
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('catalog_items');
        Schema::table('event_tasks', function (Blueprint $table): void {
            $table->dropUnique(['id', 'event_id']);
        });
    }
};
