<?php

namespace App\Mcp\Tools;

use App\Models\CustomNotification;
use App\Models\NotificationReceiver;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('manage_notifications')]
#[Description('Manage custom notifications. Actions: list (limit), send (title, text, send_to = all or selected, recipient_ids), delete (notification_id), receivers (notification_id).')]
class ManageNotificationsTool extends Tool
{
    public function handle(Request $request): Response|ResponseFactory
    {
        $action = (string) $request->get('action', 'list');

        return match ($action) {
            'list' => $this->listNotifications($request),
            'send' => $this->sendNotification($request),
            'delete' => $this->deleteNotification($request),
            'receivers' => $this->receivers($request),
            default => Response::error('Unknown action. Use: list, send, delete, receivers.'),
        };
    }

    private function listNotifications(Request $request): ResponseFactory
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $limit = (int) ($data['limit'] ?? 50);

        $notifications = CustomNotification::withCount('receivers')
            ->latest('id')->limit($limit)->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'text' => $n->text,
                'created_by' => $n->created_by,
                'receivers_count' => $n->receivers_count,
                'created_at' => (string) $n->created_at,
            ])->all();

        return Response::structured(['notifications' => $notifications, 'count' => count($notifications)]);
    }

    private function sendNotification(Request $request): Response|ResponseFactory
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:255'],
            'send_to' => ['required', 'in:all,selected'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer', 'exists:users,id'],
        ]);

        if ($data['send_to'] === 'all') {
            $recipientIds = User::where('status', 1)->pluck('id')->all();
        } else {
            $recipientIds = array_values(array_unique($data['recipient_ids'] ?? []));
        }

        if (count($recipientIds) === 0) {
            return Response::error('No recipients. Select at least one user or use send_to = all with active users.');
        }

        $notification = DB::transaction(function () use ($data, $recipientIds, $request) {
            $notification = CustomNotification::create([
                'title' => $data['title'],
                'text' => $data['text'],
                'created_by' => $request->user()->id,
            ]);

            $now = now();
            $rows = [];
            foreach ($recipientIds as $userId) {
                $rows[] = [
                    'notification_id' => $notification->id,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            NotificationReceiver::insert($rows);

            return $notification;
        });

        return Response::structured([
            'message' => 'Notification sent to '.count($recipientIds).' user(s).',
            'notification_id' => $notification->id,
            'recipients_count' => count($recipientIds),
        ]);
    }

    private function deleteNotification(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['notification_id' => ['required', 'integer']]);
        $notification = CustomNotification::find($data['notification_id']);
        if (! $notification) {
            return Response::error('Notification not found.');
        }

        NotificationReceiver::where('notification_id', $notification->id)->delete();
        $notification->delete();

        return Response::structured(['message' => 'Notification deleted.', 'notification_id' => (int) $data['notification_id']]);
    }

    private function receivers(Request $request): Response|ResponseFactory
    {
        $data = $request->validate(['notification_id' => ['required', 'integer']]);
        $notification = CustomNotification::find($data['notification_id']);
        if (! $notification) {
            return Response::error('Notification not found.');
        }

        $receivers = NotificationReceiver::with('user:id,name,email')
            ->where('notification_id', $notification->id)
            ->get()
            ->map(fn ($row) => [
                'user_id' => $row->user_id,
                'name' => $row->user->name ?? null,
                'email' => $row->user->email ?? null,
            ])->all();

        return Response::structured([
            'notification' => ['id' => $notification->id, 'title' => $notification->title, 'text' => $notification->text],
            'receivers' => $receivers,
            'count' => count($receivers),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['list', 'send', 'delete', 'receivers'])->description('Action to run.')->required(),
            'notification_id' => $schema->integer()->description('Notification id for delete or receivers.'),
            'title' => $schema->string()->description('Notification title (max 100 chars). Required for send.'),
            'text' => $schema->string()->description('Notification text (max 255 chars). Required for send.'),
            'send_to' => $schema->string()->enum(['all', 'selected'])->description('Send to all active users or selected users. Required for send.'),
            'recipient_ids' => $schema->array()->items($schema->integer())->description('User ids when send_to = selected.'),
            'limit' => $schema->integer()->description('Max rows for list, default 50.'),
        ];
    }
}
