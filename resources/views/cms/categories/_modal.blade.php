@push('modals')
    <div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="categoryForm" method="POST" action="{{ route('admin.cms.categories.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="categoryModalTitle">Add Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Parent category</label>
                                <select class="form-select" name="parent_id">
                                    <option value="">— No parent (root category) —</option>
                                    @foreach ($allCategories as $option)
                                        <option value="{{ $option->id }}">{{ $option->lang_name }} (#{{ $option->id }}, {{ $option->language_code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Language *</label>
                                <select class="form-select" name="language_code" required>
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->code }}">{{ $language->name }} ({{ $language->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Category type *</label>
                                <div class="type-picker">
                                    <label class="type-option" data-type="folder">
                                        <input type="radio" name="is_last_level" value="0">
                                        <span class="type-option-icon folder"><i class="bi bi-folder2"></i></span>
                                        <span>
                                            <strong>Folder</strong>
                                            <small>Holds sub-categories. Open it to browse its children.</small>
                                        </span>
                                    </label>
                                    <label class="type-option" data-type="leaf">
                                        <input type="radio" name="is_last_level" value="1" checked>
                                        <span class="type-option-icon leaf"><i class="bi bi-file-earmark-text"></i></span>
                                        <span>
                                            <strong>Content Leaf</strong>
                                            <small>Holds dua lines with Arabic, translation and media.</small>
                                        </span>
                                    </label>
                                </div>
                                <div class="form-text">A leaf opens the Content / Media editor. A folder opens the next level list.</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Name (language) *</label>
                                <input class="form-control" type="text" name="lang_name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">English name</label>
                                <input class="form-control" type="text" name="english_name">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Has transliteration?</label>
                                <select class="form-select" name="is_trans">
                                    <option value="0">No</option>
                                    <option value="1">Yes</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Related 1 (category ID)</label>
                                <input class="form-control" type="number" name="related1">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Related 2 (category ID)</label>
                                <input class="form-control" type="number" name="related2">
                            </div>

                            <div class="col-12" id="categoryMediaFields">
                                <div class="section-title mb-2 pt-2 border-top">Media &amp; labels</div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Audio URL (remote)</label>
                                        <input class="form-control" type="text" name="audio_url" placeholder="https://...mp3">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Video URL (remote)</label>
                                        <input class="form-control" type="text" name="video_url" placeholder="https://...">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Duas URL</label>
                                        <input class="form-control" type="text" name="duas_url">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Local audio URL</label>
                                        <input class="form-control" type="text" name="local_audio_url">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Local video URL</label>
                                        <input class="form-control" type="text" name="local_video_url">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Notify Hijri date</label>
                                        <input class="form-control" type="text" name="notify_hijri_date" placeholder="e.g. 10-1" data-hijri-input>
                                        <div class="form-text" data-hijri-preview></div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Label 1</label>
                                        <input class="form-control" type="text" name="label1">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Label 2</label>
                                        <input class="form-control" type="text" name="label2">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Reuse content from (ID)</label>
                                        <input class="form-control" type="number" name="content_source_id" placeholder="Category ID">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Category</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var storeUrl = @json(route('admin.cms.categories.store'));
            var baseUrl = @json(url('/admin/cms/categories'));
            var modalEl = document.getElementById('categoryModal');
            var form = document.getElementById('categoryForm');

            function syncTypeUI() {
                var checked = form.querySelector('input[name="is_last_level"]:checked');
                var isLeaf = checked && checked.value === '1';
                form.querySelectorAll('.type-option').forEach(function (option) {
                    var input = option.querySelector('input[name="is_last_level"]');
                    option.classList.toggle('active', input && input.checked);
                });
                var media = document.getElementById('categoryMediaFields');
                if (media) media.classList.toggle('d-none', !isLeaf);
            }

            function syncHijriPreview() {
                var input = form.querySelector('[data-hijri-input]');
                var preview = form.querySelector('[data-hijri-preview]');
                if (!input || !preview) return;
                var text = window.islamicDateLabel ? window.islamicDateLabel(input.value) : '';
                preview.textContent = text ? ('Shows as: ' + text) : '';
            }

            form.querySelectorAll('input[name="is_last_level"]').forEach(function (radio) {
                radio.addEventListener('change', syncTypeUI);
            });
            form.querySelector('[data-hijri-input]').addEventListener('input', syncHijriPreview);
            if (modalEl) {
                modalEl.addEventListener('shown.bs.modal', function () {
                    syncTypeUI();
                    syncHijriPreview();
                });
            }

            document.querySelectorAll('.btn-cat-add').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    openEditor({
                        modal: 'categoryModal',
                        form: 'categoryForm',
                        titleId: 'categoryModalTitle',
                        title: 'Add Category',
                        action: storeUrl,
                        method: 'POST',
                        defaults: {
                            parent_id: btn.getAttribute('data-parent') || '',
                            language_code: btn.getAttribute('data-lang') || '',
                            is_trans: '0'
                        },
                        submitText: 'Create Category'
                    });
                    syncTypeUI();
                    syncHijriPreview();
                });
            });

            document.querySelectorAll('.btn-cat-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var cat = JSON.parse(btn.getAttribute('data-cat'));
                    openEditor({
                        modal: 'categoryModal',
                        form: 'categoryForm',
                        titleId: 'categoryModalTitle',
                        title: 'Edit Category #' + cat.id,
                        action: baseUrl + '/' + cat.id,
                        method: 'PUT',
                        data: cat,
                        submitText: 'Save Changes'
                    });
                    syncTypeUI();
                    syncHijriPreview();
                });
            });
        })();
    </script>
@endpush
