<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name_ar', 160);
            $table->string('kind', 24)->default('service');
        });
        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
            $table->index(['owner_id', 'status']);
        });
        Schema::create('store_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('city', 120)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['id', 'store_id']);
        });
        Schema::create('store_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 24);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['store_id', 'user_id']);
            $table->foreign(['branch_id', 'store_id'])
                ->references(['id', 'store_id'])->on('store_branches')->restrictOnDelete();
            $table->index(['user_id', 'active']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('store_staff');
        Schema::dropIfExists('store_branches');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('activities');
    }
};
