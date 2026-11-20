<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', fn (Blueprint $table) => $table->string('membership_number', 24)->nullable()->unique());
    }
    public function down(): void {
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['membership_number']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('membership_number'));
    }
};
