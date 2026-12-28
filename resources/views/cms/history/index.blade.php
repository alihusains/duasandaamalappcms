@extends('layouts.admin')

@section('title', 'CMS History')

@section('content')
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-clock-history me-1"></i> CMS History</span>
            <span class="badge badge-soft">{{ $histories->total() }} total</span>
            <form class="ms-auto d-flex gap-2" method="GET" action="{{ route('admin.cms.history.index') }}">
                <input class="form-control form-control-sm" type="search" name="search" value="{{ $search }}" placeholder="Search summary, user, table...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Search</button>
                @if ($search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.history.index') }}">Clear</a>
                @endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>When</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Table</th>
                    <th>Record</th>
                    <th>Summary</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($histories as $entry)
                    <tr>
                        <td class="text-muted small text-nowrap">{{ $entry->created_at?->format('d M Y H:i:s') }}</td>
                        <td>{{ $entry->user_name }}</td>
                        <td><span class="badge badge-soft">{{ $entry->action }}</span></td>
                        <td>{{ $entry->table_name }}</td>
                        <td class="text-muted">{{ $entry->record_id ?: '—' }}</td>
                        <td>
                            {{ $entry->summary }}
                            @if ($entry->details)
                                <details class="small text-muted mt-1">
                                    <summary style="cursor:pointer;">Details</summary>
                                    <pre class="mb-0 mt-1 p-2 bg-light rounded" style="white-space:pre-wrap;font-size:11px;">{{ json_encode($entry->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No history entries yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($histories->hasPages())
            <div class="card-body border-top">{{ $histories->links() }}</div>
        @endif
    </div>
@endsection
