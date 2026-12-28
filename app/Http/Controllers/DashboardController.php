<?php

namespace App\Http\Controllers;

use App\Models\CmsHistory;
use App\Models\CustomNotification;
use App\Models\User;
use App\Services\CmsService;

class DashboardController extends Controller
{
    public function index()
    {
        $db = CmsService::db();

        $stats = [
            'users' => User::count(),
            'active_users' => User::where('status', 1)->count(),
            'notifications' => CustomNotification::count(),
            'categories' => (int) $db->table('categories')->count(),
            'items' => (int) $db->table('items')->count(),
            'events' => (int) $db->table('events')->count(),
            'languages' => (int) $db->table('languages')->count(),
            'quran_ayat' => (int) $db->table('quran')->count(),
        ];

        $recentNotifications = CustomNotification::withCount('receivers')->latest()->limit(5)->get();
        $recentHistory = CmsHistory::latest('id')->limit(8)->get();
        $recentUsers = User::latest('id')->limit(5)->get();

        return view('dashboard', compact('stats', 'recentNotifications', 'recentHistory', 'recentUsers'));
    }
}
