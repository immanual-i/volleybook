<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('generation_owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location_name');
            $table->string('location_address', 500)->nullable();
            $table->string('timezone', 64);
            $table->unsignedTinyInteger('weekday');
            $table->time('local_start_time');
            $table->unsignedSmallInteger('duration_minutes')->default(120);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedTinyInteger('target_capacity')->default(12);
            $table->unsignedTinyInteger('max_capacity')->default(14);
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_generated_at')->nullable();
            $table->json('generation_report')->nullable();
            $table->timestamps();
            $table->unique(['id', 'group_id'], 'series_id_group_unique');
            $table->index(['group_id', 'is_active']);
        });
        Schema::table('volleyball_sessions', function (Blueprint $table) {
            $table->foreignId('session_series_id')->nullable()->constrained('session_series')->restrictOnDelete();
            $table->date('occurrence_week')->nullable();
            $table->unique(['session_series_id', 'occurrence_week'], 'session_series_week_unique');
            $table->foreign(['session_series_id', 'group_id'], 'session_series_group_foreign')->references(['id', 'group_id'])->on('session_series')->restrictOnDelete();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE session_series ADD CONSTRAINT series_valid_rules CHECK (weekday BETWEEN 1 AND 7 AND duration_minutes BETWEEN 15 AND 1440 AND target_capacity >= 1 AND target_capacity <= max_capacity AND max_capacity <= 14 AND (ends_on IS NULL OR ends_on >= starts_on))');
            DB::statement('ALTER TABLE volleyball_sessions ADD CONSTRAINT session_series_identity CHECK ((session_series_id IS NULL) = (occurrence_week IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE volleyball_sessions DROP CHECK session_series_identity');
        }
        Schema::table('volleyball_sessions', function (Blueprint $table) {
            $table->dropForeign('session_series_group_foreign');
            $table->dropForeign(['session_series_id']);
            $table->dropUnique('session_series_week_unique');
            $table->dropColumn(['session_series_id', 'occurrence_week']);
        });
        Schema::dropIfExists('session_series');
    }
};
