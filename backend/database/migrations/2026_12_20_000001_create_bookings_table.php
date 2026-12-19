<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings that departments send. A pencil booking holds its slot until the
 * EMD answers; an approved one becomes a normal event. The rest stay as a
 * record of who asked, who waited, and who backed out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('venue_id')->constrained('venues')->restrictOnDelete();
            $table->string('venue_details')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('event_date');
            $table->date('end_date')->nullable();
            $table->time('event_time');
            $table->time('end_time');
            $table->enum('status', ['pencil', 'waitlisted', 'approved', 'declined', 'cancelled', 'expired'])->default('pencil');
            $table->string('reason')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            // The event it became.
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            // For a requested change: the approved event that would move.
            $table->foreignId('changes_event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['venue_id', 'status']);
            $table->index(['status', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
