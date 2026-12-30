@extends('layouts.admin')

@section('title', 'Majmuo Events & Aamal')

@section('content')
    @include('cms.majmuo._nav')

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-calendar-event me-1"></i> Mirror events</span>
            <span class="badge badge-soft">{{ number_format($stats['events']) }} event(s)</span>

            <form class="ms-auto d-flex flex-wrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.majmuo.events') }}">
                <select class="form-select form-select-sm" name="month" style="width:auto;">
                    <option value="0">All months</option>
                    @foreach (\App\Services\CmsService::HIJRI_MONTHS as $num => $name)
                        <option value="{{ $num }}" {{ $month === (int) $num ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
                <input class="form-control form-control-sm" type="search" name="search" value="{{ $search }}" placeholder="Search title, description, type...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($month > 0 || $search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.events') }}">Clear</a>
                @endif
            </form>
        </div>

        <div class="card-body border-bottom d-flex flex-wrap align-items-center gap-2">
            <form method="POST" action="{{ route('admin.cms.majmuo.events.sync') }}" class="d-flex align-items-center gap-2">
                @csrf
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="eventsPageDry">
                    <label class="form-check-label small" for="eventsPageDry">Dry run</label>
                </div>
                <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-calendar-plus me-1"></i> Sync events from majmuo.com</button>
            </form>
            <form method="POST" action="{{ route('admin.cms.majmuo.events.aamal') }}">
                @csrf
                <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-link-45deg me-1"></i> Rebuild event → aamal list</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>ev_id</th>
                    <th>Hijri date</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Description</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td class="text-muted">#{{ $event->ev_id }}</td>
                        <td class="text-nowrap">
                            <span class="fw-semibold">{{ (int) $event->ev_day }} {{ \App\Services\CmsService::HIJRI_MONTHS[(int) $event->ev_month] ?? ('Month '.$event->ev_month) }}</span>
                            <div class="small text-muted">{{ $event->ev_day }}-{{ $event->ev_month }}</div>
                        </td>
                        <td class="fw-semibold">{{ $event->ev_title ?: '—' }}</td>
                        <td><span class="badge badge-soft">{{ $event->ev_type ?: '—' }}</span></td>
                        <td class="small text-muted">{{ \Illuminate\Support\Str::limit(strip_tags((string) $event->ev_desc), 140) ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No mirror events yet. Run an events sync.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())
            <div class="card-body border-top">{{ $events->links() }}</div>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-link-45deg me-1"></i> Event → aamal links (Todays Dua priority)</span>
            <span class="badge badge-soft">{{ number_format($stats['event_aamals']) }} row(s)</span>
            <span class="small text-muted ms-auto">day (priority 1) → month (2) → global (3)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>Event</th>
                    <th>Date</th>
                    <th>Scope</th>
                    <th>Line</th>
                    <th>Dua</th>
                    <th>Local category</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($aamals as $aamal)
                    <tr>
                        <td>
                            <span class="fw-semibold">{{ $aamal->scope === 'weekday' ? '—' : '#'.$aamal->ev_id }}</span>
                            <div class="small text-muted">{{ $aamal->ev_title ?: '—' }}</div>
                        </td>
                        <td class="text-nowrap">
                            @if ($aamal->scope === 'weekday')
                                {{ $aamal->date_key }}
                            @else
                                {{ (int) $aamal->event_day }} {{ \App\Services\CmsService::HIJRI_MONTHS[(int) $aamal->event_month] ?? ('Month '.$aamal->event_month) }}
                            @endif
                            <div class="small text-muted"><code>{{ $aamal->date_key }}</code></div>
                        </td>
                        <td>
                            <span class="badge {{ $aamal->scope === 'day' ? 'text-bg-success' : ($aamal->scope === 'month' ? 'text-bg-primary' : ($aamal->scope === 'weekday' ? 'text-bg-warning' : 'text-bg-secondary')) }}">
                                {{ $aamal->scope }} (p{{ $aamal->priority }})
                            </span>
                        </td>
                        <td class="text-muted">{{ $aamal->lineno }}</td>
                        <td>
                            <a href="{{ route('admin.cms.majmuo.duas.show', $aamal->dua_id) }}" class="text-decoration-none">
                                {{ $aamal->dua_name_guj ?: ($aamal->dua_name ?: 'Dua') }}
                                <span class="small text-muted">#{{ $aamal->dua_id }}</span>
                            </a>
                        </td>
                        <td>
                            @if ($aamal->local_category_id)
                                <a href="{{ route('admin.cms.categories.show', $aamal->local_category_id) }}" class="text-decoration-none">
                                    {{ $categoryLabels[(int) $aamal->local_category_id] ?? ('Category #'.$aamal->local_category_id) }}
                                </a>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No event-aamal links yet. Sync events and map duas, then rebuild.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($aamals->hasPages())
            <div class="card-body border-top">{{ $aamals->links() }}</div>
        @endif
    </div>
@endsection
