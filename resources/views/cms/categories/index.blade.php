@extends('layouts.admin')

@section('title', 'Categories & Duas')

@section('content')
    <nav aria-label="breadcrumb" class="cms-breadcrumb card mb-3">
        <ol class="breadcrumb mb-0 align-items-center">
            <li class="breadcrumb-item">
                <a href="{{ route('admin.cms.categories.index', ['lang' => $lang]) }}" class="text-decoration-none">
                    <i class="bi bi-house-door me-1"></i>Home
                </a>
            </li>
            @foreach ($breadcrumbs as $crumb)
                @if ($loop->last)
                    <li class="breadcrumb-item active" aria-current="page">{{ $crumb->english_name ?: $crumb->lang_name }}</li>
                @else
                    <li class="breadcrumb-item">
                        <a href="{{ route('admin.cms.categories.index', ['parent' => $crumb->id, 'lang' => $crumb->language_code]) }}" class="text-decoration-none">
                            {{ $crumb->english_name ?: $crumb->lang_name }}
                        </a>
                    </li>
                @endif
            @endforeach
        </ol>
    </nav>

    <div class="cms-toolbar d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div>
            <h4 class="mb-1 fw-bold">
                @if ($search !== '')
                    Search Results
                @else
                    {{ $currentCategory ? (($currentCategory->english_name ?: $currentCategory->lang_name) . ' Contents') : 'Root Categories' }}
                @endif
            </h4>
            <div class="text-muted small d-flex flex-wrap align-items-center gap-2">
                @if ($search !== '')
                    <span>{{ $categories->count() }} {{ $categories->count() === 1 ? 'category' : 'categories' }} &middot; {{ $duaResults->count() }} {{ $duaResults->count() === 1 ? 'dua' : 'duas' }} for "{{ $search }}"</span>
                @else
                <span>{{ $categories->count() }} {{ $categories->count() === 1 ? 'category' : 'categories' }}</span>
                @endif
                @if ($currentCategory && $search === '')
                    <span class="badge badge-soft">#{{ $currentCategory->id }}</span>
                    <span class="type-pill {{ $categories->count() === 0 && (int) $currentCategory->is_last_level === 1 ? 'leaf' : 'folder' }}">
                        <i class="bi {{ $categories->count() === 0 && (int) $currentCategory->is_last_level === 1 ? 'bi-file-earmark-text' : 'bi-folder2' }}"></i>
                        {{ $categories->count() === 0 && (int) $currentCategory->is_last_level === 1 ? 'Content Leaf' : 'Folder' }}
                    </span>
                    <a href="{{ route('admin.cms.categories.show', $currentCategory->id) }}" class="text-decoration-none">
                        Open category <i class="bi bi-arrow-right-short"></i>
                    </a>
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0" style="max-width: 100%;">
            <form method="GET" action="{{ route('admin.cms.categories.index') }}" class="d-flex align-items-center" role="search">
                <input type="hidden" name="lang" value="{{ $lang }}">
                <div class="input-group input-group-sm" style="width: 100%; max-width: 300px;">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" name="q" value="{{ $search }}" placeholder="Search by ID, English or Gujarati name" aria-label="Search categories and duas">
                    @if ($search !== '')
                        <a href="{{ route('admin.cms.categories.index', ['lang' => $lang]) }}" class="btn btn-outline-secondary" title="Clear search"><i class="bi bi-x-lg"></i></a>
                    @endif
                    <button class="btn btn-primary" type="submit">Search</button>
                </div>
            </form>
            <div class="lang-switch lang-scroll d-flex align-items-center gap-2 min-w-0">
                <span class="small text-muted fw-semibold text-uppercase">Language</span>
                <div class="btn-group btn-group-sm" role="group" aria-label="Working language">
                    @foreach ($languages as $language)
                        <a class="btn {{ $lang === $language->code ? 'btn-primary' : 'btn-outline-secondary' }}"
                           href="{{ route('admin.cms.categories.index', ['lang' => $language->code]) }}">
                            {{ $language->name }} ({{ $language->code }})
                        </a>
                    @endforeach
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-success btn-cat-add" data-parent="{{ $currentCategory->id ?? '' }}" data-lang="{{ $lang }}">
                <i class="bi bi-plus-lg"></i> {{ $currentCategory ? 'Add Sub-category' : 'Add Root Category' }}
            </button>
        </div>
    </div>

    @if ($search !== '')
        <div class="card category-card mb-3">
            <div class="card-header d-flex align-items-center gap-2">
                <span><i class="bi bi-diagram-3 me-1"></i> Categories ({{ $categories->count() }})</span>
            </div>
            @if ($categories->count() === 0)
                <div class="card-body text-muted small">No categories match "{{ $search }}".</div>
            @else
                <div class="table-responsive">
                    <table class="table category-table align-middle mb-0">
                        <thead>
                        <tr>
                            <th style="width:36px;"></th>
                            <th>ID</th>
                            <th>Seq</th>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Items</th>
                            <th>Lang</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @include('cms.categories._rows', ['nodes' => $categories, 'itemCounts' => $itemCounts, 'childCounts' => $childCounts])
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card category-card">
            <div class="card-header d-flex align-items-center gap-2">
                <span><i class="bi bi-journal-text me-1"></i> Duas ({{ $duaResults->count() }})</span>
            </div>
            @if ($duaResults->count() === 0)
                <div class="card-body text-muted small">No duas match "{{ $search }}".</div>
            @else
                <div class="table-responsive">
                    <table class="table category-table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Category</th>
                            <th>Name</th>
                            <th>English</th>
                            <th>Lang</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($duaResults as $dua)
                            <tr>
                                <td class="text-muted small font-monospace">#{{ $dua->id }}</td>
                                <td>
                                    @if ($dua->category)
                                        <a href="{{ route('admin.cms.categories.show', $dua->category->id) }}" class="text-decoration-none">
                                            {{ $dua->category->english_name ?: $dua->category->lang_name }}
                                        </a>
                                        <span class="badge badge-soft">#{{ $dua->category->id }}</span>
                                    @else
                                        <span class="text-muted small">#{{ $dua->category_id }}</span>
                                    @endif
                                </td>
                                <td class="{{ ($dua->category->language_code ?? '') === 'gu' ? 'lang-gu' : '' }}">{{ \Illuminate\Support\Str::limit((string) $dua->language_title, 80) }}</td>
                                <td class="small text-muted">{{ \Illuminate\Support\Str::limit((string) $dua->english, 80) }}</td>
                                <td><span class="badge badge-soft font-monospace text-uppercase">{{ $dua->category->language_code ?? '' }}</span></td>
                                <td class="text-end">
                                    <a href="{{ route('admin.cms.categories.show', $dua->category_id) }}" class="btn btn-sm btn-open-content"><i class="bi bi-pencil-square"></i> Open</a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @else
    @if ($currentCategory && (int) $currentCategory->id === 769)
        <div class="card mb-3 border-primary">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <div class="stat-icon"><i class="bi bi-book"></i></div>
                <div>
                    <h5 class="mb-1 fw-bold">Quran Navigation Folder</h5>
                    <div class="text-muted small">This folder controls app navigation. Quran Ayahs and translations are managed under the <strong>Quran</strong> tab.</div>
                </div>
                <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-primary ms-lg-auto">
                    <i class="bi bi-journals me-1"></i> Open Quran CMS
                </a>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Surahwise</span><div class="stat-value">{{ $quranStats['surahs'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.index') }}">Open Surahs</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Juzwise</span><div class="stat-value">{{ $quranStats['juzs'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.juz.index') }}">Open Juz</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Pagewise</span><div class="stat-value">{{ $quranStats['pages'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.page.index') }}">Open Pages</a></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><span class="stat-label">Rukuwise</span><div class="stat-value">{{ $quranStats['rukus'] }}</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.ruku.index') }}">Open Ruku</a></div></div></div>
        </div>
    @endif

    @if ($categories->count() === 0)
        <div class="card">
            <div class="card-body text-center py-5">
                <div class="empty-icon mx-auto mb-3"><i class="bi bi-folder2-open"></i></div>
                <h6 class="fw-bold mb-1">No categories here yet</h6>
                <p class="text-muted small mb-3">
                    {{ $currentCategory ? 'This folder has no sub-categories.' : 'Create your first root category for ' . $lang . '.' }}
                </p>
                <button type="button" class="btn btn-sm btn-primary btn-cat-add" data-parent="{{ $currentCategory->id ?? '' }}" data-lang="{{ $lang }}">
                    <i class="bi bi-plus-lg"></i> Add Category
                </button>
            </div>
        </div>
    @else
        <div class="card category-card">
            <div class="table-responsive">
                <table class="table category-table align-middle mb-0">
                    <thead>
                    <tr>
                        <th style="width:36px;"></th>
                        <th>ID</th>
                        <th>Seq</th>
                        <th>Name ({{ $lang }})</th>
                        <th>Type</th>
                        <th>Items</th>
                        <th>Lang</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody class="sortable" data-reorder-url="{{ route('admin.cms.categories.reorder') }}">
                    @include('cms.categories._rows', ['nodes' => $categories, 'itemCounts' => $itemCounts, 'childCounts' => $childCounts])
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-muted small py-2">
                <i class="bi bi-grip-vertical me-1"></i> Drag the handle to reorder categories inside this folder. Reorder saves automatically.
            </div>
        </div>
    @endif
    @endif

    @include('cms.categories._modal')
@endsection
