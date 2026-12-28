<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'android_version',
        'ios_version',
        'android_force_update',
        'ios_force_update',
        'under_maintenance',
        'donation_android_version',
        'donation_ios_version',
        'enable_android_donation',
        'enable_ios_donation',
    ];

    protected function casts(): array
    {
        return [
            'android_force_update' => 'boolean',
            'ios_force_update' => 'boolean',
            'under_maintenance' => 'boolean',
            'enable_android_donation' => 'boolean',
            'enable_ios_donation' => 'boolean',
        ];
    }
}
