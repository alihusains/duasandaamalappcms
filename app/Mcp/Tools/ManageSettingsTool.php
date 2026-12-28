<?php

namespace App\Mcp\Tools;

use App\Models\Setting;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_settings')]
#[Description('Read or update app settings. Actions: get, update (send only the fields you want to change). Fields: android_version, ios_version, android_force_update, ios_force_update, under_maintenance, donation_android_version, donation_ios_version, enable_android_donation, enable_ios_donation.')]
class ManageSettingsTool extends Tool
{
    private const BOOLEANS = [
        'android_force_update',
        'ios_force_update',
        'under_maintenance',
        'enable_android_donation',
        'enable_ios_donation',
    ];

    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'get');
        $settings = Setting::firstOrCreate(['id' => 1]);

        if ($action === 'get') {
            return Response::structured(['settings' => $this->format($settings)]);
        }

        if ($action !== 'update') {
            return Response::error('Unknown action. Use: get, update.');
        }

        $data = $request->validate([
            'android_version' => ['sometimes', 'string', 'max:20'],
            'ios_version' => ['sometimes', 'string', 'max:20'],
            'donation_android_version' => ['sometimes', 'string', 'max:20'],
            'donation_ios_version' => ['sometimes', 'string', 'max:20'],
            'android_force_update' => ['sometimes', 'boolean'],
            'ios_force_update' => ['sometimes', 'boolean'],
            'under_maintenance' => ['sometimes', 'boolean'],
            'enable_android_donation' => ['sometimes', 'boolean'],
            'enable_ios_donation' => ['sometimes', 'boolean'],
        ]);

        foreach ($data as $key => $value) {
            $settings->{$key} = in_array($key, self::BOOLEANS, true) ? (bool) $value : $value;
        }
        $settings->save();

        return Response::structured(['message' => 'Settings saved.', 'settings' => $this->format($settings)]);
    }

    private function format(Setting $settings): array
    {
        return [
            'android_version' => $settings->android_version,
            'ios_version' => $settings->ios_version,
            'android_force_update' => (bool) $settings->android_force_update,
            'ios_force_update' => (bool) $settings->ios_force_update,
            'under_maintenance' => (bool) $settings->under_maintenance,
            'donation_android_version' => $settings->donation_android_version,
            'donation_ios_version' => $settings->donation_ios_version,
            'enable_android_donation' => (bool) $settings->enable_android_donation,
            'enable_ios_donation' => (bool) $settings->enable_ios_donation,
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['get', 'update'])->description('Action to run.')->required(),
            'android_version' => $schema->string()->description('Latest Android app version.'),
            'ios_version' => $schema->string()->description('Latest iOS app version.'),
            'donation_android_version' => $schema->string()->description('Latest Android donation version.'),
            'donation_ios_version' => $schema->string()->description('Latest iOS donation version.'),
            'android_force_update' => $schema->boolean()->description('Force Android update.'),
            'ios_force_update' => $schema->boolean()->description('Force iOS update.'),
            'under_maintenance' => $schema->boolean()->description('Put app under maintenance.'),
            'enable_android_donation' => $schema->boolean()->description('Enable donation on Android.'),
            'enable_ios_donation' => $schema->boolean()->description('Enable donation on iOS.'),
        ];
    }
}
