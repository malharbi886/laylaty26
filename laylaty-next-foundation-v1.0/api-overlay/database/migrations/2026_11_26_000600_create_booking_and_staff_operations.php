<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('store_staff', function (Blueprint $table): void {
            $table->string('employee_number', 30)->nullable();
            $table->unique(['store_id', 'employee_number']);
        });

        Schema::create('store_staff_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->foreign(['branch_id', 'store_id'])->references(['id', 'store_id'])
                ->on('store_branches')->restrictOnDelete();
            $table->foreignId('invited_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('employee_number', 30);
            $table->string('role', 24)->default('employee');
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['store_id', 'invited_user_id']);
            $table->index(['invited_user_id', 'status']);
        });

        Schema::create('booking_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->foreign(['branch_id', 'store_id'])->references(['id', 'store_id'])
                ->on('store_branches')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('kind', 24)->default('staff_slot');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['store_id', 'branch_id', 'active']);
            $table->unique(['id', 'store_id', 'branch_id']);
        });

        Schema::create('appointment_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('booking_resource_id');
            $table->foreign(['branch_id', 'store_id'])->references(['id', 'store_id'])
                ->on('store_branches')->restrictOnDelete();
            $table->foreign(['booking_resource_id', 'store_id', 'branch_id'], 'booking_resource_tenant_fk')
                ->references(['id', 'store_id', 'branch_id'])->on('booking_resources')->restrictOnDelete();
            $table->foreignId('service_request_id')->unique()->constrained('service_requests')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('start_at')->comment('UTC');
            $table->dateTime('end_at')->comment('UTC');
            $table->string('status', 20)->default('confirmed');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['booking_resource_id', 'status', 'start_at', 'end_at'], 'booking_resource_window');
            $table->index(['store_id', 'branch_id', 'start_at']);
        });

        Schema::create('appointment_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_booking_id')->constrained('appointment_bookings')->restrictOnDelete();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('employee_number', 30);
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_audit_logs');
        Schema::dropIfExists('appointment_bookings');
        Schema::dropIfExists('booking_resources');
        Schema::dropIfExists('store_staff_invitations');
        Schema::table('store_staff', function (Blueprint $table): void {
            $table->dropUnique(['store_id', 'employee_number']);
            $table->dropColumn('employee_number');
        });
    }
};
