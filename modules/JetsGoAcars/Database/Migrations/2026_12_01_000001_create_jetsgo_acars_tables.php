<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('jgo_acars_rules')) {
            Schema::create('jgo_acars_rules', function (Blueprint $table) {
                $table->id();
                $table->string('rule_key', 64)->unique();
                $table->string('name', 120);
                $table->boolean('enabled')->default(true);
                $table->json('phases');
                $table->json('condition');
                $table->unsignedInteger('min_duration_sec')->default(0);
                $table->unsignedInteger('cooldown_sec')->default(0);
                $table->string('severity', 16)->default('warning'); // info|warning|penalty|reject
                $table->integer('points')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('jgo_acars_pilot_scenery')) {
            Schema::create('jgo_acars_pilot_scenery', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('simulator', 32);
                $table->string('icao', 8)->index();
                $table->string('tier', 16)->default('addon'); // addon|official
                $table->timestamps();

                $table->unique(['user_id', 'simulator', 'icao'], 'jgo_acars_scenery_unique');
            });
        }

        if (!Schema::hasTable('jgo_acars_pilot_scenery_scans')) {
            Schema::create('jgo_acars_pilot_scenery_scans', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('simulator', 32);
                $table->string('scan_hash', 128);
                $table->unsignedInteger('airport_count')->default(0);
                $table->timestamp('scanned_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'simulator'], 'jgo_acars_scenery_scan_unique');
            });
        }

        if (!Schema::hasTable('jgo_acars_flight_telemetry')) {
            Schema::create('jgo_acars_flight_telemetry', function (Blueprint $table) {
                $table->id();
                $table->string('pirep_id', 36)->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('rules_version', 64)->nullable();
                $table->integer('score')->default(100);
                $table->json('oooi')->nullable();
                $table->json('departure_metrics')->nullable();
                $table->json('landing_metrics')->nullable();
                $table->json('rule_events')->nullable();
                $table->string('trace_path', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('jgo_acars_discord_state')) {
            Schema::create('jgo_acars_discord_state', function (Blueprint $table) {
                $table->id();
                $table->string('channel_id', 64)->unique();
                $table->string('mode', 24)->default('live_board');
                $table->string('message_id', 64)->nullable();
                $table->string('payload_hash', 128)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jgo_acars_discord_state');
        Schema::dropIfExists('jgo_acars_flight_telemetry');
        Schema::dropIfExists('jgo_acars_pilot_scenery_scans');
        Schema::dropIfExists('jgo_acars_pilot_scenery');
        Schema::dropIfExists('jgo_acars_rules');
    }
};
