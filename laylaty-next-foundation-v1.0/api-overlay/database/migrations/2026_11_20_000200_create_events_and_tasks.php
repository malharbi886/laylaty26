<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 160);
            $table->string('event_type', 30);
            $table->date('event_date')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('location_text', 500)->nullable();
            $table->decimal('budget', 12, 2)->nullable()->comment('Planning only: no stored value');
            $table->string('status', 24)->default('planning');
            $table->timestamps();
            $table->index(['owner_id', 'event_date']);
        });
        Schema::create('event_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('collaborator');
            $table->unique(['event_id', 'user_id']);
        });
        Schema::create('event_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('status', 24)->default('pending');
            $table->string('priority', 16)->default('normal');
            $table->date('due_date')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['event_id', 'sort_order']);
        });
        Schema::create('event_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('invited_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('role', 32)->default('collaborator');
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['event_id', 'invited_user_id']);
            $table->index(['invited_user_id', 'status']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('event_invitations');
        Schema::dropIfExists('event_tasks');
        Schema::dropIfExists('event_members');
        Schema::dropIfExists('events');
    }
};
