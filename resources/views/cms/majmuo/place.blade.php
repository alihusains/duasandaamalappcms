@extends('layouts.admin')

@section('title', 'Add to DNA App')

@section('content')
    @include('cms.majmuo._nav', ['stats' => $stats])

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="empty-icon"><i class="bi bi-box-arrow-in-down"></i></div>
            <div class="flex-grow-1">
                <h6 class="fw-bold mb-1">New duas waiting to be added</h6>
                <div class="text-muted small">These duas were found on majmuo.com but are not in the app yet. Tap
                    <strong>Add to DNA app</strong>, open the folder where it belongs, then tap <strong>Place here</strong>.
                </div>
            </div>
            <span class="badge badge-soft">{{ $counts['all'] }} in queue</span>
        </div>
    </div>

    <ul class="nav nav-pills mb-3 gap-1">
        <li class="nav-item">
            <a class="nav-link {{ $section === 'new' ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.place', ['section' => 'new']) }}">
                <i class="bi bi-box-arrow-in-down me-1"></i> To add
                <span class="badge {{ $counts['new'] > 0 ? 'text-bg-success' : 'badge-soft' }} ms-1">{{ $counts['new'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $section === 'in_app' ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.place', ['section' => 'in_app']) }}">
                <i class="bi bi-check2-circle me-1"></i> Already added
                <span class="badge badge-soft ms-1">{{ $counts['in_app'] }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $section === 'all' ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.place', ['section' => 'all']) }}">
                <i class="bi bi-list-ul me-1"></i> All
                <span class="badge badge-soft ms-1">{{ $counts['all'] }}</span>
            </a>
        </li>
    </ul>

    @if ($newDuas->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <div class="empty-icon mx-auto mb-3"><i class="bi bi-check2-circle"></i></div>
                @if ($section === 'in_app')
                    <h6 class="fw-bold mb-1">Nothing detected as already added</h6>
                    <p class="text-muted small mb-3">Run the duplicate check again: <code>php artisan majmuo:audit-placed</code></p>
                @else
                    <h6 class="fw-bold mb-1">All caught up</h6>
                    <p class="text-muted small mb-3">No new duas are waiting. Run a Majmuo sync to check majmuo.com for new content.</p>
                    <a href="{{ route('admin.cms.majmuo.index') }}" class="btn btn-sm btn-primary">Open sync dashboard</a>
                @endif
            </div>
        </div>
    @else
        <div class="row g-3">
            @foreach ($newDuas as $dua)
                @php
                    $meta = json_decode((string) ($dua->meta ?? '{}'), true);
                    if (! is_array($meta)) {
                        $meta = [];
                    }
                    $guName = trim((string) ($dua->dua_name_guj ?: ($meta['dua_name_guj'] ?? '')));
                    $enName = trim((string) ($dua->dua_name ?: ($meta['dua_name'] ?? '')));
                    $lines = $lineCounts[(int) $dua->dua_id] ?? (int) ($meta['lines'] ?? 0);
                    $alreadyAdded = (int) ($dua->in_app ?? 0) === 1;
                    $reasonLabels = [
                        'line_already_in_app' => 'Lines already in app',
                        'mapped_local_category' => 'Content already mapped to a category',
                        'line_text_already_in_app' => 'Same text already in app',
                        'legacy_blob_contains_content' => 'Already in app (old format)',
                    ];
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100 {{ $alreadyAdded ? 'opacity-75' : '' }}">
                        <div class="card-body d-flex flex-column">
                            <div class="lang-gu fw-bold mb-1" style="font-size: 1.05rem; line-height: 1.45;">
                                {{ $guName !== '' ? $guName : ($enName !== '' ? $enName : 'Dua #'.$dua->dua_id) }}
                            </div>
                            @if ($enName !== '' && $enName !== $guName)
                                <div class="text-muted small">{{ $enName }}</div>
                            @endif
                            @if (! empty($categoryPaths[(int) $dua->dua_id]))
                                <div class="small text-muted mt-1" style="line-height: 1.6;">
                                    <i class="bi bi-folder-symlink me-1"></i>
                                    @foreach ($categoryPaths[(int) $dua->dua_id] as $i => $cat)
                                        @if ($i > 0) <span class="mx-1">›</span> @endif
                                        <span class="{{ $i === count($categoryPaths[(int) $dua->dua_id]) - 1 ? 'fw-semibold text-secondary' : '' }}">
                                            {{ $cat->cat_name ?: ($cat->cat_name_en ?: 'Cat #'.$cat->cat_id) }}
                                            @if ($cat->cat_name_en && $cat->cat_name_en !== $cat->cat_name)
                                                <span>({{ $cat->cat_name_en }})</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            <div class="mt-auto border-top pt-3" style="margin-top: 0.875rem;">
                                @if ($alreadyAdded)
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="badge text-bg-success"><i class="bi bi-check2-circle me-1"></i>In app</span>
                                        <span class="small text-muted">{{ $reasonLabels[$dua->reason] ?? 'content found in app' }}</span>
                                    </div>
                                @endif
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge badge-soft"><i class="bi bi-list-ul me-1"></i>{{ $lines }} line(s)</span>
                                    <a href="{{ route('admin.cms.majmuo.place', array_filter(['section' => $section !== 'new' ? $section : null, 'preview' => $dua->id])) }}"
                                       class="btn btn-light border btn-sm ms-auto px-3">
                                        <i class="bi bi-eye me-1"></i> Preview
                                    </a>
                                </div>
                                @if (! $alreadyAdded)
                                    @if ($lines > 0)
                                        <a href="{{ route('admin.cms.majmuo.place', ['pending' => $dua->id]) }}" class="btn btn-success w-100">
                                            <i class="bi bi-box-arrow-in-down me-1"></i> Add to DNA app
                                        </a>
                                    @else
                                        <button class="btn btn-outline-secondary w-100" disabled>
                                            <i class="bi bi-exclamation-triangle me-1"></i> No content yet
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($newDuas->hasPages())
            <div class="mt-3">{{ $newDuas->links() }}</div>
        @endif
    @endif
@endsection

@push('modals')
    @if ($selected)
        @php
            $selectedMeta = json_decode((string) ($selected->meta ?? '{}'), true);
            if (! is_array($selectedMeta)) {
                $selectedMeta = [];
            }
            $selectedGu = trim((string) ($selected->dua_name_guj ?: ($selectedMeta['dua_name_guj'] ?? '')));
            $selectedEn = trim((string) ($selected->dua_name ?: ($selectedMeta['dua_name'] ?? '')));
            $selectedTitle = $selectedGu !== '' ? $selectedGu : ($selectedEn !== '' ? $selectedEn : 'Dua #'.$selected->dua_id);
            $currentLabel = 'App home (top level)';
            foreach ($breadcrumb as $crumb) {
                $currentLabel = trim((string) ($crumb->lang_name ?: $crumb->english_name)) ?: 'Category';
            }
        @endphp
        <div class="modal fade" id="placeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title mb-0"><i class="bi bi-folder2-open me-1"></i> Choose a folder</h5>
                            <div class="small text-muted mt-1 lang-gu">{{ $selectedTitle }}</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb small mb-2">
                                <li class="breadcrumb-item">
                                    <a href="{{ route('admin.cms.majmuo.place', ['pending' => $selected->id, 'cat' => 0]) }}">
                                        <i class="bi bi-house-door"></i> App home
                                    </a>
                                </li>
                                @foreach ($breadcrumb as $i => $crumb)
                                    @php $crumbName = trim((string) ($crumb->lang_name ?: $crumb->english_name)) ?: 'Category'; @endphp
                                    @if ($i === count($breadcrumb) - 1)
                                        <li class="breadcrumb-item active" aria-current="page">{{ $crumbName }}</li>
                                    @else
                                        <li class="breadcrumb-item">
                                            <a href="{{ route('admin.cms.majmuo.place', ['pending' => $selected->id, 'cat' => $crumb->id]) }}">{{ $crumbName }}</a>
                                        </li>
                                    @endif
                                @endforeach
                            </ol>
                        </nav>

                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="search" class="form-control" id="placeSearch" placeholder="Search all folders...">
                        </div>
                        <div class="list-group list-group-flush mb-2 d-none" id="placeSearchResults"></div>

                        <div class="mb-3">
                            <button type="button" class="btn btn-sm btn-outline-primary w-100 d-flex justify-content-center align-items-center gap-1"
                                    id="newFolderToggle" style="border-style: dashed;">
                                <i class="bi bi-folder-plus"></i> New folder
                            </button>
                            <form method="POST" action="{{ route('admin.cms.majmuo.place.folder') }}" id="newFolderForm"
                                  class="d-none mt-2 p-3 rounded border bg-body-tertiary">
                                @csrf
                                <input type="hidden" name="pending_id" value="{{ $selected->id }}">
                                <input type="hidden" name="parent_id" value="{{ $catId }}">
                                <div class="mb-2">
                                    <label for="newFolderName" class="form-label small fw-semibold mb-1">Folder name</label>
                                    <input type="text" class="form-control" id="newFolderName" name="lang_name" maxlength="190" required
                                           placeholder="Example: રોજ રાતેની દુઆઓ">
                                </div>
                                <div class="mb-2">
                                    <label for="newFolderEnglish" class="form-label small fw-semibold mb-1">English name <span class="text-muted fw-normal">(optional)</span></label>
                                    <input type="text" class="form-control" id="newFolderEnglish" name="english_name" maxlength="190"
                                           placeholder="Example: Night duas">
                                </div>
                                <div class="small text-muted mb-2">
                                    <i class="bi bi-info-circle me-1"></i>Will be created inside <strong>{{ $currentLabel }}</strong>.
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm w-100" id="newFolderSubmit">
                                    <i class="bi bi-check2 me-1"></i> Create folder
                                </button>
                            </form>
                        </div>

                        @if ($folders->isEmpty())
                            <div class="alert alert-info small mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                No folders inside <strong>{{ $currentLabel }}</strong>. Tapping <strong>Place here</strong> will create a new section for this dua.
                            </div>
                        @else
                            <div class="list-group">
                                @foreach ($folders as $folder)
                                    @php $folderName = trim((string) ($folder->lang_name ?: $folder->english_name)) ?: 'Category'; @endphp
                                    <a class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-3"
                                       href="{{ route('admin.cms.majmuo.place', ['pending' => $selected->id, 'cat' => $folder->id]) }}">
                                        <i class="bi bi-folder2 text-warning fs-5"></i>
                                        <span class="flex-grow-1">
                                            <span class="lang-gu fw-semibold d-block">{{ $folderName }}</span>
                                            @if ($folder->english_name && $folder->english_name !== $folder->lang_name)
                                                <span class="small text-muted">{{ $folder->english_name }}</span>
                                            @endif
                                        </span>
                                        <span class="text-muted small text-end">
                                            @if ($folder->child_count > 0)
                                                <span class="badge badge-soft d-block">{{ $folder->child_count }} folder(s)</span>
                                            @endif
                                            @if ($folder->item_count > 0)
                                                <span class="badge badge-soft d-block">{{ $folder->item_count }} item(s)</span>
                                            @else
                                                <span class="badge badge-soft d-block">empty</span>
                                            @endif
                                        </span>
                                        <i class="bi bi-chevron-right text-muted"></i>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer d-block">
                        <div class="small text-muted mb-2">
                            <i class="bi bi-geo-alt me-1"></i> Placing under: <strong>{{ $currentLabel }}</strong>
                        </div>
                        <form method="POST" action="{{ route('admin.cms.majmuo.place.confirm') }}" id="placeForm">
                            @csrf
                            <input type="hidden" name="pending_id" value="{{ $selected->id }}">
                            <input type="hidden" name="category_id" value="{{ $catId }}">
                            <button type="submit" class="btn btn-success btn-lg w-100" id="placeSubmit">
                                <i class="bi bi-check2-circle me-1"></i> Place here
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($preview)
        @php
            $pDua = $preview['dua'];
            $pPendingId = $preview['pending_id'];
            $pGuName = trim((string) ($pDua->dua_name_guj ?? ''));
            $pEnName = trim((string) ($pDua->dua_name ?? ''));
            $pLines = $preview['lines'];
            $pTotalLines = $pLines->count();
            $pShownLines = $pLines->take(40);
            $pAudit = $preview['audit'];
            $pMap = $preview['map'];
        @endphp
        <div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div class="flex-grow-1">
                            <h5 class="modal-title mb-0"><i class="bi bi-eye me-1"></i> Preview</h5>
                            @if ($pDua)
                                <div class="small text-muted mt-1">
                                    <span class="lang-gu fw-semibold">{{ $pGuName !== '' ? $pGuName : $pEnName }}</span>
                                    @if ($pEnName !== '' && $pEnName !== $pGuName) · {{ $pEnName }} @endif
                                    · Majmuo dua #{{ $pDua->dua_id }}
                                </div>
                            @endif
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if (! $pDua)
                            <div class="alert alert-warning mb-0">
                                This dua is in the queue but its content has not been mirrored yet. Run a Majmuo sync first.
                            </div>
                        @else
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                @if ($pAudit && (int) $pAudit->in_app === 1)
                                    <span class="badge text-bg-success"><i class="bi bi-check2-circle me-1"></i>Already in app</span>
                                @else
                                    <span class="badge text-bg-warning"><i class="bi bi-box-arrow-in-down me-1"></i>Not added yet</span>
                                @endif
                                <span class="badge badge-soft">{{ $pTotalLines }} line(s)</span>
                                @if ($pMap && $pMap->local_category_id)
                                    <span class="badge text-bg-info"><i class="bi bi-diagram-3 me-1"></i>Mapped to a category</span>
                                @endif
                            </div>

                            <div class="card mb-3">
                                <div class="card-header py-2 fw-semibold small"><i class="bi bi-folder-symlink me-1"></i> Majmuo category</div>
                                <div class="card-body py-2">
                                    @if ($preview['category_path'] !== [])
                                        <div class="small">
                                            @foreach ($preview['category_path'] as $i => $cat)
                                                @if ($i > 0) <span class="text-muted mx-1">›</span> @endif
                                                <span class="{{ $i === count($preview['category_path']) - 1 ? 'fw-semibold' : 'text-muted' }}">
                                                    {{ $cat->cat_name ?: ($cat->cat_name_en ?: 'Cat #'.$cat->cat_id) }}
                                                    @if ($cat->cat_name_en && $cat->cat_name_en !== $cat->cat_name)
                                                        <span class="text-muted">({{ $cat->cat_name_en }})</span>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="small text-muted">
                                            Category #{{ $preview['majmuo_cat_id'] ?: '—' }} on majmuo.com
                                            @if ($preview['majmuo_cat_id'] > 0)
                                                — category names not mirrored yet (run Sync to fill them in).
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="card mb-3">
                                <div class="card-header py-2 fw-semibold small"><i class="bi bi-info-circle me-1"></i> Details</div>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0 small">
                                        <tbody>
                                            @if ($pDua->dua_name_ar)
                                                <tr><th class="text-muted fw-normal" style="width: 10rem;">Arabic name</th><td dir="rtl">{{ $pDua->dua_name_ar }}</td></tr>
                                            @endif
                                            @if ($pGuName)
                                                <tr><th class="text-muted fw-normal">Name (Gujarati)</th><td class="lang-gu">{{ $pGuName }}</td></tr>
                                            @endif
                                            @if ($pEnName)
                                                <tr><th class="text-muted fw-normal">Name (English)</th><td>{{ $pEnName }}</td></tr>
                                            @endif
                                            <tr><th class="text-muted fw-normal">Cat / Sr no</th><td>{{ $pDua->cat_id ?: '—' }} / {{ $pDua->sr_no ?: '—' }}</td></tr>
                                            @if ($pDua->dua_days || $pDua->dua_dates || $pDua->dua_time)
                                                <tr><th class="text-muted fw-normal">Days / dates / time</th>
                                                    <td>{{ $pDua->dua_days ?: '—' }} · {{ $pDua->dua_dates ?: '—' }} · {{ $pDua->dua_time ?: '—' }}</td></tr>
                                            @endif
                                            @if ($pDua->dua_tags)
                                                <tr><th class="text-muted fw-normal">Tags</th><td>{{ $pDua->dua_tags }}</td></tr>
                                            @endif
                                            @if ($pDua->dua_reference)
                                                <tr><th class="text-muted fw-normal">Reference</th><td>{{ $pDua->dua_reference }}</td></tr>
                                            @endif
                                            <tr>
                                                <th class="text-muted fw-normal">Media</th>
                                                <td>
                                                    @foreach ($preview['audio_files'] as $audio)
                                                        <a href="{{ $audio['url'] }}" target="_blank" rel="noopener" class="me-2">
                                                            <i class="bi bi-volume-up me-1"></i>{{ $audio['label'] }}
                                                        </a>
                                                    @endforeach
                                                    @if ($pDua->dua_pdf)
                                                        <a href="{{ $pDua->dua_pdf }}" target="_blank" rel="noopener" class="me-2"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                                                    @endif
                                                    @if ($pDua->dua_video)
                                                        <a href="{{ $pDua->dua_video }}" target="_blank" rel="noopener" class="me-2"><i class="bi bi-play-btn me-1"></i>Video</a>
                                                    @endif
                                                    @if ($pDua->thumb)
                                                        <a href="{{ $pDua->thumb }}" target="_blank" rel="noopener" class="me-2"><i class="bi bi-image me-1"></i>Image</a>
                                                    @endif
                                                    @if (! $preview['audio_files'] && ! $pDua->dua_pdf && ! $pDua->dua_video && ! $pDua->thumb) — @endif
                                                </td>
                                            </tr>
                                            <tr><th class="text-muted fw-normal">Created / modified</th><td>{{ $pDua->created_on ?: '—' }} / {{ $pDua->modified_on ?: '—' }}</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            @if ($pMap && $pMap->local_category_id)
                                <div class="alert alert-info small py-2">
                                    <i class="bi bi-diagram-3 me-1"></i>
                                    Already mapped to a category in the app (category #{{ $pMap->local_category_id }},
                                    score {{ $pMap->score !== null ? round((float) $pMap->score, 2) : '—' }},
                                    {{ $pMap->matched_lines }}/{{ $pMap->matchable_lines }} lines matched).
                                </div>
                            @endif

                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h6 class="fw-bold mb-0"><i class="bi bi-textarea-t me-1"></i> Content</h6>
                                @if ($pTotalLines > $pShownLines->count())
                                    <span class="small text-muted">Showing first {{ $pShownLines->count() }} of {{ $pTotalLines }} lines</span>
                                @endif
                            </div>
                            @if ($pShownLines->isEmpty())
                                <div class="alert alert-warning small mb-0">No content lines yet.</div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm align-top small">
                                        <thead>
                                            <tr>
                                                <th style="width: 2.5rem;">#</th>
                                                <th>Arabic</th>
                                                <th>Translation</th>
                                                <th>Transliteration</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($pShownLines as $line)
                                                @php
                                                    $lineActive = $line->cont_status === null || $line->cont_status === '' || (int) $line->cont_status === 1;
                                                @endphp
                                                <tr class="{{ $lineActive ? '' : 'text-muted' }}">
                                                    <td>{{ $line->cont_lineno }}</td>
                                                    <td style="min-width: 14rem;">
                                                        <div dir="rtl" class="arabic">{{ $line->cont_ar }}</div>
                                                        @if ($line->cont_ref)
                                                            <div class="text-muted" style="direction: ltr;">Ref: {{ $line->cont_ref }}</div>
                                                        @endif
                                                    </td>
                                                    <td style="min-width: 12rem;" class="noto-serif-gu">{{ $line->cont_trans }}</td>
                                                    <td style="min-width: 10rem;" class="noto-serif-gu">{{ $line->cont_translit }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        @endif
                    </div>
                    <div class="modal-footer">
                        @if ($pDua && (! $pAudit || (int) $pAudit->in_app !== 1))
                            <a href="{{ route('admin.cms.majmuo.place', array_filter(['section' => $section !== 'new' ? $section : null, 'pending' => $pPendingId])) }}"
                               class="btn btn-success">
                                <i class="bi bi-box-arrow-in-down me-1"></i> Add to DNA app
                            </a>
                        @endif
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endpush

@push('scripts')
    <script>
        (function () {
            var placeCategories = @json($categoryIndex);
            var pendingId = @json($selected ? (int) $selected->id : 0);

            var search = document.getElementById('placeSearch');
            var results = document.getElementById('placeSearchResults');

            if (search && results && pendingId > 0) {
                search.addEventListener('input', function () {
                    var query = search.value.trim().toLowerCase();
                    results.innerHTML = '';
                    if (query.length < 2) {
                        results.classList.add('d-none');
                        return;
                    }
                    var matches = placeCategories.filter(function (category) {
                        return category.label.toLowerCase().indexOf(query) !== -1;
                    }).slice(0, 15);
                    if (matches.length === 0) {
                        results.classList.add('d-none');
                        return;
                    }
                    matches.forEach(function (category) {
                        var link = document.createElement('a');
                        link.className = 'list-group-item list-group-item-action py-2 small';
                        link.href = '{{ url()->current() }}?pending=' + pendingId + '&cat=' + category.id;
                        link.textContent = category.label;
                        results.appendChild(link);
                    });
                    results.classList.remove('d-none');
                });
            }

            var newFolderToggle = document.getElementById('newFolderToggle');
            var newFolderForm = document.getElementById('newFolderForm');
            if (newFolderToggle && newFolderForm) {
                newFolderToggle.addEventListener('click', function () {
                    newFolderForm.classList.toggle('d-none');
                    if (!newFolderForm.classList.contains('d-none')) {
                        document.getElementById('newFolderName').focus();
                    }
                });
                newFolderForm.addEventListener('submit', function () {
                    var button = document.getElementById('newFolderSubmit');
                    button.disabled = true;
                    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating...';
                });
            }

            var placeForm = document.getElementById('placeForm');
            if (placeForm) {
                placeForm.addEventListener('submit', function () {
                    var button = document.getElementById('placeSubmit');
                    button.disabled = true;
                    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Placing...';
                });
            }

            var modalElement = document.getElementById('placeModal');
            if (modalElement && pendingId > 0) {
                new bootstrap.Modal(modalElement).show();
            }

            @if ($preview)
                var previewModal = document.getElementById('previewModal');
                if (previewModal) {
                    new bootstrap.Modal(previewModal).show();
                }
            @endif
        })();
    </script>
@endpush