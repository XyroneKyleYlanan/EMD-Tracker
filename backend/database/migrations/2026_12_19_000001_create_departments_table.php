<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The university's departments, as a managed list like venues, and accounts
 * for them. An event's typed department stays for outside organizers and for
 * older events that aren't linked to the list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('short_name', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'officer', 'staff', 'department'])->default('staff')->change();
            $table->foreignId('department_id')->nullable()->after('role')->constrained('departments')->nullOnDelete();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('department')->constrained('departments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Without the role there's nothing these accounts may open.
        DB::table('users')->where('role', 'department')->update(['role' => 'staff', 'is_active' => false]);

        Schema::table('events', fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->enum('role', ['admin', 'officer', 'staff'])->default('staff')->change();
        });
        Schema::dropIfExists('departments');
    }
};
