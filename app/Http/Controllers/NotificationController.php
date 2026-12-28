<?php

namespace App\Http\Controllers;

use App\Models\CustomNotification;
use App\Models\NotificationReceiver;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = CustomNotification::withCount('receivers')
            ->latest('id')
            ->paginate(15);

        $users = User::where('status', 1)->orderBy('name')->get(['id', 'name', 'email']);

        return view('notifications.index', compact('notifications', 'users'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'text' => ['required', 'string', 'max:255'],
            'send_to' => ['required', 'in:all,selected'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $recipientIds = [];
        if ($data['send_to'] === 'all') {
            $recipientIds = User::where('status', 1)->pluck('id')->all();
        } else {
            $recipientIds = array_values(array_unique($data['recipient_ids'] ?? []));
        }

        if (count($recipientIds) === 0) {
            return back()->withInput()->with('error', 'Select at least one recipient.');
        }

        DB::transaction(function () use ($data, $recipientIds, $request) {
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
        });

        return redirect()->route('admin.notifications.index')
            ->with('success', 'Notification sent to '.count($recipientIds).' user(s).');
    }

    public function destroy(CustomNotification $notification)
    {
        $notification->delete();

        return redirect()->route('admin.notifications.index')
            ->with('success', 'Notification deleted successfully.');
    }

    public function receivers(CustomNotification $notification)
    {
        $receivers = NotificationReceiver::with('user:id,name')
            ->where('notification_id', $notification->id)
            ->get()
            ->map(fn ($row) => ['name' => $row->user->name ?? 'Deleted user']);

        return response()->json([
            'status' => true,
            'notification' => [
                'id' => $notification->id,
                'title' => $notification->title,
                'receivers' => $receivers,
            ],
        ]);
    }
}
