@extends('layouts.admin')

@section('title', 'Languages')

@section('content')
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <span><i class="bi bi-translate me-1"></i> Languages</span>
            <span class="badge badge-soft">{{ $languages->count() }} total</span>
            <button type="button" class="btn btn-sm btn-primary ms-auto" id="addLanguageBtn">
                <i class="bi bi-plus-lg"></i> Add Language
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Code</th>
                    <th>Name</th>
                    <th>RTL</th>
                    <th>Categories</th>
                    <th>Events</th>
                    <th>Quran translations</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($languages as $language)
                    <tr>
                        <td class="text-muted">{{ $language->id }}</td>
                        <td><span class="badge badge-soft">{{ $language->code }}</span></td>
                        <td class="fw-semibold">{{ $language->name }}</td>
                        <td>{{ (int) $language->is_rtl === 1 ? 'Yes' : 'No' }}</td>
                        <td>{{ $usage['categories'][$language->code] ?? 0 }}</td>
                        <td>{{ $usage['events'][$language->code] ?? 0 }}</td>
                        <td>{{ $usage['quran_translations'][$language->code] ?? 0 }}</td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-language-edit"
                                        data-language="{{ json_encode($language) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.cms.languages.destroy', $language->id) }}" data-confirm="Delete language '{{ $language->name }}'?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="languageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="languageForm" method="POST" action="{{ route('admin.cms.languages.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="languageModalTitle">Add Language</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Code *</label>
                            <input class="form-control" type="text" name="code" required placeholder="e.g. hi">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Name *</label>
                            <input class="form-control" type="text" name="name" required placeholder="e.g. Hindi">
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Right to left (RTL)?</label>
                            <select class="form-select" name="is_rtl">
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Language</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var storeUrl = @json(route('admin.cms.languages.store'));
            var baseUrl = @json(url('/admin/cms/languages'));

            document.getElementById('addLanguageBtn').addEventListener('click', function () {
                openEditor({
                    modal: 'languageModal',
                    form: 'languageForm',
                    titleId: 'languageModalTitle',
                    title: 'Add Language',
                    action: storeUrl,
                    method: 'POST',
                    defaults: { is_rtl: '0' },
                    submitText: 'Create Language'
                });
            });

            document.querySelectorAll('.btn-language-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var language = JSON.parse(btn.getAttribute('data-language'));
                    openEditor({
                        modal: 'languageModal',
                        form: 'languageForm',
                        titleId: 'languageModalTitle',
                        title: 'Edit Language #' + language.id,
                        action: baseUrl + '/' + language.id,
                        method: 'PUT',
                        data: language,
                        submitText: 'Save Changes'
                    });
                });
            });
        })();
    </script>
@endpush
