@extends('layouts.admin')

@section('title', 'Majmuo Sync')

@section('content')
    @include('cms.majmuo._nav')

    @if (session('majmuo_result'))
        @php $result = session('majmuo_result'); @endphp
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-clipboard-data me-1"></i> Last action result</div>
            <div class="card-body">
                <pre class="mb-0 p-2 bg-light rounded small" style="white-space:pre-wrap;font-size:12px;">{{ json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon"><i class="bi bi-journal-text"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['mirror_duas']) }}</div>
                    <div class="stat-label">Mirror duas</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#e9f8f0;color:#1c9b5e;"><i class="bi bi-list-ol"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['mirror_lines']) }}</div>
                    <div class="stat-label">Mirror lines</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#fff3e6;color:#e08a2b;"><i class="bi bi-diagram-2"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['mapped']) }}</div>
                    <div class="stat-label">Mapped ({{ number_format($stats['unmapped']) }} unmapped)</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#fdecec;color:#c74b4b;"><i class="bi bi-inbox"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['pending_total']) }}</div>
                    <div class="stat-label">Pending changes</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#e8f6fb;color:#1c88b3;"><i class="bi bi-calendar-event"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['events']) }}</div>
                    <div class="stat-label">Mirror events</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#f3ecff;color:#7a4bd6;"><i class="bi bi-link-45deg"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['event_aamals']) }}</div>
                    <div class="stat-label">Event-aamal links</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#e9f8f0;color:#1c9b5e;"><i class="bi bi-check2-circle"></i></div>
                <div>
                    <div class="stat-value">{{ number_format($stats['applied_total']) }}</div>
                    <div class="stat-label">Applied / {{ number_format($stats['rejected_total']) }} rejected</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card stat-card">
                <div class="stat-icon" style="background:#eef0f5;color:#4a5a73;"><i class="bi bi-database-check"></i></div>
                <div>
                    <div class="stat-value">{{ $stats['state']['last_sync_mode'] ?? '—' }}</div>
                    <div class="stat-label">Last sync mode</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-lightning-charge me-1"></i> Sync actions</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <form method="POST" action="{{ route('admin.cms.majmuo.sync') }}" class="border rounded p-3 h-100">
                                @csrf
                                <h6 class="fw-bold">Sync duas from majmuo.com</h6>
                                <p class="small text-muted mb-2">Fetches <code>duas.php</code> and changed <code>dua.php?id=N</code> lines into the mirror, then queues <code>add</code>/<code>update</code>/<code>delete</code>/<code>new_dua</code>/<code>remove_dua</code> rows. Local content is never edited here.</p>
                                <div class="form-check form-check-sm mb-1">
                                    <input class="form-check-input" type="checkbox" name="full" value="1" id="syncFull">
                                    <label class="form-check-label small" for="syncFull">Full scan (all duas, not only changed)</label>
                                </div>
                                <div class="form-check form-check-sm mb-3">
                                    <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="syncDry">
                                    <label class="form-check-label small" for="syncDry">Dry run (report only, no DB writes)</label>
                                </div>
                                <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-arrow-repeat me-1"></i> Run Sync</button>
                            </form>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100">
                                <h6 class="fw-bold">Events, mapping &amp; aamal links</h6>
                                <form method="POST" action="{{ route('admin.cms.majmuo.events.sync') }}" class="mb-2">
                                    @csrf
                                    <div class="form-check form-check-sm mb-2">
                                        <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="eventsDry">
                                        <label class="form-check-label small" for="eventsDry">Dry run events sync</label>
                                    </div>
                                    <button class="btn btn-outline-primary btn-sm w-100" type="submit"><i class="bi bi-calendar-plus me-1"></i> Sync events (12 Hijri months)</button>
                                </form>
                                <form method="POST" action="{{ route('admin.cms.majmuo.events.aamal') }}" class="mb-2">
                                    @csrf
                                    <button class="btn btn-outline-secondary btn-sm w-100" type="submit"><i class="bi bi-link-45deg me-1"></i> Rebuild event → aamal list</button>
                                </form>
                                <form method="POST" action="{{ route('admin.cms.majmuo.map') }}">
                                    @csrf
                                    <button class="btn btn-outline-secondary btn-sm w-100" type="submit"><i class="bi bi-diagram-2 me-1"></i> Auto-map content (preserves manual)</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-gear me-1"></i> Sync state</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <tbody>
                        @php
                            $stateLabels = [
                                'last_sync' => 'Last sync batch',
                                'last_sync_mode' => 'Last sync mode',
                                'last_sync_at' => 'Last sync at',
                                'last_touched_count' => 'Touched in last sync',
                                'last_pending_written' => 'Pending written in last sync',
                                'last_new_duas' => 'New duas in last sync',
                                'last_sync_failures' => 'Failed fetches in last sync',
                                'last_events_sync' => 'Last events sync batch',
                                'last_events_count' => 'Mirror events at last sync',
                                'last_events_months_failed' => 'Failed event months',
                                'last_aamal_rebuild' => 'Last event-aamal rebuild',
                            ];
                        @endphp
                        @foreach ($stateLabels as $key => $label)
                            <tr>
                                <th class="text-muted fw-normal">{{ $label }}</th>
                                <td><code>{{ $stats['state'][$key] ?? '—' }}</code></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-pie-chart me-1"></i> Mapping status</div>
                <div class="card-body">
                    @php $mapStatuses = ['matched', 'partial', 'unmatched', 'no_content', 'manual']; @endphp
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($mapStatuses as $status)
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.mappings', ['status' => $status]) }}">
                                {{ str_replace('_', ' ', $status) }}: <strong>{{ number_format((int) ($stats['map_statuses'][$status] ?? 0)) }}</strong>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-inbox me-1"></i> Pending by type</div>
                <div class="card-body">
                    @if (empty($stats['pending_by_type']))
                        <div class="text-muted small">No pending changes.</div>
                    @else
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($stats['pending_by_type'] as $changeType => $count)
                                <a class="badge text-bg-light border text-decoration-none" href="{{ route('admin.cms.majmuo.pending', ['type' => $changeType]) }}">
                                    {{ $changeType }}: {{ $count }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <a href="{{ route('admin.cms.majmuo.pending') }}" class="btn btn-sm btn-primary mt-3">Open pending queue</a>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-info-circle me-1"></i> How this stays safe</div>
                <div class="card-body small text-muted">
                    <ul class="mb-0 ps-3">
                        <li>All <code>majmuo_*</code> tables, <code>events_aamal_list</code> and the sync columns on <code>items</code> stay in the CMS DNA database and are stripped from the <strong>Client Facing</strong> export.</li>
                        <li>Line-level pending changes apply only to line-by-line rows (<code>is_line_by_line = 1</code> or a linked <code>majmuo_cont_id</code>). Legacy HTML blob rows stay protected.</li>
                        <li>New duas are placed into a category you choose; the new category is created as line-by-line.</li>
                        <li>Removed-upstream duas only create a review acknowledgement; local content is never auto-deleted.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><i class="bi bi-clock-history me-1"></i> Recent Majmuo activity</div>
        <div class="list-group list-group-flush">
            @forelse ($history as $entry)
                <div class="list-group-item">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span class="fw-semibold">{{ $entry->summary }}</span>
                        <span class="badge badge-soft">{{ $entry->action }}</span>
                    </div>
                    <div class="small text-muted">{{ $entry->user_name }} · {{ $entry->created_at?->format('d M Y H:i:s') }}</div>
                </div>
            @empty
                <div class="list-group-item text-center text-muted py-3">No Majmuo activity yet. Run a sync to get started.</div>
            @endforelse
        </div>
    </div>
@endsection
