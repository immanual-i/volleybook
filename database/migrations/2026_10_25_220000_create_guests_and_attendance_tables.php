<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'name']);
        });
        Schema::create('session_participant_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volleyball_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('guest_player_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['approved', 'cancelled'])->default('approved');
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['volleyball_session_id', 'guest_player_id'], 'spg_session_guest_unique');
            $table->index(['volleyball_session_id', 'status'], 'spg_session_status_index');
        });
        Schema::create('guest_participation_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participation_id')->constrained('session_participant_guests')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->text('reason')->nullable();
            $table->boolean('overflow_authorized')->default(false);
            $table->boolean('waitlist_override')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['participation_id', 'created_at'], 'gpa_participation_created_index');
        });
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('volleyball_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('guest_player_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('status', ['present', 'absent']);
            $table->foreignId('marked_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('marked_at');
            $table->timestamps();
            $table->unique(['volleyball_session_id', 'user_id'], 'attendance_session_user_unique');
            $table->unique(['volleyball_session_id', 'guest_player_id'], 'attendance_session_guest_unique');
            $table->foreign(['volleyball_session_id', 'user_id'], 'attendance_booking_foreign')
                ->references(['volleyball_session_id', 'user_id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['volleyball_session_id', 'guest_player_id'], 'attendance_guest_participation_foreign')
                ->references(['volleyball_session_id', 'guest_player_id'])->on('session_participant_guests')->restrictOnDelete();
            $table->index(['volleyball_session_id', 'status']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE attendances ADD CONSTRAINT attendance_exactly_one_identity CHECK ((user_id IS NULL) <> (guest_player_id IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('guest_participation_activities');
        Schema::dropIfExists('session_participant_guests');
        Schema::dropIfExists('guest_players');
    }
};
