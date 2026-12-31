@extends('layouts.admin')

@section('title', 'Slugs')

@section('content')
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-link-45deg me-1"></i> Category Slugs</span>
            <span class="badge badge-soft">{{ $categories->total() }} categories</span>
            <form class="ms-auto d-flex flex-wrap flex-lg-nowrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.slugs.index') }}">
                <input class="form-control form-control-sm min-w-220" type="search" name="q" value="{{ $search }}" placeholder="Search name, slug or ID…">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Search</button>
                @if ($search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.slugs.index') }}">Clear</a>
                @endif
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Category</th>
                    <th>Leaf</th>
                    <th>Slug</th>
                    <th class="text-end">Save</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td class="text-muted">{{ $category->id }}</td>
                        <td>
                            <div class="fw-semibold lang-gu">{{ $category->lang_name }}</div>
                            @if ($category->english_name)
                                <div class="small text-muted">{{ $category->english_name }}</div>
                            @endif
                        </td>
                        <td>{{ (int) $category->is_last_level === 1 ? 'Leaf' : 'Folder' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.cms.slugs.update', $category->id) }}" class="d-flex gap-2">
                                @csrf
                                @method('PUT')
                                <input class="form-control form-control-sm" type="text" name="slug" value="{{ $category->slug }}" placeholder="e.g. ziyarat-ashura">
                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                            </form>
                        </td>
                        <td class="text-end small text-muted">
                            @if ($category->slug)
                                <code>{{ $category->slug }}</code>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No categories found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($categories->hasPages())
            <div class="card-body border-top">{{ $categories->links() }}</div>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-arrow-repeat me-1"></i> Retired Slugs</span>
            <span class="badge badge-soft">{{ $retiredSlugs->count() }} total</span>
            <button type="button" class="btn btn-sm btn-primary ms-auto" id="addRetiredBtn">
                <i class="bi bi-plus-lg"></i> Add Retired Slug
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>Old Slug</th>
                    <th>Points to category</th>
                    <th>Retired at</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($retiredSlugs as $retired)
                    <tr>
                        <td><code>{{ $retired->slug }}</code></td>
                        <td>
                            <a href="{{ route('admin.cms.categories.show', $retired->category_id) }}" class="text-decoration-none">#{{ $retired->category_id }}</a>
                            <span class="small text-muted">{{ $retired->category_en ?: $retired->category_gu }}</span>
                        </td>
                        <td class="small text-muted">{{ $retired->created_at }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.cms.slugs.retired.destroy', $retired->slug) }}" data-confirm="Remove retired slug '{{ $retired->slug }}'?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">No retired slugs.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="retiredSlugModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('admin.cms.slugs.retired.store') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Add Retired Slug</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Old slug *</label>
                            <input class="form-control" type="text" name="slug" required placeholder="e.g. old-ziyarat-link">
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Redirects to category *</label>
                            <select class="form-select" name="category_id" required>
                                <option value="">Choose category…</option>
                                @foreach ($allCategories as $category)
                                    <option value="{{ $category->id }}">{{ $category->english_name ?: $category->lang_name }} (#{{ $category->id }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Retired Slug</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var btn = document.getElementById('addRetiredBtn');
            if (btn) {
                btn.addEventListener('click', function () {
                    if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(document.getElementById('retiredSlugModal')).show();
                });
            }
        })();
    </script>
@endpush
