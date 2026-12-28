<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            // Application settings
            $table->string('android_version')->default('1.0.0');
            $table->string('ios_version')->default('1.0');
            $table->boolean('android_force_update')->default(false);
            $table->boolean('ios_force_update')->default(false);
            $table->boolean('under_maintenance')->default(false);

            // Donation settings
            $table->string('donation_android_version')->default('1.0.0');
            $table->string('donation_ios_version')->default('1.0');
            $table->boolean('enable_android_donation')->default(true);
            $table->boolean('enable_ios_donation')->default(true);

            // Module settings
            $table->boolean('enable_mawkib_module')->default(true);
            $table->boolean('enable_live_program_module')->default(true);
            $table->boolean('enable_location_tracking_module')->default(true);
            $table->boolean('enable_nearby_facilities_module')->default(true);
            $table->boolean('enable_assistance_module')->default(true);
            $table->boolean('enable_new_volunteer_registration')->default(true);
            $table->boolean('enable_guidelines_module')->default(true);

            // Volunteer settings
            $table->string('day_start_time')->nullable();
            $table->string('day_end_time')->nullable();
            $table->string('night_start_time')->nullable();
            $table->string('night_end_time')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
