@extends('layouts.admin')

@section('title', 'Recordings')

@section('content')
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-vinyl me-1"></i> Recordings</span>
            <span class="badge badge-soft">{{ $items->total() }} total</span>
            <form class="ms-auto d-flex flex-wrap flex-lg-nowrap align-items-center gap-2" method="GET" action="{{ route('admin.cms.recordings.index') }}">
                <input class="form-control form-control-sm min-w-220" type="search" name="q" value="{{ $search }}" placeholder="Search category, reciter, label or URL…">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
                @if ($search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.recordings.index') }}">Clear</a>
                @endif
            </form>
            <button type="button" class="btn btn-sm btn-primary" id="addRecordingBtn">
                <i class="bi bi-plus-lg"></i> Add Recording
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Category</th>
                    <th>Label</th>
                    <th>Reciter</th>
                    <th>Audio URL</th>
                    <th>Seq</th>
                    <th>Primary</th>
                    <th>Visible</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td class="text-muted">{{ $item->id }}</td>
                        <td>
                            <a href="{{ route('admin.cms.categories.show', $item->category_id) }}" class="fw-semibold text-decoration-none">
                                #{{ $item->category_id }}
                            </a>
                            <div class="small text-muted">{{ $item->category_en ?: $item->category_gu }}</div>
                        </td>
                        <td class="lang-gu">{{ $item->label ?: '—' }}</td>
                        <td>{{ $item->reciter ?: '—' }}</td>
                        <td class="small">
                            <a href="{{ $item->audio_url }}" target="_blank" rel="noopener" class="d-inline-block text-truncate" style="max-width: 220px;" title="{{ $item->audio_url }}">{{ $item->audio_url }}</a>
                        </td>
                        <td>{{ $item->sequence }}</td>
                        <td>
                            <span class="badge {{ (int) $item->is_primary === 1 ? 'text-bg-info' : 'text-bg-light' }}">
                                {{ (int) $item->is_primary === 1 ? 'Primary' : '—' }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ (int) $item->is_visible === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $item->is_visible === 1 ? 'Yes' : 'No' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-recording-edit"
                                        data-recording="{{ json_encode($item) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.cms.recordings.destroy', $item->id) }}" data-confirm="Delete this recording?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No extra recordings yet. Add one for an alternate reciter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($items->hasPages())
            <div class="card-body border-top">{{ $items->links() }}</div>
        @endif
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="recordingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="recordingForm" method="POST" action="{{ route('admin.cms.recordings.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="recordingModalTitle">Add Recording</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Category *</label>
                                <input class="form-control" list="recordingCategoryList" id="recordingCategoryPicker" placeholder="Search category by name or ID…" autocomplete="off">
                                <datalist id="recordingCategoryList">
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->id }}">{{ $category->english_name ?: $category->lang_name }} ({{ $category->id }})</option>
                                    @endforeach
                                </datalist>
                                <input class="form-control mt-2" type="number" name="category_id" id="recordingCategoryId" required placeholder="Category ID">
                                <div class="form-text" id="recordingCategoryHint">Pick from the list or type a category ID.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Audio URL *</label>
                                <input class="form-control" type="text" name="audio_url" required placeholder="https://…mp3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Label</label>
                                <input class="form-control" type="text" name="label" placeholder="e.g. Arabic recitation">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Reciter</label>
                                <input class="form-control" type="text" name="reciter" placeholder="e.g. Ali Fani">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Duration (ms)</label>
                                <input class="form-control" type="number" name="duration_ms" min="0">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Primary?</label>
                                <select class="form-select" name="is_primary">
                                    <option value="0">No</option>
                                    <option value="1">Primary</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Visible</label>
                                <select class="form-select" name="is_visible">
                                    <option value="1">Visible</option>
                                    <option value="0">Hidden</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Recording</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var storeUrl = @json(route('admin.cms.recordings.store'));
            var baseUrl = @json(url('/admin/cms/recordings'));
            var picker = document.getElementById('recordingCategoryPicker');
            var categoryId = document.getElementById('recordingCategoryId');

            if (picker && categoryId) {
                picker.addEventListener('input', function () {
                    if (/^\d+$/.test(picker.value.trim())) categoryId.value = picker.value.trim();
                });
            }

            document.getElementById('addRecordingBtn').addEventListener('click', function () {
                openEditor({
                    modal: 'recordingModal',
                    form: 'recordingForm',
                    titleId: 'recordingModalTitle',
                    title: 'Add Recording',
                    action: storeUrl,
                    method: 'POST',
                    defaults: { is_visible: '1', is_primary: '0' },
                    submitText: 'Add Recording'
                });
                if (picker) picker.value = '';
            });

            document.querySelectorAll('.btn-recording-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var recording = JSON.parse(btn.getAttribute('data-recording'));
                    openEditor({
                        modal: 'recordingModal',
                        form: 'recordingForm',
                        titleId: 'recordingModalTitle',
                        title: 'Edit Recording #' + recording.id,
                        action: baseUrl + '/' + recording.id,
                        method: 'PUT',
                        data: recording,
                        submitText: 'Save Changes'
                    });
                    if (picker) picker.value = '';
                });
            });
        })();
    </script>
@endpush
