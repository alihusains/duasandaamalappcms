@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon"><i class="bi bi-people"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['users']) }}</div>
                    <div class="stat-label">Users ({{ $stats['active_users'] }} active)</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#fff3e6;color:#e08a2b;"><i class="bi bi-bell"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['notifications']) }}</div>
                    <div class="stat-label">Notifications sent</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#e9f8f0;color:#1c9b5e;"><i class="bi bi-diagram-3"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['categories']) }}</div>
                    <div class="stat-label">Categories</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#f3ecff;color:#7a4bd6;"><i class="bi bi-journal-text"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['items']) }}</div>
                    <div class="stat-label">Dua / Item rows</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#e8f6fb;color:#1c88b3;"><i class="bi bi-calendar-event"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['events']) }}</div>
                    <div class="stat-label">Events</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#fdecec;color:#c74b4b;"><i class="bi bi-translate"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['languages']) }}</div>
                    <div class="stat-label">Languages</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#eef0f5;color:#4a5a73;"><i class="bi bi-book"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['quran_ayat']) }}</div>
                    <div class="stat-label">Quran Ayat</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#eaf1ff;color:#2f6fde;"><i class="bi bi-lightning-charge"></i></div>
                <div>
                    <div class="stat-value">CMS</div>
                    <div class="stat-label"><a href="{{ route('admin.cms.categories.index') }}" class="text-decoration-none">Open DNA CMS</a></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-bell me-1"></i> Recent Notifications</span>
                    <a href="{{ route('admin.notifications.index') }}" class="btn btn-sm btn-outline-primary">Manage</a>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                        <tr>
                            <th>Title</th>
                            <th>Text</th>
                            <th>Receivers</th>
                            <th>Sent</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($recentNotifications as $notification)
                            <tr>
                                <td class="fw-semibold">{{ $notification->title }}</td>
                                <td class="text-muted">{{ \Illuminate\Support\Str::limit($notification->text, 60) }}</td>
                                <td><span class="badge badge-soft">{{ $notification->receivers_count }}</span></td>
                                <td class="text-muted small">{{ $notification->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No notifications yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <span><i class="bi bi-clock-history me-1"></i> Recent CMS Activity</span>
                    <a href="{{ route('admin.cms.history.index') }}" class="btn btn-sm btn-outline-primary">History</a>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($recentHistory as $entry)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <span class="fw-semibold">{{ $entry->summary }}</span>
                                    <span class="badge badge-soft">{{ $entry->action }}</span>
                                </div>
                                <div class="small text-muted">
                                    {{ $entry->user_name }} &middot; {{ $entry->table_name }} &middot; {{ $entry->created_at?->diffForHumans() }}
                                </div>
                            </li>
                        @empty
                            <li class="list-group-item text-center text-muted py-3">No CMS activity yet.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><i class="bi bi-people me-1"></i> Latest Users</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                <tr><th>Name</th><th>Email</th><th>Phone</th><th>Status</th><th>Joined</th></tr>
                </thead>
                <tbody>
                @forelse ($recentUsers as $user)
                    <tr>
                        <td class="fw-semibold">{{ $user->name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->phone_number ?? '—' }}</td>
                        <td>
                            <span class="badge {{ (int) $user->status === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $user->status === 1 ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-muted small">{{ $user->created_at?->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-3">No users yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
