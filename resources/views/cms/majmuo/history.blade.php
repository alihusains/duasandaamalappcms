@extends('layouts.admin')

@section('title', 'Majmuo History')

@section('content')
    @include('cms.majmuo._nav')

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-clock-history me-1"></i> Pending change history</span>
            <span class="badge badge-soft">{{ $changes->total() }} row(s)</span>

            <form class="ms-auto d-flex flex-wrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.majmuo.history') }}">
                <select class="form-select form-select-sm" name="status" style="width:auto;">
                    @foreach (['all' => 'All statuses', 'pending' => 'Pending', 'applied' => 'Applied', 'rejected' => 'Rejected'] as $value => $label)
                        <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <select class="form-select form-select-sm" name="type" style="width:auto;">
                    <option value="">All types</option>
                    @foreach (\App\Services\MajmuoService::PENDING_TYPES as $option)
                        <option value="{{ $option }}" {{ $type === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($status !== 'all' || $type !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.history') }}">Clear</a>
                @endif
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Status</th>
                    <th>Type</th>
                    <th>Dua</th>
                    <th>Category</th>
                    <th>Row / cont</th>
                    <th>Batch</th>
                    <th>Created</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($changes as $change)
                    @php
                        $meta = json_decode((string) ($change->meta ?? '{}'), true);
                        if (! is_array($meta)) { $meta = []; }
                        $duaName = $change->dua_name_guj ?: ($meta['dua_name_guj'] ?? ($change->dua_name ?: ($meta['dua_name'] ?? '')));
                        $metaSummary = [];
                        if (isset($meta['dua_name_guj']) && $meta['dua_name_guj'] !== '') { $metaSummary[] = 'gu: '.$meta['dua_name_guj']; }
                        if (isset($meta['dua_name']) && $meta['dua_name'] !== '') { $metaSummary[] = 'en: '.$meta['dua_name']; }
                        if (isset($meta['lines'])) { $metaSummary[] = 'lines: '.$meta['lines']; }
                        if (isset($meta['suggested_category_id'])) { $metaSummary[] = 'suggested cat: '.$meta['suggested_category_id']; }
                    @endphp
                    <tr>
                        <td class="text-muted">#{{ $change->id }}</td>
                        <td>
                            <span class="badge {{ $change->status === 'pending' ? 'text-bg-warning' : ($change->status === 'applied' ? 'text-bg-success' : 'text-bg-secondary') }}">
                                {{ $change->status }}
                            </span>
                        </td>
                        <td><span class="badge badge-soft">{{ $change->change_type }}</span></td>
                        <td>
                            @if ($change->dua_id)
                                <a href="{{ route('admin.cms.majmuo.duas.show', $change->dua_id) }}" class="text-decoration-none">
                                    {{ $duaName ?: 'Dua' }} <span class="small text-muted">#{{ $change->dua_id }}</span>
                                </a>
                            @else
                                —
                            @endif
                            @if ($metaSummary !== [])
                                <div class="small text-muted">{{ implode(' · ', $metaSummary) }}</div>
                            @endif
                        </td>
                        <td class="small">
                            @if ($change->category_id)
                                <a href="{{ route('admin.cms.categories.show', $change->category_id) }}">
                                    {{ $categoryLabels[(int) $change->category_id] ?? ('Category #'.$change->category_id) }}
                                </a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="small text-muted">
                            @if ($change->current_row_id) row #{{ $change->current_row_id }} @endif
                            @if ($change->cont_id) · cont {{ $change->cont_id }} @endif
                            @if (! $change->current_row_id && ! $change->cont_id) — @endif
                        </td>
                        <td class="small text-muted">{{ $change->batch_id ?: '—' }}</td>
                        <td class="small text-muted text-nowrap">{{ $change->created_at }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No pending change history yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($changes->hasPages())
            <div class="card-body border-top">{{ $changes->links() }}</div>
        @endif
    </div>

    <div class="card">
        <div class="card-header"><i class="bi bi-activity me-1"></i> Sync &amp; apply activity log</div>
        <div class="list-group list-group-flush">
            @forelse ($activity as $entry)
                <div class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span class="fw-semibold">{{ $entry->summary }}</span>
                        <span class="badge badge-soft">{{ $entry->action }}</span>
                    </div>
                    <div class="small text-muted">{{ $entry->user_name }} · {{ $entry->created_at?->format('d M Y H:i:s') }}</div>
                    @if ($entry->details)
                        <details class="small text-muted mt-1">
                            <summary style="cursor:pointer;">Details</summary>
                            <pre class="mb-0 mt-1 p-2 bg-light rounded" style="white-space:pre-wrap;font-size:11px;">{{ json_encode($entry->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        </details>
                    @endif
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-3">No Majmuo activity yet.</div>
            @endforelse
        </div>
    </div>
@endsection
