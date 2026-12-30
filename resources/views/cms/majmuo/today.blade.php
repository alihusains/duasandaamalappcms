@extends('layouts.admin')

@section('title', "Today's Aamal")

@section('content')
    @include('cms.majmuo._nav')

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-stars me-1"></i> Today / Recommended</span>
            <span class="badge badge-soft">{{ number_format($rows->count()) }} result(s)</span>

            <form class="ms-auto d-flex flex-wrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.majmuo.today') }}">
                <label class="small text-muted mb-0" for="todayDate">Gregorian date</label>
                <input id="todayDate" class="form-control form-control-sm" type="date" name="date" value="{{ $gregorianDate }}" style="width:auto;">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Show</button>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.today') }}">Today</a>
            </form>
        </div>

        <div class="card-body border-bottom">
            <div class="row g-2 small">
                <div class="col-md-4">
                    <div class="text-muted">Gregorian</div>
                    <div class="fw-semibold">{{ \Carbon\Carbon::parse($gregorianDate)->format('l, d M Y') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted">Hijri (Islamic-civil)</div>
                    <div class="fw-semibold">{{ $hijriDay }} {{ $hijriMonthName }} {{ $hijriYear }} AH</div>
                    <div class="text-muted">{{ $dateKeyDay }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted">Weekday</div>
                    <div class="fw-semibold">{{ $weekday }}</div>
                </div>
            </div>
            <div class="small text-muted mt-2">
                Shows matches from <code>events_aamal_list</code>: day ({{ $dateKeyDay }}), month (0-{{ $hijriMonth }}), global (0-0), and weekday ({{ $weekday }}).
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                <tr>
                    <th>Scope</th>
                    <th>Event / Date</th>
                    <th>Dua (Majmuo)</th>
                    <th>Local category</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>
                            @php
                                $scopeClass = match($row->scope) {
                                    'day' => 'text-bg-primary',
                                    'month' => 'text-bg-info',
                                    'global' => 'text-bg-secondary',
                                    'weekday' => 'text-bg-warning',
                                    default => 'badge-soft',
                                };
                            @endphp
                            <span class="badge {{ $scopeClass }}">{{ $row->scope }}</span>
                            <div class="small text-muted">{{ $row->date_key }}</div>
                        </td>
                        <td>
                            @if ((int) $row->ev_id > 0)
                                <div class="fw-semibold">{{ $row->ev_title ?? 'Event #'.$row->ev_id }}</div>
                                <div class="small text-muted">
                                    {{ (int) $row->event_day }} {{ \App\Services\CmsService::HIJRI_MONTHS[(int) $row->event_month] ?? ('Month '.$row->event_month) }}
                                    @if (!empty($row->ev_type)) · {{ $row->ev_type }} @endif
                                </div>
                            @else
                                <div class="fw-semibold">Weekly / {{ $row->date_key }}</div>
                                <div class="small text-muted">Weekday recommendation</div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold">#{{ $row->dua_id }} {{ $row->dua_name ?? '' }}</div>
                            @if (!empty($row->dua_name_guj))
                                <div class="small text-muted">{{ $row->dua_name_guj }}</div>
                            @endif
                            @if (!empty($row->dua_dates) || !empty($row->dua_days))
                                <div class="small text-muted">
                                    @if (!empty($row->dua_days)) days: {{ $row->dua_days }} @endif
                                    @if (!empty($row->dua_dates)) {{ !empty($row->dua_days) ? '·' : '' }} dates: {{ $row->dua_dates }} @endif
                                </div>
                            @endif
                        </td>
                        <td>
                            @if ($row->local_category_id)
                                <a href="{{ route('admin.cms.categories.show', $row->local_category_id) }}">
                                    {{ $categoryLabels[(int) $row->local_category_id] ?? ('#'.$row->local_category_id) }}
                                </a>
                                <div class="small text-muted">#{{ $row->local_category_id }}</div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.duas.show', $row->dua_id) }}">Majmuo dua</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-muted p-4">No recommendations found for this date.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
