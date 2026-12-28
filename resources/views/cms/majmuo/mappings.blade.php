@extends('layouts.admin')

@section('title', 'Majmuo Mappings')

@section('content')
    @include('cms.majmuo._nav')

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-diagram-2 me-1"></i> Dua mappings</span>
            <span class="badge badge-soft">{{ number_format($stats['mirror_duas']) }} mirror dua(s)</span>
            <span class="badge badge-soft">{{ number_format($stats['mapped']) }} mapped</span>

            <form class="ms-auto d-flex flex-wrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.majmuo.mappings') }}">
                <select class="form-select form-select-sm" name="status" style="width:auto;">
                    <option value="">All statuses</option>
                    @foreach (\App\Services\MajmuoService::MAP_STATUSES as $option)
                        <option value="{{ $option }}" {{ $status === $option ? 'selected' : '' }}>{{ str_replace('_', ' ', $option) }}</option>
                    @endforeach
                </select>
                <input class="form-control form-control-sm" type="search" name="search" value="{{ $search }}" placeholder="Search dua name or id...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($status !== '' || $search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.mappings') }}">Clear</a>
                @endif
            </form>

            <form method="POST" action="{{ route('admin.cms.majmuo.map') }}">
                @csrf
                <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-magic me-1"></i> Auto-map content</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>Dua</th>
                    <th>Majmuo names</th>
                    <th>Status</th>
                    <th>Local category</th>
                    <th>Score</th>
                    <th>Lines</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    @php
                        $mapStatus = $row->map_status ?: 'unmapped';
                        $statusClass = match ($mapStatus) {
                            'matched', 'manual' => 'text-bg-success',
                            'partial' => 'text-bg-warning',
                            'unmatched' => 'text-bg-secondary',
                            'no_content' => 'text-bg-light border',
                            default => 'text-bg-light border',
                        };
                        $catMode = $row->local_category_id ? ($contentModes[(int) $row->local_category_id] ?? null) : null;
                    @endphp
                    <tr>
                        <td class="text-muted">
                            <a href="{{ route('admin.cms.majmuo.duas.show', $row->dua_id) }}" class="fw-semibold text-decoration-none">#{{ $row->dua_id }}</a>
                            @if ($row->cat_id)
                                <div class="small text-muted">cat {{ $row->cat_id }} · sr {{ $row->sr_no }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold lang-gu">{{ $row->dua_name_guj ?: '—' }}</div>
                            <div class="small text-muted">{{ $row->dua_name ?: '—' }}</div>
                            @if ($row->dua_dates || $row->dua_days)
                                <div class="small text-muted">Dates: {{ $row->dua_dates ?: '—' }} · Days: {{ $row->dua_days ?: '—' }}</div>
                            @endif
                        </td>
                        <td><span class="badge {{ $statusClass }}">{{ str_replace('_', ' ', $mapStatus) }}</span></td>
                        <td>
                            @if ($row->local_category_id)
                                <a href="{{ route('admin.cms.categories.show', $row->local_category_id) }}" class="text-decoration-none">
                                    {{ $categoryLabels[(int) $row->local_category_id] ?? ('Category #'.$row->local_category_id) }}
                                </a>
                                @if ($catMode)
                                    <div class="mt-1">
                                        <span class="badge {{ $catMode === 'line' ? 'text-bg-info' : ($catMode === 'blob' ? 'text-bg-light border' : 'text-bg-light border') }}">
                                            {{ $catMode === 'line' ? 'line-by-line' : ($catMode === 'blob' ? 'legacy blob (protected)' : 'empty category') }}
                                        </span>
                                    </div>
                                @endif
                                @if ($row->local_title)
                                    <div class="small text-muted">{{ $row->local_title }}</div>
                                @endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($row->score !== null)
                                <span class="badge badge-soft">{{ number_format((float) $row->score, 3) }}</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small text-muted">
                            @if ($row->matchable_lines !== null)
                                {{ (int) $row->matched_lines }} / {{ (int) $row->matchable_lines }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.cms.majmuo.duas.show', $row->dua_id) }}">
                                <i class="bi bi-pencil-square"></i> Inspect / map
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            No mirror duas yet. Run a sync first.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())
            <div class="card-body border-top">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
