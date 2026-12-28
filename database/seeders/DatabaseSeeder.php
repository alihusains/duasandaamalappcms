<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Default admin account.
        User::updateOrCreate(
            ['email' => 'shiaessentials@gmail.com'],
            [
                'name' => 'Admin',
                'phone_number' => null,
                'password' => 'Duas&aamal@110',
                'status' => 1,
                'role' => 'admin',
            ]
        );

        // Default app settings row.
        Setting::firstOrCreate(['id' => 1], [
            'android_version' => '1.15.0',
            'ios_version' => '1.14',
            'android_force_update' => false,
            'ios_force_update' => false,
            'under_maintenance' => false,
            'donation_android_version' => '1.15.0',
            'donation_ios_version' => '1.13',
            'enable_android_donation' => true,
            'enable_ios_donation' => true,
        ]);
    }
}
