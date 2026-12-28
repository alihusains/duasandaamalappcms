<?php

namespace App\Mcp\Tools;

use App\Models\CmsHistory;
use App\Models\CustomNotification;
use App\Models\User;
use App\Services\CmsService;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('dashboard_summary')]
#[Description('Get admin dashboard counts (users, notifications, categories, items, events, languages, Quran ayat) and recent activity.')]
class DashboardSummaryTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $db = CmsService::db();

        return Response::structured([
            'stats' => [
                'users' => User::count(),
                'active_users' => User::where('status', 1)->count(),
                'notifications' => CustomNotification::count(),
                'categories' => (int) $db->table('categories')->count(),
                'items' => (int) $db->table('items')->count(),
                'events' => (int) $db->table('events')->count(),
                'languages' => (int) $db->table('languages')->count(),
                'quran_ayat' => (int) $db->table('quran')->count(),
            ],
            'recent_notifications' => CustomNotification::withCount('receivers')
                ->latest('id')->limit(5)->get()
                ->map(fn ($n) => [
                    'id' => $n->id,
                    'title' => $n->title,
                    'text' => $n->text,
                    'receivers_count' => $n->receivers_count,
                    'created_at' => (string) $n->created_at,
                ])->all(),
            'recent_history' => CmsHistory::latest('id')->limit(8)->get()
                ->map(fn ($h) => [
                    'id' => $h->id,
                    'action' => $h->action,
                    'table_name' => $h->table_name,
                    'record_id' => $h->record_id,
                    'summary' => $h->summary,
                    'user_name' => $h->user_name,
                    'created_at' => (string) $h->created_at,
                ])->all(),
            'recent_users' => User::latest('id')->limit(5)->get(['id', 'name', 'email', 'status', 'role', 'created_at'])
                ->map(fn ($u) => $u->toArray())->all(),
        ]);
    }
}
