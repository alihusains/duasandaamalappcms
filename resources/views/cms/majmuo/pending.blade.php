@extends('layouts.admin')

@section('title', 'Majmuo Pending Changes')

@section('content')
    @include('cms.majmuo._nav')

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-inbox me-1"></i> Pending review queue</span>
            <span class="badge badge-soft">{{ $pending->total() }} pending</span>

            <form class="ms-auto d-flex flex-wrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.majmuo.pending') }}">
                <select class="form-select form-select-sm" name="type" style="width:auto;">
                    <option value="">All change types</option>
                    @foreach (\App\Services\MajmuoService::PENDING_TYPES as $option)
                        <option value="{{ $option }}" {{ $type === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
                <input class="form-control form-control-sm" type="search" name="search" value="{{ $search }}" placeholder="Search dua or content...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($type !== '' || $search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.majmuo.pending') }}">Clear</a>
                @endif
            </form>
            <a href="{{ route('admin.cms.majmuo.history') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i> Applied / rejected
            </a>
        </div>

        @if ($pending->isEmpty())
            <div class="card-body text-center py-5">
                <div class="empty-icon mx-auto mb-3"><i class="bi bi-check2-circle"></i></div>
                <h6 class="fw-bold mb-1">No pending changes</h6>
                <p class="text-muted small mb-3">Run a Majmuo sync to check majmuo.com for upstream changes.</p>
                <a href="{{ route('admin.cms.majmuo.index') }}" class="btn btn-sm btn-primary">Open sync dashboard</a>
            </div>
        @else
            <form id="pendingForm" method="POST" action="{{ route('admin.cms.majmuo.pending.apply') }}">
                @csrf
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th style="width:34px;">
                                <input type="checkbox" class="form-check-input" id="selectAllPending" title="Select all">
                            </th>
                            <th>Type</th>
                            <th>Dua</th>
                            <th>Local category</th>
                            <th>Row / seq</th>
                            <th>Old → New</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($pending as $row)
                            @php
                                $meta = json_decode((string) ($row->meta ?? '{}'), true);
                                if (! is_array($meta)) { $meta = []; }
                                $duaName = $row->dua_name_guj ?: ($meta['dua_name_guj'] ?? ($row->dua_name ?: ($meta['dua_name'] ?? '')));
                                $typeClass = match ($row->change_type) {
                                    'add' => 'text-bg-success',
                                    'update' => 'text-bg-primary',
                                    'delete' => 'text-bg-danger',
                                    'new_dua' => 'text-bg-warning',
                                    'remove_dua' => 'text-bg-dark',
                                    default => 'badge-soft',
                                };
                                $diffFields = [
                                    ['Arabic', 'old_arabic', 'new_arabic'],
                                    ['Translation', 'old_translation', 'new_translation'],
                                    ['Transliteration', 'old_transliteration', 'new_transliteration'],
                                    ['Instruction / info', 'old_english', 'new_english'],
                                ];
                                $suggested = $row->category_id ?: ($meta['suggested_category_id'] ?? null);
                            @endphp
                            <tr>
                                <td>
                                    <input type="checkbox" class="form-check-input pending-check" name="ids[]" value="{{ $row->id }}" checked>
                                </td>
                                <td>
                                    <span class="badge {{ $typeClass }}">{{ $row->change_type }}</span>
                                    <div class="small text-muted mt-1">#{{ $row->id }}</div>
                                </td>
                                <td>
                                    @if ($row->dua_id)
                                        <a href="{{ route('admin.cms.majmuo.duas.show', $row->dua_id) }}" class="text-decoration-none">
                                            <span class="fw-semibold lang-gu">{{ $duaName ?: 'Dua' }}</span>
                                            <span class="small text-muted">#{{ $row->dua_id }}</span>
                                        </a>
                                    @else
                                        —
                                    @endif
                                    @if ($row->change_type === 'new_dua')
                                        <div class="small text-muted mt-1">{{ (int) ($meta['lines'] ?? 0) }} active line(s)</div>
                                        <label class="form-label small mt-2 mb-1" for="placement_{{ $row->id }}">Place under parent category</label>
                                        <select class="form-select form-select-sm" name="placement_overrides[{{ $row->id }}]" id="placement_{{ $row->id }}">
                                            <option value="">Skip (choose later)</option>
                                            @foreach ($categoryLabels as $categoryId => $label)
                                                <option value="{{ $categoryId }}" {{ (int) $suggested === (int) $categoryId ? 'selected' : '' }}>
                                                    {{ $label }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->category_id && isset($categoryLabels[(int) $row->category_id]))
                                        <a href="{{ route('admin.cms.categories.show', $row->category_id) }}" class="text-decoration-none">
                                            {{ $categoryLabels[(int) $row->category_id] }}
                                        </a>
                                    @elseif ($row->category_id)
                                        <a href="{{ route('admin.cms.categories.show', $row->category_id) }}">Category #{{ $row->category_id }}</a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                    @if ($row->change_type === 'remove_dua')
                                        <div class="small text-danger mt-1">Removed upstream. Applying only acknowledges it; local content is kept.</div>
                                    @endif
                                </td>
                                <td class="small text-muted">
                                    @if ($row->current_row_id)
                                        row #{{ $row->current_row_id }}
                                    @endif
                                    @if ($row->sequence !== null)
                                        <div>seq {{ $row->sequence }}</div>
                                    @endif
                                    @if ($row->cont_id)
                                        <div>cont {{ $row->cont_id }}</div>
                                    @endif
                                    @if (! $row->current_row_id && $row->sequence === null && ! $row->cont_id)
                                        —
                                    @endif
                                </td>
                                <td style="min-width:380px;">
                                    @if (in_array($row->change_type, ['new_dua', 'remove_dua'], true))
                                        <div class="small">
                                            <div><strong>Name (en):</strong> {{ $meta['dua_name'] ?? $row->dua_name ?: '—' }}</div>
                                            <div><strong>Name (gu):</strong> <span class="lang-gu">{{ $meta['dua_name_guj'] ?? $row->dua_name_guj ?: '—' }}</span></div>
                                            @if (! empty($meta['suggested_category_id']))
                                                <div><strong>Suggested category:</strong> #{{ $meta['suggested_category_id'] }}</div>
                                            @endif
                                            @if (! empty($meta['lines']))
                                                <div><strong>Lines:</strong> {{ $meta['lines'] }}</div>
                                            @endif
                                        </div>
                                    @else
                                        @foreach ($diffFields as [$label, $oldKey, $newKey])
                                            @php
                                                $oldValue = $row->{$oldKey};
                                                $newValue = $row->{$newKey};
                                            @endphp
                                            @if ($oldValue !== null || $newValue !== null)
                                                <div class="border rounded p-2 mb-2 {{ $row->change_type === 'delete' ? 'bg-danger-subtle' : ($row->change_type === 'add' ? 'bg-success-subtle' : 'bg-light') }}">
                                                    <div class="small fw-semibold mb-1">{{ $label }}</div>
                                                    @if ($row->change_type !== 'add')
                                                        <div class="small mb-1">
                                                            <span class="text-muted">Old:</span>
                                                            <span class="{{ $label === 'Arabic' ? 'quran-arabic-sm' : '' }}" @if ($label === 'Arabic') dir="rtl" @endif>{!! nl2br(e(\Illuminate\Support\Str::limit((string) ($oldValue ?? '—'), 500))) !!}</span>
                                                        </div>
                                                    @endif
                                                    @if ($row->change_type !== 'delete')
                                                        <div class="small">
                                                            <span class="text-muted">New:</span>
                                                            <span class="{{ $label === 'Arabic' ? 'quran-arabic-sm' : ($label === 'Translation' ? 'lang-gu' : '') }}" @if ($label === 'Arabic') dir="rtl" @endif>{!! nl2br(e(\Illuminate\Support\Str::limit((string) ($newValue ?? '—'), 500))) !!}</span>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                        @endforeach
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="card-body border-top d-flex flex-wrap align-items-center gap-2">
                    <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Apply selected pending changes?');">
                        <i class="bi bi-check2 me-1"></i> Apply selected
                    </button>
                    <button type="submit" class="btn btn-outline-danger btn-sm" formaction="{{ route('admin.cms.majmuo.pending.reject') }}" onclick="return confirm('Reject selected pending changes?');">
                        <i class="bi bi-x-lg me-1"></i> Reject selected
                    </button>
                    <span class="small text-muted ms-2">New duas require a parent category; rows without a category stay pending.</span>
                </div>
            </form>

            @if ($pending->hasPages())
                <div class="card-body border-top">{{ $pending->links() }}</div>
            @endif
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var selectAll = document.getElementById('selectAllPending');
            if (!selectAll) return;
            selectAll.addEventListener('change', function () {
                document.querySelectorAll('.pending-check').forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
            });
        })();
    </script>
@endpush
