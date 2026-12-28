@extends('layouts.admin')

@section('title', 'Majmuo Dua #' . $row->dua_id)

@section('content')
    @include('cms.majmuo._nav')

    <div class="mb-3">
        <a href="{{ route('admin.cms.majmuo.mappings') }}" class="btn btn-sm btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Back to mappings
        </a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <span><i class="bi bi-journal-text me-1"></i> Dua #{{ $row->dua_id }}</span>
                    <span class="badge {{ (int) $row->dua_status === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                        status {{ (int) $row->dua_status }}
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <tbody>
                        <tr><th class="text-muted fw-normal" style="width:180px;">Majmuo name (gu)</th><td class="lang-gu fw-semibold">{{ $row->dua_name_guj ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Majmuo name (en)</th><td>{{ $row->dua_name ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Arabic name</th><td dir="rtl">{{ $row->dua_name_ar ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">cat / sr no</th><td>{{ $row->cat_id }} / {{ $row->sr_no }}</td></tr>
                        <tr><th class="text-muted fw-normal">Dates</th><td>{{ $row->dua_dates ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Days</th><td>{{ $row->dua_days ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Time</th><td>{{ $row->dua_time ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Tags</th><td>{{ $row->dua_tags ?: '—' }}</td></tr>
                        <tr><th class="text-muted fw-normal">Reference</th><td>{{ $row->dua_reference ?: '—' }}</td></tr>
                        <tr>
                            <th class="text-muted fw-normal">Media</th>
                            <td class="small">
                                @if ($row->dua_audio) <div>Audio: <code>{{ $row->dua_audio }}</code></div> @endif
                                @if ($row->dua_pdf) <div><a href="{{ $row->dua_pdf }}" target="_blank" rel="noopener">PDF</a></div> @endif
                                @if ($row->dua_video) <div><a href="{{ $row->dua_video }}" target="_blank" rel="noopener">Video</a></div> @endif
                                @if ($row->thumb) <div><a href="{{ $row->thumb }}" target="_blank" rel="noopener">Thumbnail</a></div> @endif
                                @if (! $row->dua_audio && ! $row->dua_pdf && ! $row->dua_video && ! $row->thumb) — @endif
                            </td>
                        </tr>
                        <tr><th class="text-muted fw-normal">Created / modified</th><td class="small">{{ $row->created_on ?: '—' }} / {{ $row->modified_on ?: '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-diagram-2 me-1"></i> Local mapping</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <span class="badge badge-soft">{{ $map->status ?? 'unmapped' }}</span>
                        @if ($map && $map->score !== null)
                            <span class="badge badge-soft">score {{ number_format((float) $map->score, 3) }}</span>
                        @endif
                        @if ($map)
                            <span class="small text-muted">{{ (int) ($map->matched_lines ?? 0) }} / {{ (int) ($map->matchable_lines ?? 0) }} line(s) matched</span>
                        @endif
                    </div>

                    @if ($contentMode)
                        <div class="alert {{ $contentMode === 'line' ? 'alert-info' : 'alert-warning' }} py-2 small">
                            @if ($contentMode === 'line')
                                Local category is in line-by-line mode. Pending add/update/delete changes can be applied.
                            @elseif ($contentMode === 'blob')
                                Local category stores legacy HTML blob row(s). Sync keeps these rows protected and skips line-level diffs for this mapping.
                            @else
                                Local category is empty; a fresh line-by-line sync can queue add changes.
                            @endif
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.cms.majmuo.mappings.update', $row->dua_id) }}">
                        @csrf
                        <label class="form-label fw-semibold" for="mappingCategory">Local category</label>
                        <select class="form-select mb-3" name="category_id" id="mappingCategory">
                            <option value="">— Unmapped —</option>
                            @foreach ($categoryLabels as $categoryId => $label)
                                <option value="{{ $categoryId }}" {{ (int) ($map->local_category_id ?? 0) === (int) $categoryId ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i> Save mapping</button>
                        @if ($map && $map->local_category_id)
                            <a class="btn btn-outline-secondary" href="{{ route('admin.cms.categories.show', $map->local_category_id) }}">
                                Open local category
                            </a>
                        @endif
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-list-ol me-1"></i> Mirror lines</span>
            <span class="badge badge-soft">{{ $lines->count() }} line(s)</span>
        </div>
        <div class="table-responsive" style="max-height:520px;overflow:auto;">
            <table class="table table-sm align-middle mb-0 mirror-lines" style="font-size:12.5px;">
                <thead>
                <tr>
                    <th>cont_id</th>
                    <th>lineno</th>
                    <th>status</th>
                    <th>Instruction / info</th>
                    <th>Arabic</th>
                    <th>Translation</th>
                    <th class="text-nowrap">Transliteration</th>
                    <th>Reference</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($lines as $line)
                    <tr class="{{ (int) $line->cont_status === 1 ? '' : 'table-secondary' }}">
                        <td class="text-muted">{{ $line->cont_id }}</td>
                        <td>{{ $line->cont_lineno }}</td>
                        <td>
                            <span class="badge {{ (int) $line->cont_status === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $line->cont_status === 1 ? 'active' : 'inactive' }}
                            </span>
                        </td>
                        <td class="lang-gu">{{ $line->cont_action ?: '—' }}</td>
                        <td dir="rtl" class="text-end">{{ $line->cont_ar ?: '—' }}</td>
                        <td class="lang-gu">{{ $line->cont_trans ?: '—' }}</td>
                        <td class="col-translit">{{ $line->cont_translit ?: '—' }}</td>
                        <td class="text-muted">{{ $line->cont_ref ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No mirror lines stored. Run a full sync.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><i class="bi bi-inbox me-1"></i> Pending/history changes for this dua</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Category / row</th>
                    <th>Batch</th>
                    <th>Created</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($pending as $change)
                    <tr>
                        <td class="text-muted">{{ $change->id }}</td>
                        <td><span class="badge badge-soft">{{ $change->change_type }}</span></td>
                        <td>
                            <span class="badge {{ $change->status === 'pending' ? 'text-bg-warning' : ($change->status === 'applied' ? 'text-bg-success' : 'text-bg-secondary') }}">
                                {{ $change->status }}
                            </span>
                        </td>
                        <td class="small">
                            @if ($change->category_id)
                                <a href="{{ route('admin.cms.categories.show', $change->category_id) }}">cat #{{ $change->category_id }}</a>
                            @else
                                —
                            @endif
                            @if ($change->current_row_id) · row #{{ $change->current_row_id }} @endif
                            @if ($change->sequence !== null) · seq {{ $change->sequence }} @endif
                        </td>
                        <td class="small text-muted">{{ $change->batch_id ?: '—' }}</td>
                        <td class="small text-muted">{{ $change->created_at }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">No pending changes for this dua.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
