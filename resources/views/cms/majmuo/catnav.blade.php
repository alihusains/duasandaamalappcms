@extends('layouts.admin')

@section('title', 'Majmuo Categories')

@section('content')
    @include('cms.majmuo._nav', ['stats' => $stats])

    <ul class="nav nav-underline mb-3 gap-1">
        <li class="nav-item">
            <a class="nav-link active" href="{{ route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => $lc]) }}">
                <i class="bi bi-layout-three-columns me-1"></i> Browse &amp; add
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('admin.cms.majmuo.categories.moves') }}">
                <i class="bi bi-clock-history me-1"></i> Move history
            </a>
        </li>
    </ul>

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
            <div class="empty-icon"><i class="bi bi-folder-symlink"></i></div>
            <div class="flex-grow-1">
                <div class="fw-bold">Bring majmuo folders into the app</div>
                <div class="text-muted small">Navigate the <strong>app</strong> side to the folder where the new folder should live, then drag a
                    <strong>majmuo.com</strong> folder onto that spot — it is placed exactly there, as a sibling at the drop position.
                    On phones, tap a majmuo folder first, then tap <strong>Add here</strong>. Drag the <i class="bi bi-arrow-down-up"></i> grip
                    on app rows to re-sort them. Use the <i class="bi bi-chevron-right"></i> arrow to go inside a folder.</div>
            </div>
        </div>
    </div>

    <div class="alert alert-light border d-none align-items-center gap-2 py-2 small" id="catSelectionBar">
        <i class="bi bi-hand-index"></i>
        <span>Selected: <strong id="catSelectionName"></strong> — tap <strong>Add here</strong> on an app folder.</span>
        <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="catSelectionClear">Clear</button>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header py-2 d-flex align-items-center gap-2">
                    <i class="bi bi-cloud-download"></i>
                    <span class="fw-semibold">majmuo.com folders</span>
                    <span class="badge badge-soft ms-auto">majmuo</span>
                </div>
                <div class="card-body p-0" style="max-height: 70vh; overflow-y: auto;">
                    <nav aria-label="breadcrumb" class="px-3 pt-2">
                        <ol class="breadcrumb small mb-2">
                            <li class="breadcrumb-item">
                                <a href="{{ route('admin.cms.majmuo.categories', ['ml' => 0, 'lc' => $lc]) }}"><i class="bi bi-house-door"></i> Root</a>
                            </li>
                            @foreach ($majmuoBreadcrumb as $i => $crumb)
                                @php
                                    $crumbName = $crumb->cat_name ?: ($crumb->cat_name_en ?: 'Cat #'.$crumb->cat_id);
                                @endphp
                                @if ($i === count($majmuoBreadcrumb) - 1)
                                    <li class="breadcrumb-item active" aria-current="page">{{ $crumbName }}</li>
                                @else
                                    <li class="breadcrumb-item">
                                        <a href="{{ route('admin.cms.majmuo.categories', ['ml' => $crumb->cat_id, 'lc' => $lc]) }}">{{ $crumbName }}</a>
                                    </li>
                                @endif
                            @endforeach
                        </ol>
                    </nav>

                    @if ($majmuoFolders->isEmpty())
                        <div class="alert alert-info small m-3">
                            <i class="bi bi-info-circle me-1"></i>
                            @if ($ml === 0)
                                The majmuo category mirror is empty. Run <code>php artisan majmuo:sync</code> to download it from majmuo.com.
                            @else
                                This majmuo folder has no sub-folders. Drag it onto an app folder to add it with its duas.
                            @endif
                        </div>
                    @else
                        <div class="list-group list-group-flush" id="catMajmuoList">
                            @foreach ($majmuoFolders as $folder)
                                @php
                                    $added = in_array((int) $folder->cat_id, $addedMajmuoIds, true);
                                    $folderName = $folder->cat_name ?: ($folder->cat_name_en ?: 'Cat #'.$folder->cat_id);
                                @endphp
                                <div class="list-group-item d-flex align-items-center gap-2 py-3 cat-left-row {{ $added ? '' : 'cat-draggable' }}"
                                     @unless ($added) draggable="true" @endunless
                                     data-majmuo-cat="{{ $folder->cat_id }}"
                                     data-name="{{ $folderName }}">
                                    <i class="bi {{ $added ? 'bi-folder-check text-success' : 'bi-folder2 text-warning' }} fs-5"></i>
                                    <span class="flex-grow-1" style="min-width: 0;">
                                        <span class="lang-gu fw-semibold d-block">{{ $folderName }}</span>
                                        @if ($folder->cat_name_en && $folder->cat_name_en !== $folder->cat_name)
                                            <span class="small text-muted">{{ $folder->cat_name_en }}</span>
                                        @endif
                                    </span>
                                    <span class="text-end">
                                        @if ($folder->dua_count > 0)
                                            <span class="badge badge-soft d-block">{{ $folder->dua_count }} dua(s)</span>
                                        @endif
                                        @if ($folder->subtree_count > 0)
                                            <span class="badge badge-soft d-block">{{ $folder->subtree_count }} sub-folder(s)</span>
                                        @endif
                                        @if ($added)
                                            <span class="badge text-bg-success d-block mt-1"><i class="bi bi-check2 me-1"></i>Added</span>
                                        @endif
                                    </span>
                                    @if ($folder->subtree_count > 0)
                                        <a href="{{ route('admin.cms.majmuo.categories', ['ml' => $folder->cat_id, 'lc' => $lc]) }}"
                                           class="btn btn-sm btn-light border cat-open" aria-label="Open {{ $folderName }}">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header py-2 d-flex align-items-center gap-2">
                    <i class="bi bi-phone"></i>
                    <span class="fw-semibold">DNA app folders</span>
                    <span class="badge badge-soft ms-auto">app</span>
                </div>
                <div class="card-body p-0" style="max-height: 70vh; overflow-y: auto;">
                    <nav aria-label="breadcrumb" class="px-3 pt-2">
                        <ol class="breadcrumb small mb-2">
                            <li class="breadcrumb-item">
                                <a href="{{ route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => 0]) }}"><i class="bi bi-house-door"></i> App home</a>
                            </li>
                            @foreach ($breadcrumb as $i => $crumb)
                                @php $crumbName = trim((string) ($crumb->lang_name ?: $crumb->english_name)) ?: 'Category'; @endphp
                                @if ($i === count($breadcrumb) - 1)
                                    <li class="breadcrumb-item active" aria-current="page">{{ $crumbName }}</li>
                                @else
                                    <li class="breadcrumb-item">
                                        <a href="{{ route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => $crumb->id]) }}">{{ $crumbName }}</a>
                                    </li>
                                @endif
                            @endforeach
                        </ol>
                    </nav>

                    <div class="list-group list-group-flush" id="catLocalList">
                        @php
                            $currentLabel = 'App home (top level)';
                            foreach ($breadcrumb as $crumb) {
                                $currentLabel = trim((string) ($crumb->lang_name ?: $crumb->english_name)) ?: $currentLabel;
                            }
                        @endphp
                        <div class="list-group-item d-flex align-items-center gap-2 py-3 cat-right-row" data-before="" data-name="{{ $currentLabel }}">
                            <i class="bi bi-geo-alt text-primary fs-5"></i>
                            <span class="flex-grow-1">
                                <span class="fw-semibold">Add at end of: {{ $currentLabel }}</span>
                            </span>
                            <button type="button" class="btn btn-sm btn-success d-none cat-add-here">
                                <i class="bi bi-arrow-down-circle me-1"></i> Add here
                            </button>
                        </div>
                        <div id="catSortableList">
                            @foreach ($folders as $folder)
                                @php $folderName = trim((string) ($folder->lang_name ?: $folder->english_name)) ?: 'Category'; @endphp
                                <div class="list-group-item d-flex align-items-center gap-2 py-3 cat-right-row" data-before="{{ $folder->id }}" data-name="{{ $folderName }}">
                                    <span class="cat-grip" title="Drag to re-sort"><i class="bi bi-arrow-down-up"></i></span>
                                    <i class="bi bi-folder2 text-warning fs-5"></i>
                                    <span class="flex-grow-1" style="min-width: 0;">
                                        <span class="lang-gu fw-semibold d-block">{{ $folderName }}</span>
                                        @if ($folder->english_name && $folder->english_name !== $folder->lang_name)
                                            <span class="small text-muted">{{ $folder->english_name }}</span>
                                        @endif
                                    </span>
                                    <span class="text-end text-muted small">
                                        @if ($folder->child_count > 0)
                                            <span class="badge badge-soft d-block">{{ $folder->child_count }} folder(s)</span>
                                        @endif
                                        @if ($folder->item_count > 0)
                                            <span class="badge badge-soft d-block">{{ $folder->item_count }} item(s)</span>
                                        @endif
                                    </span>
                                    <button type="button" class="btn btn-sm btn-success d-none cat-add-here">
                                        <i class="bi bi-arrow-down-circle me-1"></i> Add here
                                    </button>
                                    @if ($folder->child_count > 0)
                                        <a href="{{ route('admin.cms.majmuo.categories', ['ml' => $ml, 'lc' => $folder->id]) }}"
                                           class="btn btn-sm btn-light border cat-open" aria-label="Open {{ $folderName }}">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if ($folders->isEmpty())
                            <div class="alert alert-info small m-3 mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                This folder is empty — new folders will be added directly inside it.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.cms.majmuo.categories.import') }}" id="catMoveForm" class="d-none">
        @csrf
        <input type="hidden" name="majmuo_cat_id" id="catMoveMajmuoId" value="">
        <input type="hidden" name="local_category_id" id="catMoveLocalId" value="">
        <input type="hidden" name="before_category_id" id="catMoveBeforeId" value="">
        <input type="hidden" name="ml" value="{{ $ml }}">
    </form>
    <form method="POST" action="{{ route('admin.cms.majmuo.categories.reorder') }}" id="catReorderForm" class="d-none">
        @csrf
        <input type="hidden" name="lc" value="{{ $lc }}">
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('catMoveForm');
            var majmuoInput = document.getElementById('catMoveMajmuoId');
            var localInput = document.getElementById('catMoveLocalId');
            var beforeInput = document.getElementById('catMoveBeforeId');
            var selectedBar = document.getElementById('catSelectionBar');
            var selectedName = document.getElementById('catSelectionName');
            var selectedMajmuoId = 0;
            var dragging = false;
            var currentLc = {{ $lc }};

            // Destination is always the folder currently open on the right;
            // beforeId controls where among its children the new folder lands.
            function submitMove(majmuoId, beforeId) {
                majmuoInput.value = majmuoId;
                localInput.value = currentLc;
                beforeInput.value = beforeId || '';
                form.submit();
            }

            // Drag & drop (desktop)
            document.querySelectorAll('.cat-draggable').forEach(function (row) {
                row.addEventListener('dragstart', function (e) {
                    dragging = true;
                    e.dataTransfer.setData('text/plain', row.dataset.majmuoCat);
                    e.dataTransfer.effectAllowed = 'copy';
                    row.classList.add('opacity-50');
                    if (window.catSortable) window.catSortable.option('disabled', true);
                });
                row.addEventListener('dragend', function () {
                    dragging = false;
                    row.classList.remove('opacity-50');
                    if (window.catSortable) window.catSortable.option('disabled', false);
                    document.querySelectorAll('.cat-right-row').forEach(function (target) {
                        target.classList.remove('cat-drop-before');
                    });
                });
            });

            document.querySelectorAll('.cat-right-row').forEach(function (target) {
                target.addEventListener('dragover', function (e) {
                    if (!dragging) return;
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'copy';
                    target.classList.add('cat-drop-before');
                });
                target.addEventListener('dragleave', function () {
                    target.classList.remove('cat-drop-before');
                });
                target.addEventListener('drop', function (e) {
                    e.preventDefault();
                    target.classList.remove('cat-drop-before');
                    var majmuoId = e.dataTransfer.getData('text/plain');
                    if (majmuoId) {
                        submitMove(majmuoId, target.dataset.before);
                    }
                });
            });

            // Re-sort app folders by dragging the grip (SortableJS)
            var sortList = document.getElementById('catSortableList');
            if (window.Sortable && sortList) {
                window.catSortable = new Sortable(sortList, {
                    handle: '.cat-grip',
                    animation: 150,
                    ghostClass: 'cat-sort-ghost',
                    onEnd: function () {
                        var reorder = document.getElementById('catReorderForm');
                        reorder.querySelectorAll('input[name="order[]"]').forEach(function (i) { i.remove(); });
                        document.querySelectorAll('#catSortableList .cat-right-row').forEach(function (row) {
                            var input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = 'order[]';
                            input.value = row.dataset.before;
                            reorder.appendChild(input);
                        });
                        reorder.submit();
                    }
                });
            }

            // Tap-to-select (phones)
            function setSelected(id, name) {
                selectedMajmuoId = id;
                selectedName.textContent = name;
                selectedBar.classList.remove('d-none');
                selectedBar.classList.add('d-flex');
                document.querySelectorAll('.cat-left-row').forEach(function (row) {
                    row.classList.toggle('cat-selected', String(id) === row.dataset.majmuoCat);
                });
                document.querySelectorAll('.cat-add-here').forEach(function (btn) {
                    btn.classList.toggle('d-none', !id);
                });
            }

            document.querySelectorAll('.cat-left-row').forEach(function (row) {
                row.addEventListener('click', function () {
                    if (row.dataset.majmuoCat && !row.querySelector('.badge.text-bg-success')) {
                        setSelected(row.dataset.majmuoCat, row.dataset.name);
                    }
                });
            });

            document.getElementById('catSelectionClear').addEventListener('click', function () {
                setSelected(0, '');
            });

            document.querySelectorAll('.cat-add-here').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (selectedMajmuoId) {
                        submitMove(selectedMajmuoId, btn.closest('.cat-right-row').dataset.before);
                    }
                });
            });

        })();
    </script>
@endpush

@push('styles')
    <style>
        .cat-draggable { cursor: grab; }
        .cat-left-row.cat-selected { background: #eef4ff; box-shadow: inset 0 0 0 2px #2f6fde; border-radius: 6px; }
        .cat-drop-before { box-shadow: inset 0 3px 0 0 #2f6fde; }
        .cat-sort-ghost { opacity: .45; background: #eef4ff; }
        .cat-grip { cursor: grab; color: #9aa8bf; padding: 0 2px; touch-action: none; }
    </style>
@endpush