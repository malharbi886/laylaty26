<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('type', 16); // product | service
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable(); // quote-on-request when null
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['store_id', 'id']);
            $table->index(['store_id', 'type', 'active']);
        });
        Schema::create('store_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('status', 24)->default('new');
            $table->text('notes')->nullable();
            $table->decimal('quoted_total', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'id']);
            $table->index(['store_id', 'status', 'created_at']);
        });
        Schema::create('store_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('order_id');
            $table->foreignId('item_id');
            $table->unsignedInteger('quantity');
            $table->decimal('quoted_unit_price', 12, 2)->nullable();
            $table->string('item_name', 160);
            $table->foreign(['store_id', 'order_id'])->references(['store_id', 'id'])->on('store_orders')->cascadeOnDelete();
            $table->foreign(['store_id', 'item_id'])->references(['store_id', 'id'])->on('store_items')->restrictOnDelete();
        });
        Schema::create('store_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->foreignId('branch_id')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 24)->default('requested');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'id']);
            $table->foreign(['branch_id', 'store_id'])->references(['id', 'store_id'])->on('store_branches')->restrictOnDelete();
            $table->index(['store_id', 'starts_at', 'ends_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_bookings');
        Schema::dropIfExists('store_order_lines');
        Schema::dropIfExists('store_orders');
        Schema::dropIfExists('store_items');
    }
};
