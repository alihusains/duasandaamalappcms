@extends('layouts.admin')

@section('title', 'Category: ' . $cat->lang_name)

@php
    // Leaf = no sub-categories (content categories). Falls back to the flag for empty categories.
    $isLeaf = $children->count() > 0 ? false : ($items->count() > 0 ? true : ((int) $cat->is_last_level === 1));
    $isGu = $cat->language_code === 'gu';
    $backUrl = $cat->parent_id
        ? route('admin.cms.categories.index', ['parent' => $cat->parent_id, 'lang' => $cat->language_code])
        : route('admin.cms.categories.index', ['lang' => $cat->language_code]);
    $showContentEditor = $isLeaf || $items->count() > 0;
    $defaultTitle = $cat->english_name ?: $cat->lang_name;
    $initialRows = $items->map(fn ($i) => [
        'id' => (int) $i->id,
        'language_title' => $i->language_title,
        'arabic' => $i->arabic,
        'translation' => $i->translation,
        'transliteration' => $i->transliteration,
        'english' => $i->english,
        'is_visible' => (int) $i->is_visible,
    ])->values();
@endphp

@section('content')
    <nav aria-label="breadcrumb" class="cms-breadcrumb card mb-3">
        <ol class="breadcrumb mb-0 align-items-center">
            <li class="breadcrumb-item">
                <a href="{{ route('admin.cms.categories.index', ['lang' => $cat->language_code]) }}" class="text-decoration-none">
                    <i class="bi bi-house-door me-1"></i>Home
                </a>
            </li>
            @foreach ($path as $crumb)
                @if ($loop->last)
                    <li class="breadcrumb-item active" aria-current="page">{{ $crumb->english_name ?: $crumb->lang_name }}</li>
                @else
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.cms.categories.show', $crumb->id) }}" class="text-decoration-none">
                            {{ $crumb->english_name ?: $crumb->lang_name }}
                        </a>
                    </li>
                @endif
            @endforeach
        </ol>
    </nav>

    <div class="card cms-editor-head mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <a href="{{ $backUrl }}" class="btn btn-sm btn-light border">
                <i class="bi bi-arrow-left me-1"></i> Back to List
            </a>
            <div class="min-w-0">
                <h4 class="mb-0 fw-bold">
                    {{ $cat->english_name ?: $cat->lang_name }}
                    @if ($cat->english_name && $cat->english_name !== $cat->lang_name)
                        <small class="text-muted fw-normal ms-1 {{ $isGu ? 'lang-gu' : '' }}">{{ $cat->lang_name }}</small>
                    @endif
                </h4>
                <div class="small text-muted d-flex flex-wrap align-items-center gap-2 mt-1">
                    <span class="badge badge-soft">#{{ $cat->id }}</span>
                    <span class="type-pill {{ $isLeaf ? 'leaf' : 'folder' }}">
                        <i class="bi {{ $isLeaf ? 'bi-file-earmark-text' : 'bi-folder2' }}"></i>
                        {{ $isLeaf ? 'Content Leaf' : 'Folder' }}
                    </span>
                    <span class="badge badge-soft text-uppercase">{{ $cat->language_code }}</span>
                    <span>{{ $items->count() }} item(s)</span>
                    @if ($children->count() > 0)
                        <span>&middot;</span>
                        <span>{{ $children->count() }} sub-category(ies)</span>
                    @endif
                </div>
            </div>
            <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
                @if ($showContentEditor)
                    <span class="badge save-badge clean" id="saveStateBadge">No unsaved changes</span>
                    <button type="button" class="btn btn-primary btn-save-all" id="saveContentBtn" disabled>
                        <i class="bi bi-save me-1"></i> Save All Content
                    </button>
                @endif
                <button type="button" class="btn btn-outline-primary btn-cat-edit" data-cat="{{ json_encode($cat) }}">
                    <i class="bi bi-pencil me-1"></i> Edit Category
                </button>
                <button type="button" class="btn btn-outline-secondary btn-cat-add" data-parent="{{ $cat->id }}" data-lang="{{ $cat->language_code }}">
                    <i class="bi bi-folder-plus me-1"></i> Add Sub-category
                </button>
            </div>
        </div>
    </div>

    @if ((int) $cat->id === 769)
        <div class="card mb-3 border-primary">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-book"></i></div>
                <div>
                    <h5 class="mb-1 fw-bold">Quran Navigation Folder</h5>
                    <div class="text-muted small">This folder controls app navigation. Ayahs and translations are managed in the dedicated <strong>Quran</strong> area.</div>
                </div>
                <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-primary ms-lg-auto"><i class="bi bi-journals me-1"></i> Open Quran CMS</a>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Surahwise</span><div class="stat-value">{{ $quranStats['surahs'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.index') }}">Open Surahs</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Juzwise</span><div class="stat-value">{{ $quranStats['juzs'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.juz.index') }}">Open Juz</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Pagewise</span><div class="stat-value">{{ $quranStats['pages'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.page.index') }}">Open Pages</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Rukuwise</span><div class="stat-value">{{ $quranStats['rukus'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.ruku.index') }}">Open Ruku</a></div></div></div>
        </div>
    @endif

    <div id="editorFlash" class="alert d-none" role="alert"></div>

    @if ($children->count() > 0)
        <div class="card category-card mb-3">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <span><i class="bi bi-diagram-3 me-1"></i> Sub-categories ({{ $children->count() }})</span>
                <button type="button" class="btn btn-sm btn-success ms-auto btn-cat-add" data-parent="{{ $cat->id }}" data-lang="{{ $cat->language_code }}">
                    <i class="bi bi-plus-lg"></i> Add Sub-category
                </button>
            </div>
            <div class="table-responsive">
                <table class="table category-table align-middle mb-0">
                    <thead>
                    <tr>
                        <th style="width:36px;"></th>
                        <th>ID</th>
                        <th>Seq</th>
                        <th>Name ({{ $cat->language_code }})</th>
                        <th>Type</th>
                        <th>Items</th>
                        <th>Lang</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody class="sortable" data-reorder-url="{{ route('admin.cms.categories.reorder') }}">
                    @include('cms.categories._rows', ['nodes' => $children, 'itemCounts' => $childItemCounts, 'childCounts' => $grandChildCounts])
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($showContentEditor)
        <div class="row g-3 align-items-start cms-content-editor">
            @if ($isLeaf)
                <div class="col-lg-3">
                    <div class="card meta-card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <span><i class="bi bi-sliders me-1"></i> Category Meta</span>
                            <span class="badge save-badge clean" id="metaStateBadge">Saved</span>
                        </div>
                        <div class="card-body">
                            <form id="categoryMetaForm" autocomplete="off">
                                <input type="hidden" name="lang_name" value="{{ $cat->lang_name }}">
                                <input type="hidden" name="english_name" value="{{ $cat->english_name }}">
                                <input type="hidden" name="language_code" value="{{ $cat->language_code }}">
                                <input type="hidden" name="parent_id" value="{{ $cat->parent_id }}">
                                <input type="hidden" name="sequence" value="{{ $cat->sequence }}">
                                <input type="hidden" name="is_last_level" value="{{ (int) $cat->is_last_level }}">
                                <input type="hidden" name="is_trans" value="0">

                                <div class="form-check meta-check mb-3">
                                    <input type="checkbox" class="form-check-input" id="metaIsTrans" name="is_trans" value="1" @checked((int) $cat->is_trans === 1)>
                                    <label class="form-check-label" for="metaIsTrans">Has transliteration (is_trans)</label>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="metaAudioUrl">Audio URL</label>
                                    <div class="input-group input-group-sm">
                                        <input class="form-control" type="text" id="metaAudioUrl" name="audio_url" value="{{ $cat->audio_url }}" placeholder="https://...mp3">
                                        <button type="button" class="btn btn-outline-secondary media-test-btn" data-media-type="audio" data-media-input="metaAudioUrl" title="Preview audio"><i class="bi bi-play-fill"></i></button>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="metaVideoUrl">Video URL</label>
                                    <div class="input-group input-group-sm">
                                        <input class="form-control" type="text" id="metaVideoUrl" name="video_url" value="{{ $cat->video_url }}" placeholder="https://...">
                                        <button type="button" class="btn btn-outline-secondary media-test-btn" data-media-type="video" data-media-input="metaVideoUrl" title="Preview video"><i class="bi bi-play-fill"></i></button>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="metaDuasUrl">Duas.org Link</label>
                                    <input class="form-control form-control-sm" type="text" id="metaDuasUrl" name="duas_url" value="{{ $cat->duas_url }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="metaLocalAudio">Local Audio URL</label>
                                    <input class="form-control form-control-sm" type="text" id="metaLocalAudio" name="local_audio_url" value="{{ $cat->local_audio_url }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="metaLocalVideo">Local Video URL</label>
                                    <input class="form-control form-control-sm" type="text" id="metaLocalVideo" name="local_video_url" value="{{ $cat->local_video_url }}">
                                </div>

                                <hr>

                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label" for="metaRelated1">Related 1 (ID)</label>
                                        <input class="form-control form-control-sm" type="number" id="metaRelated1" name="related1" value="{{ $cat->related1 }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label" for="metaRelated2">Related 2 (ID)</label>
                                        <input class="form-control form-control-sm" type="number" id="metaRelated2" name="related2" value="{{ $cat->related2 }}">
                                    </div>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <label class="form-label" for="metaLabel1">Label 1</label>
                                        <input class="form-control form-control-sm" type="text" id="metaLabel1" name="label1" value="{{ $cat->label1 }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label" for="metaLabel2">Label 2</label>
                                        <input class="form-control form-control-sm" type="text" id="metaLabel2" name="label2" value="{{ $cat->label2 }}">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="metaNotifyHijri">Notify Hijri date</label>
                                    <input class="form-control form-control-sm" type="text" id="metaNotifyHijri" name="notify_hijri_date" value="{{ $cat->notify_hijri_date }}" placeholder="e.g. 10-1" data-hijri-input>
                                    <div class="form-text" data-hijri-preview></div>
                                </div>

                                <div class="reuse-box mb-3">
                                    <label class="form-label fw-bold" for="metaContentSource">Reuse Content From</label>
                                    <div class="input-group input-group-sm">
                                        <input class="form-control" type="number" id="metaContentSource" name="content_source_id" value="{{ $cat->content_source_id }}" placeholder="Category ID">
                                        <button type="button" class="btn btn-warning d-none" id="viewSourceBtn" title="Open source category">View</button>
                                    </div>
                                    <div class="form-text">If set, this category mirrors content from this category ID.</div>
                                </div>

                                <button type="button" class="btn btn-sm btn-primary w-100" id="saveMetaBtn">
                                    <i class="bi bi-save me-1"></i> Save Meta
                                </button>
                                <div class="small mt-2" id="metaSaveMsg"></div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif

            <div class="{{ $isLeaf ? 'col-lg-9' : 'col-12' }}">
                <div class="card bulk-card mb-3">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <span><i class="bi bi-clipboard2-plus me-1"></i> Bulk Paste Area</span>
                        <span class="text-muted small fw-normal">Paste text here, one line per row. Empty lines are ignored.</span>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 bulk-grid">
                            <div class="col-xl-3 col-md-6">
                                <label class="bulk-label text-end d-block" for="bulkArabic">Arabic (RTL)</label>
                                <div class="textarea-wrapper font-arabic-dna textarea-rtl">
                                    <div class="line-numbers" data-gutter="bulkArabic">1</div>
                                    <textarea id="bulkArabic" rows="10" class="textarea-with-lines" placeholder="Paste Arabic here..."></textarea>
                                </div>
                            </div>
                            <div class="col-xl-3 col-md-6">
                                <label class="bulk-label" for="bulkTransliteration">Transliteration</label>
                                <div class="textarea-wrapper font-translit-dna">
                                    <div class="line-numbers" data-gutter="bulkTransliteration">1</div>
                                    <textarea id="bulkTransliteration" rows="10" class="textarea-with-lines" placeholder="Paste Transliteration here..."></textarea>
                                </div>
                            </div>
                            <div class="col-xl-3 col-md-6">
                                <label class="bulk-label" for="bulkTranslation">Translation</label>
                                <div class="textarea-wrapper {{ $isGu ? 'font-gujarati-dna' : '' }}">
                                    <div class="line-numbers" data-gutter="bulkTranslation">1</div>
                                    <textarea id="bulkTranslation" rows="10" class="textarea-with-lines" placeholder="Paste Translation here..."></textarea>
                                </div>
                            </div>
                            <div class="col-xl-3 col-md-6">
                                <label class="bulk-label" for="bulkEnglish">English</label>
                                <div class="textarea-wrapper">
                                    <div class="line-numbers" data-gutter="bulkEnglish">1</div>
                                    <textarea id="bulkEnglish" rows="10" class="textarea-with-lines" placeholder="Paste English here..."></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <button type="button" class="btn btn-primary btn-sm px-4" id="processBulkBtn">
                                <i class="bi bi-magic me-1"></i> Process &amp; Align Grid
                            </button>
                        </div>
                    </div>
                </div>

                <div class="card content-grid-card">
                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <span>
                            <i class="bi bi-table me-1"></i> Content Grid
                            <span class="badge badge-soft ms-1" id="rowsCountBadge">{{ $items->count() }} rows</span>
                        </span>
                        <span class="text-muted small fw-normal">Drag rows to reorder. Edit text directly in the grid.</span>
                        <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="addRowBtn">
                            <i class="bi bi-plus-lg me-1"></i> Add Empty Row
                        </button>
                    </div>
                    <div class="table-responsive content-grid-wrap">
                        <table class="table content-grid align-middle mb-0">
                            <thead>
                            <tr>
                                <th style="width:34px;"></th>
                                <th class="text-center" style="width:40px;">#</th>
                                <th style="min-width:220px;">Arabic</th>
                                <th style="min-width:200px;">Transliteration</th>
                                <th style="min-width:240px;">Translation</th>
                                <th style="min-width:200px;">English</th>
                                <th class="text-center" style="width:64px;">Visible</th>
                                <th class="text-end" style="width:96px;">Actions</th>
                            </tr>
                            </thead>
                            <tbody id="contentGridBody"></tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white">
                        <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" id="addRowFooterBtn">
                            <i class="bi bi-plus-lg me-1"></i> Add Empty Row
                        </button>
                        <span class="text-muted small ms-2">Rows with no text are skipped on save.</span>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('cms.categories._modal')

    {{-- Media preview --}}
    <div class="modal fade" id="mediaPreviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-play-circle me-1"></i> Media Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="mediaPreviewBody"></div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
            var flashEl = document.getElementById('editorFlash');
            var flashTimer = null;

            function flash(message, isError) {
                if (!flashEl) return;
                flashEl.textContent = message;
                flashEl.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
                if (flashTimer) clearTimeout(flashTimer);
                flashTimer = setTimeout(function () { flashEl.className = 'alert d-none'; }, 4000);
            }

            // Media preview modal
            var previewModalEl = document.getElementById('mediaPreviewModal');
            var previewModal = (previewModalEl && window.bootstrap && bootstrap.Modal)
                ? bootstrap.Modal.getOrCreateInstance(previewModalEl) : null;
            var previewBody = document.getElementById('mediaPreviewBody');
            if (previewModalEl) {
                previewModalEl.addEventListener('hidden.bs.modal', function () {
                    if (previewBody) previewBody.innerHTML = '';
                });
            }

            function openMediaPreview(type, url) {
                if (!url || !previewBody || !previewModal) return;
                previewBody.innerHTML = '';
                var media = document.createElement(type === 'video' ? 'video' : 'audio');
                media.setAttribute('controls', 'controls');
                media.setAttribute('autoplay', 'autoplay');
                media.className = type === 'video' ? 'w-100 rounded' : 'w-100';
                media.src = url;
                previewBody.appendChild(media);
                previewModal.show();
            }

            var gridBody = document.getElementById('contentGridBody');
            var saveBtn = document.getElementById('saveContentBtn');
            var stateBadge = document.getElementById('saveStateBadge');
            var rowsCountBadge = document.getElementById('rowsCountBadge');
            var metaForm = document.getElementById('categoryMetaForm');
            var metaBadge = document.getElementById('metaStateBadge');
            var metaIsTrans = document.getElementById('metaIsTrans');
            var metaDirty = false;

            // Category meta panel (leaf view)
            if (metaForm) {
                var notifyInput = metaForm.querySelector('[data-hijri-input]');
                var notifyPreview = metaForm.querySelector('[data-hijri-preview]');
                var sourceInput = document.getElementById('metaContentSource');
                var viewSourceBtn = document.getElementById('viewSourceBtn');
                var metaSaveBtn = document.getElementById('saveMetaBtn');
                var metaSaveMsg = document.getElementById('metaSaveMsg');
                var categoryBaseUrl = @json(url('/admin/cms/categories'));

                function syncMetaHijri() {
                    if (!notifyInput || !notifyPreview) return;
                    var text = window.islamicDateLabel ? window.islamicDateLabel(notifyInput.value) : '';
                    notifyPreview.textContent = text ? ('Shows as: ' + text) : '';
                }
                function syncSourceBtn() {
                    if (!sourceInput || !viewSourceBtn) return;
                    viewSourceBtn.classList.toggle('d-none', !sourceInput.value);
                    if (sourceInput.value) viewSourceBtn.setAttribute('data-url', categoryBaseUrl + '/' + sourceInput.value);
                }
                if (notifyInput) notifyInput.addEventListener('input', syncMetaHijri);
                if (sourceInput) sourceInput.addEventListener('input', syncSourceBtn);
                if (viewSourceBtn) {
                    viewSourceBtn.addEventListener('click', function () {
                        var url = viewSourceBtn.getAttribute('data-url');
                        if (url) window.location.href = url;
                    });
                }
                syncMetaHijri();
                syncSourceBtn();

                metaForm.querySelectorAll('.media-test-btn').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var input = document.getElementById(btn.getAttribute('data-media-input'));
                        if (!input || !input.value.trim()) return;
                        openMediaPreview(btn.getAttribute('data-media-type'), input.value.trim());
                    });
                });

                metaForm.addEventListener('input', function () {
                    if (!metaDirty) {
                        metaDirty = true;
                        if (metaBadge) { metaBadge.textContent = 'Unsaved'; metaBadge.className = 'badge save-badge dirty'; }
                    }
                });

                if (metaSaveBtn) {
                    metaSaveBtn.addEventListener('click', function () {
                        var payload = {};
                        new FormData(metaForm).forEach(function (value, key) { payload[key] = value; });
                        payload.is_trans = metaIsTrans && metaIsTrans.checked ? 1 : 0;

                        metaSaveBtn.disabled = true;
                        metaSaveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
                        if (metaSaveMsg) { metaSaveMsg.textContent = ''; metaSaveMsg.className = 'small mt-2'; }

                        fetch(@json(route('admin.cms.categories.update', $cat->id)), {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf
                            },
                            body: JSON.stringify(payload)
                        }).then(function (res) {
                            return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                        }).then(function (result) {
                            if (!result.ok) {
                                var msg = result.data && result.data.message ? result.data.message : 'Could not save meta.';
                                if (result.data && result.data.errors) {
                                    msg += ' ' + Object.keys(result.data.errors).map(function (k) { return result.data.errors[k].join(' '); }).join(' ');
                                }
                                throw new Error(msg);
                            }
                            metaDirty = false;
                            if (metaBadge) { metaBadge.textContent = 'Saved'; metaBadge.className = 'badge save-badge clean'; }
                            if (metaSaveMsg) { metaSaveMsg.textContent = 'Meta saved.'; metaSaveMsg.className = 'small mt-2 text-success'; }
                            flash('Category meta saved.');
                        }).catch(function (err) {
                            if (metaSaveMsg) { metaSaveMsg.textContent = err.message; metaSaveMsg.className = 'small mt-2 text-danger'; }
                        }).finally(function () {
                            metaSaveBtn.disabled = false;
                            metaSaveBtn.innerHTML = '<i class="bi bi-save me-1"></i> Save Meta';
                        });
                    });
                }
            }

            // Content grid editor
            if (gridBody) {
                var batchSaveUrl = @json(route('admin.cms.items.batch', $cat->id));
                var initialRows = @json($initialRows);
                var defaultTitle = @json($defaultTitle);
                var isGujarati = @json($isGu);

                var state = { rows: [], deletedIds: [], dirty: false, saving: false, nextKey: 1 };

                function normalizeRows(rows) {
                    return (rows || []).map(function (r) {
                        var id = r.id ? Number(r.id) : null;
                        return {
                            _key: id ? ('id-' + id) : ('new-' + (state.nextKey++)),
                            id: id,
                            language_title: r.language_title || '',
                            arabic: r.arabic || '',
                            translation: r.translation || '',
                            transliteration: r.transliteration || '',
                            english: r.english || '',
                            is_visible: Number(r.is_visible) === 0 ? 0 : 1,
                            editing: false
                        };
                    });
                }

                state.rows = normalizeRows(initialRows);

                function setDirty() {
                    state.dirty = true;
                    updateUI();
                }

                function updateUI() {
                    if (saveBtn) {
                        saveBtn.disabled = !state.dirty || state.saving;
                        if (state.saving) {
                            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
                        } else {
                            saveBtn.innerHTML = '<i class="bi bi-save me-1"></i> Save All Content';
                        }
                    }
                    if (stateBadge) {
                        if (state.saving) {
                            stateBadge.textContent = 'Saving...';
                            stateBadge.className = 'badge save-badge saving';
                        } else if (state.dirty) {
                            stateBadge.textContent = 'Unsaved changes';
                            stateBadge.className = 'badge save-badge dirty';
                        } else {
                            stateBadge.textContent = 'All changes saved';
                            stateBadge.className = 'badge save-badge clean';
                        }
                    }
                    if (rowsCountBadge) rowsCountBadge.textContent = state.rows.length + ' rows';
                }

                function autoGrow(el) {
                    el.style.height = 'auto';
                    var next = Math.min(170, Math.max(86, el.scrollHeight));
                    el.style.height = next + 'px';
                    el.style.overflowY = el.scrollHeight > 170 ? 'auto' : 'hidden';
                }

                function plainPreview(value) {
                    if (!value) return '';
                    var html = String(value).replace(/<(style|script)[\s\S]*?<\/\1>/gi, ' ');
                    var temp = document.createElement('div');
                    temp.innerHTML = html;
                    var text = (temp.textContent || temp.innerText || '').replace(/\u00a0/g, ' ');
                    return text.replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
                }

                function focusRow(key) {
                    var tr = gridBody.querySelector('tr[data-key="' + key + '"]');
                    if (!tr) return;
                    tr.scrollIntoView({ block: 'nearest' });
                    var ta = tr.querySelector('textarea.cell-input');
                    if (ta) ta.focus();
                }

                function contentClass(field, text) {
                    if (field === 'arabic') return 'font-arabic-dna';
                    if (/[\u0A80-\u0AFF]/.test(text || '')) return 'font-gujarati-dna';
                    if (field === 'transliteration') return 'font-translit-dna';
                    if (field === 'translation' && isGujarati) return 'font-gujarati-dna';
                    return '';
                }

                function makeFieldCell(row, field, placeholder, extraClass, rtl) {
                    var td = document.createElement('td');

                    if (row.editing) {
                        var ta = document.createElement('textarea');
                        ta.className = ('cell-input ' + (extraClass || '')).trim();
                        ta.rows = 2;
                        ta.placeholder = placeholder;
                        ta.value = row[field] || '';
                        if (rtl) ta.setAttribute('dir', 'rtl');
                        ta.setAttribute('data-field', field);
                        ta.addEventListener('input', function () {
                            row[field] = ta.value;
                            autoGrow(ta);
                            setDirty();
                        });
                        td.appendChild(ta);
                        autoGrow(ta);
                    } else {
                        var preview = document.createElement('div');
                        var text = plainPreview(row[field]);
                        preview.className = ('cell-preview ' + (extraClass || '') + (text ? '' : ' empty')).trim();
                        if (rtl) preview.setAttribute('dir', 'rtl');
                        preview.textContent = text || '—';
                        preview.title = 'Double-click to edit';
                        preview.addEventListener('dblclick', function () {
                            row.editing = true;
                            renderGrid();
                            focusRow(row._key);
                        });
                        td.appendChild(preview);
                    }
                    return td;
                }

                function renderGrid() {
                    gridBody.innerHTML = '';
                    if (state.rows.length === 0) {
                        var emptyTr = document.createElement('tr');
                        var emptyTd = document.createElement('td');
                        emptyTd.colSpan = 8;
                        emptyTd.className = 'text-center text-muted py-4';
                        emptyTd.textContent = 'No content lines yet. Paste text in the Bulk Paste Area above or click Add Empty Row.';
                        emptyTr.appendChild(emptyTd);
                        gridBody.appendChild(emptyTr);
                        return;
                    }

                    state.rows.forEach(function (row, index) {
                        var tr = document.createElement('tr');
                        tr.className = 'content-row' + (row.id ? '' : ' is-new') + (row.editing ? ' is-editing' : '');
                        tr.setAttribute('data-key', row._key);
                        tr.setAttribute('data-id', row.id ? String(row.id) : row._key);

                        // Drag handle
                        var dragTd = document.createElement('td');
                        dragTd.className = 'drag-cell';
                        dragTd.innerHTML = '<span class="drag-handle" title="Drag to reorder"><i class="bi bi-grip-vertical"></i></span>';
                        tr.appendChild(dragTd);

                        // Row number
                        var seqTd = document.createElement('td');
                        seqTd.className = 'text-muted small text-center';
                        seqTd.textContent = String(index + 1);
                        tr.appendChild(seqTd);

                        tr.appendChild(makeFieldCell(row, 'arabic', 'Arabic text...', 'font-arabic-dna', true));
                        tr.appendChild(makeFieldCell(row, 'transliteration', 'Transliteration...', contentClass('transliteration', row.transliteration), false));
                        tr.appendChild(makeFieldCell(row, 'translation', 'Translation...', contentClass('translation', row.translation), false));
                        tr.appendChild(makeFieldCell(row, 'english', 'English...', '', false));

                        // Visibility
                        var visTd = document.createElement('td');
                        visTd.className = 'text-center';
                        var cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.className = 'form-check-input';
                        cb.checked = Number(row.is_visible) === 1;
                        cb.title = 'Show this line in the app';
                        cb.addEventListener('change', function () {
                            row.is_visible = cb.checked ? 1 : 0;
                            setDirty();
                        });
                        visTd.appendChild(cb);
                        tr.appendChild(visTd);

                        // Actions
                        var actionsTd = document.createElement('td');
                        actionsTd.className = 'text-end';
                        var actions = document.createElement('div');
                        actions.className = 'row-actions';

                        var editBtn = document.createElement('button');
                        editBtn.type = 'button';
                        editBtn.className = 'btn btn-sm btn-row-icon ' + (row.editing ? 'btn-primary' : 'btn-outline-primary');
                        editBtn.title = row.editing ? 'Done editing this row' : 'Edit row';
                        editBtn.innerHTML = row.editing ? '<i class="bi bi-check2"></i>' : '<i class="bi bi-pencil"></i>';
                        editBtn.addEventListener('click', function () {
                            row.editing = !row.editing;
                            renderGrid();
                            if (row.editing) focusRow(row._key);
                        });

                        var insertBtn = document.createElement('button');
                        insertBtn.type = 'button';
                        insertBtn.className = 'btn btn-sm btn-outline-secondary btn-row-icon';
                        insertBtn.title = 'Insert empty row below';
                        insertBtn.innerHTML = '<i class="bi bi-plus-lg"></i>';
                        insertBtn.addEventListener('click', function () {
                            insertRowAfter(index);
                        });

                        var deleteBtn = document.createElement('button');
                        deleteBtn.type = 'button';
                        deleteBtn.className = 'btn btn-sm btn-outline-danger btn-row-icon';
                        deleteBtn.title = 'Delete row';
                        deleteBtn.innerHTML = '<i class="bi bi-trash"></i>';
                        deleteBtn.addEventListener('click', function () {
                            deleteRow(row._key);
                        });

                        actions.appendChild(editBtn);
                        actions.appendChild(insertBtn);
                        actions.appendChild(deleteBtn);
                        actionsTd.appendChild(actions);
                        tr.appendChild(actionsTd);

                        gridBody.appendChild(tr);
                    });
                }

                function newRow() {
                    return {
                        _key: 'new-' + (state.nextKey++),
                        id: null,
                        language_title: defaultTitle,
                        arabic: '',
                        translation: '',
                        transliteration: '',
                        english: '',
                        is_visible: 1,
                        editing: true
                    };
                }

                function insertRowAfter(index) {
                    var row = newRow();
                    state.rows.splice(index + 1, 0, row);
                    setDirty();
                    renderGrid();
                    focusRow(row._key);
                }

                function appendRow() {
                    var row = newRow();
                    state.rows.push(row);
                    setDirty();
                    renderGrid();
                    focusRow(row._key);
                }

                function deleteRow(key) {
                    var index = state.rows.findIndex(function (r) { return r._key === key; });
                    if (index === -1) return;
                    var row = state.rows[index];
                    if (row.id && row.id > 0 && state.deletedIds.indexOf(row.id) === -1) {
                        state.deletedIds.push(row.id);
                    }
                    state.rows.splice(index, 1);
                    setDirty();
                    renderGrid();
                }

                function syncOrderFromDom() {
                    var keys = Array.prototype.slice.call(gridBody.querySelectorAll('tr[data-key]'))
                        .map(function (tr) { return tr.getAttribute('data-key'); });
                    var map = {};
                    state.rows.forEach(function (r) { map[r._key] = r; });
                    state.rows = keys.map(function (k) { return map[k]; }).filter(Boolean);
                }

                if (window.Sortable) {
                    Sortable.create(gridBody, {
                        handle: '.drag-handle',
                        animation: 150,
                        draggable: 'tr[data-key]',
                        onEnd: function () {
                            syncOrderFromDom();
                            setDirty();
                            renderGrid();
                        }
                    });
                }

                var addRowBtn = document.getElementById('addRowBtn');
                var addRowFooterBtn = document.getElementById('addRowFooterBtn');
                if (addRowBtn) addRowBtn.addEventListener('click', appendRow);
                if (addRowFooterBtn) addRowFooterBtn.addEventListener('click', appendRow);

                // Bulk paste line numbers
                var bulkFields = [
                    { text: document.getElementById('bulkArabic'), gutter: document.querySelector('[data-gutter="bulkArabic"]') },
                    { text: document.getElementById('bulkTransliteration'), gutter: document.querySelector('[data-gutter="bulkTransliteration"]') },
                    { text: document.getElementById('bulkTranslation'), gutter: document.querySelector('[data-gutter="bulkTranslation"]') },
                    { text: document.getElementById('bulkEnglish'), gutter: document.querySelector('[data-gutter="bulkEnglish"]') }
                ];

                function syncGutter(field) {
                    if (!field.text || !field.gutter) return;
                    var lines = field.text.value.split('\n').length;
                    var out = [];
                    for (var i = 1; i <= Math.max(lines, 1); i++) out.push(i);
                    field.gutter.textContent = out.join('\n');
                    field.gutter.scrollTop = field.text.scrollTop;
                }

                bulkFields.forEach(function (field) {
                    if (!field.text) return;
                    field.text.addEventListener('input', function () { syncGutter(field); });
                    field.text.addEventListener('scroll', function () { syncGutter(field); });
                    syncGutter(field);
                });

                var processBulkBtn = document.getElementById('processBulkBtn');
                if (processBulkBtn) {
                    processBulkBtn.addEventListener('click', function () {
                        var arVal = bulkFields[0].text.value;
                        var trVal = bulkFields[1].text.value;
                        var tlVal = bulkFields[2].text.value;
                        var enVal = bulkFields[3].text.value;

                        var arEmpty = arVal.trim() === '';
                        var trEmpty = trVal.trim() === '';
                        var tlEmpty = tlVal.trim() === '';
                        var enEmpty = enVal.trim() === '';

                        if (arEmpty && trEmpty && tlEmpty && enEmpty) {
                            alert('Please paste some text first.');
                            return;
                        }

                        var arLines = arEmpty ? [] : arVal.split('\n');
                        var trLines = trEmpty ? [] : trVal.split('\n');
                        var tlLines = tlEmpty ? [] : tlVal.split('\n');
                        var enLines = enEmpty ? [] : enVal.split('\n');
                        var maxLines = Math.max(arLines.length, trLines.length, tlLines.length, enLines.length);
                        var added = 0;

                        for (var i = 0; i < maxLines; i++) {
                            var ar = arEmpty ? '' : (arLines[i] || '').trim();
                            var tr = trEmpty ? '' : (trLines[i] || '').trim();
                            var tl = tlEmpty ? '' : (tlLines[i] || '').trim();
                            var en = enEmpty ? '' : (enLines[i] || '').trim();

                            if (i === maxLines - 1 && !ar && !tr && !tl && !en) continue;

                            state.rows.push({
                                _key: 'new-' + (state.nextKey++),
                                id: null,
                                language_title: defaultTitle,
                                arabic: ar,
                                transliteration: tr,
                                translation: tl,
                                english: en,
                                is_visible: 1,
                                editing: false
                            });
                            added++;
                        }

                        if (added === 0) {
                            alert('No lines to add.');
                            return;
                        }

                        state.dirty = true;
                        bulkFields.forEach(function (field) {
                            if (field.text) field.text.value = '';
                            syncGutter(field);
                        });
                        renderGrid();
                        updateUI();
                        var lastRow = gridBody.querySelector('tr[data-key]:last-child');
                        if (lastRow) lastRow.scrollIntoView({ block: 'nearest' });
                    });
                }

                function saveAllContent() {
                    if (!state.dirty || state.saving) return;
                    state.saving = true;
                    updateUI();

                    var payload = {
                        rows: state.rows.map(function (r) {
                            return {
                                id: r.id || null,
                                language_title: r.language_title || null,
                                arabic: r.arabic,
                                translation: r.translation,
                                transliteration: r.transliteration,
                                english: r.english,
                                is_visible: Number(r.is_visible) ? 1 : 0
                            };
                        }),
                        deleted_ids: state.deletedIds
                    };

                    fetch(batchSaveUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify(payload)
                    }).then(function (res) {
                        return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                    }).then(function (result) {
                        if (!result.ok) {
                            var msg = result.data && result.data.message ? result.data.message : 'Save failed.';
                            if (result.data && result.data.errors) {
                                msg += '\n' + Object.keys(result.data.errors).map(function (k) { return result.data.errors[k].join(' '); }).join('\n');
                            }
                            throw new Error(msg);
                        }
                        state.rows = normalizeRows(result.data.rows);
                        state.deletedIds = [];
                        state.dirty = false;
                        renderGrid();
                        if (metaIsTrans) {
                            metaIsTrans.checked = Number(result.data.is_trans) === 1;
                        }
                        flash('Content saved (' + result.data.count + ' row' + (result.data.count === 1 ? '' : 's') + ').');
                    }).catch(function (err) {
                        alert('Could not save content: ' + err.message);
                    }).finally(function () {
                        state.saving = false;
                        updateUI();
                    });
                }

                if (saveBtn) saveBtn.addEventListener('click', saveAllContent);

                window.addEventListener('beforeunload', function (event) {
                    if (state.dirty || state.saving || metaDirty) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });

                renderGrid();
                updateUI();
            }
        })();
    </script>
@endpush
