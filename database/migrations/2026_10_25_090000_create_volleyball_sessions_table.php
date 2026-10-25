<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('volleyball_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location_name');
            $table->string('location_address', 500)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedTinyInteger('target_capacity')->default(12);
            $table->unsignedTinyInteger('max_capacity')->default(14);
            $table->dateTime('booking_opens_at')->nullable();
            $table->dateTime('booking_closes_at')->nullable();
            $table->dateTime('cancellation_deadline_at');
            $table->enum('status', ['draft', 'published', 'cancelled', 'completed'])->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'status', 'starts_at']);
            $table->index(['group_id', 'starts_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE volleyball_sessions ADD CONSTRAINT volleyball_sessions_valid_capacity CHECK (target_capacity >= 1 AND max_capacity >= target_capacity AND max_capacity <= 14)');
            DB::statement('ALTER TABLE volleyball_sessions ADD CONSTRAINT volleyball_sessions_valid_times CHECK (ends_at > starts_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('volleyball_sessions');
    }
};
