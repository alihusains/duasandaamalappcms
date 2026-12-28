@extends('layouts.admin')

@section('title', 'Events')

@section('content')
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-calendar-event me-1"></i> Events</span>
            <span class="badge badge-soft">{{ $events->total() }} total</span>
            <form class="ms-auto d-flex flex-wrap flex-lg-nowrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.events.index') }}">
                <select class="form-select form-select-sm" name="lang" style="width:auto;">
                    <option value="">All languages</option>
                    @foreach ($languages as $language)
                        <option value="{{ $language->code }}" {{ $lang === $language->code ? 'selected' : '' }}>{{ $language->name }} ({{ $language->code }})</option>
                    @endforeach
                </select>
                <input class="form-control form-control-sm min-w-220" type="search" name="search" value="{{ $search }}" placeholder="Search title, description, Islamic date...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($lang !== '' || $search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.events.index') }}">Clear</a>
                @endif
            </form>
            <button type="button" class="btn btn-sm btn-primary" id="addEventBtn">
                <i class="bi bi-plus-lg"></i> Add Event
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Group</th>
                    <th>Seq</th>
                    <th>Islamic date <span class="text-muted fw-normal">(Day-Month)</span></th>
                    <th>Title</th>
                    <th>Date long</th>
                    <th>Lang</th>
                    <th>Visible</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td class="text-muted">{{ $event->id }}</td>
                        <td>{{ $event->event_group_id }}</td>
                        <td>{{ $event->sequence }}</td>
                        @php
                            $islamicEn = \App\Services\CmsService::hijriDateLabel($event->hijri_date, 'en');
                            $islamicGu = $event->language_code === 'gu' ? \App\Services\CmsService::hijriDateLabel($event->hijri_date, 'gu') : null;
                            $islamicAr = \App\Services\CmsService::hijriDateLabel($event->hijri_date, 'ar');
                            $islamicUr = $event->language_code === 'ur' ? \App\Services\CmsService::hijriDateLabel($event->hijri_date, 'ur') : null;
                            $parts = \App\Services\CmsService::parseHijriDate($event->hijri_date);
                        @endphp
                        <td>
                            @if ($parts)
                                <div class="fw-semibold text-nowrap">{{ $islamicEn }}</div>
                                <div class="small text-muted d-flex flex-wrap align-items-center gap-1">
                                    <span>{{ $event->hijri_date }}</span>
                                    @if ($islamicGu)
                                        <span class="lang-gu">{{ $islamicGu }}</span>
                                    @endif
                                    @if ($islamicUr)
                                        <span dir="rtl">{{ $islamicUr }}</span>
                                    @endif
                                </div>
                                <div class="small text-muted quran-arabic-sm" dir="rtl" style="font-size:1rem;">{{ $islamicAr }}</div>
                            @else
                                <span class="text-muted">{{ $event->hijri_date ?: '—' }}</span>
                            @endif
                        </td>
                        <td class="fw-semibold {{ $event->language_code === 'gu' ? 'lang-gu' : '' }}">{{ $event->title ?: '—' }}</td>
                        <td class="text-muted small">{{ \Illuminate\Support\Str::limit($event->date_long, 30) ?: '—' }}</td>
                        <td><span class="badge badge-soft">{{ $event->language_code }}</span></td>
                        <td>
                            <span class="badge {{ (int) $event->is_visible === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $event->is_visible === 1 ? 'Yes' : 'No' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-event-edit"
                                        data-event="{{ json_encode($event) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.cms.events.destroy', $event->id) }}" data-confirm="Delete this event?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No events found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($events->hasPages())
            <div class="card-body border-top">{{ $events->links() }}</div>
        @endif
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="eventModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="eventForm" method="POST" action="{{ route('admin.cms.events.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="eventModalTitle">Add Event</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Event group ID *</label>
                                <input class="form-control" type="number" name="event_group_id" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Language *</label>
                                <select class="form-select" name="language_code" required>
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->code }}">{{ $language->name }} ({{ $language->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Hijri date (Day-Month)</label>
                                <div class="input-group input-group-sm">
                                    <input class="form-control max-w-80" type="number" name="hijri_day" min="1" max="30" placeholder="Day" data-hijri-day>
                                    <select class="form-select" name="hijri_month" data-hijri-month>
                                        <option value="">Month…</option>
                                        @foreach (\App\Services\CmsService::HIJRI_MONTHS as $num => $name)
                                            <option value="{{ $num }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <input type="hidden" name="hijri_date" data-hijri-input>
                                <div class="form-text" data-hijri-preview></div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Date long</label>
                                <input class="form-control" type="text" name="date_long">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Title</label>
                                <input class="form-control" type="text" name="title">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="3"></textarea>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Color</label>
                                <input class="form-control" type="text" name="color" placeholder="0 / 1 / hex">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Event type</label>
                                <input class="form-control" type="text" name="event_type">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Link type</label>
                                <input class="form-control" type="text" name="link_type">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Visible</label>
                                <select class="form-select" name="is_visible">
                                    <option value="1">Visible</option>
                                    <option value="0">Hidden</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Deeplink ID</label>
                                <input class="form-control" type="text" name="deeplink_id">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Deeplink ID text</label>
                                <input class="form-control" type="text" name="deeplink_id_text">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var storeUrl = @json(route('admin.cms.events.store'));
            var baseUrl = @json(url('/admin/cms/events'));
            var hijriInput = document.querySelector('#eventForm [data-hijri-input]');
            var hijriPreview = document.querySelector('#eventForm [data-hijri-preview]');
            var hijriDay = document.querySelector('#eventForm [data-hijri-day]');
            var hijriMonth = document.querySelector('#eventForm [data-hijri-month]');

            // Keep the hidden hijri_date (Day-Month) in sync with the day/month pickers.
            function syncHijriCombined() {
                if (!hijriInput || !hijriDay || !hijriMonth) return;
                var day = hijriDay.value.trim();
                var month = hijriMonth.value;
                hijriInput.value = (day && month) ? (day + '-' + month) : '';
            }

            function syncHijriPreview() {
                if (!hijriPreview) return;
                var text = window.islamicDateLabel ? window.islamicDateLabel(hijriInput ? hijriInput.value : '') : '';
                hijriPreview.textContent = text
                    ? ('Shows as: ' + text)
                    : 'Pick a day and month, or type Day-Month (e.g. 10-1 = 10 Muharram).';
            }

            function syncHijriFromCombined() {
                // Parse a typed Day-Month value (for edit prefill) into the pickers.
                if (!hijriDay || !hijriMonth || !hijriInput) return;
                var parts = String(hijriInput.value || '').trim().split(/\s*[-\/]\s*/);
                if (parts.length >= 2 && /^\d+$/.test(parts[0]) && /^\d+$/.test(parts[1])) {
                    hijriDay.value = parts[0];
                    hijriMonth.value = parts[1];
                } else {
                    hijriDay.value = '';
                    hijriMonth.value = '';
                }
            }

            if (hijriDay) hijriDay.addEventListener('input', function () { syncHijriCombined(); syncHijriPreview(); });
            if (hijriMonth) hijriMonth.addEventListener('change', function () { syncHijriCombined(); syncHijriPreview(); });
            if (hijriInput) hijriInput.addEventListener('input', function () { syncHijriFromCombined(); syncHijriPreview(); });

            function openEventModal(options) {
                openEditor(options);
                syncHijriFromCombined();
                syncHijriPreview();
            }

            document.getElementById('addEventBtn').addEventListener('click', function () {
                openEventModal({
                    modal: 'eventModal',
                    form: 'eventForm',
                    titleId: 'eventModalTitle',
                    title: 'Add Event',
                    action: storeUrl,
                    method: 'POST',
                    defaults: { is_visible: '1', language_code: @json($lang ?: 'gu') },
                    submitText: 'Create Event'
                });
            });

            document.querySelectorAll('.btn-event-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var event = JSON.parse(btn.getAttribute('data-event'));
                    openEventModal({
                        modal: 'eventModal',
                        form: 'eventForm',
                        titleId: 'eventModalTitle',
                        title: 'Edit Event #' + event.id,
                        action: baseUrl + '/' + event.id,
                        method: 'PUT',
                        data: event,
                        submitText: 'Save Changes'
                    });
                });
            });
        })();
    </script>
@endpush
