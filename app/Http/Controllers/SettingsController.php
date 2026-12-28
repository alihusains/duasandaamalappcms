<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    private function current(): Setting
    {
        return Setting::firstOrCreate(['id' => 1]);
    }

    public function edit()
    {
        $settings = $this->current();

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'android_version' => ['required', 'string', 'max:20'],
            'ios_version' => ['required', 'string', 'max:20'],
            'donation_android_version' => ['required', 'string', 'max:20'],
            'donation_ios_version' => ['required', 'string', 'max:20'],
        ]);

        $booleans = [
            'android_force_update',
            'ios_force_update',
            'under_maintenance',
            'enable_android_donation',
            'enable_ios_donation',
        ];

        $settings = $this->current();
        $settings->fill($data);

        foreach ($booleans as $field) {
            $settings->{$field} = $request->boolean($field);
        }

        $settings->save();

        return redirect()->route('admin.settings.edit')
            ->with('success', 'Settings saved successfully.');
    }
}
