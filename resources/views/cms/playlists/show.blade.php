@extends('layouts.admin')

@section('title', 'Playlist: '.$row->title)

@section('content')
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('admin.cms.playlists.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Playlists
            </a>
            <div>
                <div class="fw-semibold lang-gu">{{ $row->title }}</div>
                @if ($row->title_en)
                    <div class="small text-muted">{{ $row->title_en }} · <code>{{ $row->slug }}</code></div>
                @endif
            </div>
            <span class="badge badge-soft">{{ $items->count() }} tracks</span>
            <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="editPlaylistBtn"
                    data-playlist="{{ json_encode($row) }}">
                <i class="bi bi-pencil me-1"></i> Edit Playlist
            </button>
        </div>
        @if ($row->description)
            <div class="card-footer small text-muted">{{ $row->description }}</div>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-music-note-list me-1"></i> Tracks</span>
            <button type="button" class="btn btn-sm btn-primary ms-auto" id="addTrackBtn">
                <i class="bi bi-plus-lg"></i> Add Track
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>Seq</th>
                    <th>Title</th>
                    <th>Audio URL</th>
                    <th>Reciter</th>
                    <th>Source</th>
                    <th>Visible</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td class="text-muted">{{ $item->sequence }}</td>
                        <td>
                            <div class="fw-semibold lang-gu">{{ $item->title }}</div>
                            @if ($item->title_en)
                                <div class="small text-muted">{{ $item->title_en }}</div>
                            @endif
                        </td>
                        <td class="small">
                            <a href="{{ $item->audio_url }}" target="_blank" rel="noopener" class="d-inline-block text-truncate" style="max-width: 260px;" title="{{ $item->audio_url }}">
                                {{ $item->audio_url }}
                            </a>
                        </td>
                        <td class="small">{{ $item->reciter ?: '—' }}</td>
                        <td>
                            <span class="badge badge-soft">{{ $item->source_type }}</span>
                            @if ($item->source_id)
                                <span class="small text-muted">#{{ $item->source_id }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ (int) $item->is_visible === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $item->is_visible === 1 ? 'Yes' : 'No' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <form method="POST" action="{{ route('admin.cms.playlists.items.move', [$row->id, $item->id]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move up"><i class="bi bi-arrow-up"></i></button>
                                </form>
                                <form method="POST" action="{{ route('admin.cms.playlists.items.move', [$row->id, $item->id]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move down"><i class="bi bi-arrow-down"></i></button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-track-edit"
                                        data-item="{{ json_encode($item) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.cms.playlists.items.destroy', [$row->id, $item->id]) }}" data-confirm="Delete this track?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No tracks yet. Add a track to make this playlist playable.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="trackModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="trackForm" method="POST" action="{{ route('admin.cms.playlists.items.store', $row->id) }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="trackModalTitle">Add Track</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Pick existing content (optional)</label>
                                <input class="form-control" list="contentPickerList" id="contentPicker" placeholder="Search a category or surah with audio…">
                                <datalist id="contentPickerList"></datalist>
                                <div id="recordingChoices" class="d-flex flex-wrap gap-2 mt-2"></div>
                                <div class="form-text">Selecting content fills the fields below. If it has more than one recording, pick the artist here; you can add the same content again for another artist.</div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Source type *</label>
                                <select class="form-select" name="source_type" required>
                                    @foreach (\App\Services\PlaylistService::SOURCE_TYPES as $type)
                                        <option value="{{ $type }}">{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Source ID</label>
                                <input class="form-control" type="text" name="source_id" placeholder="category id / surah no.">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Reciter</label>
                                <input class="form-control" type="text" name="reciter" placeholder="e.g. Ali Fani">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Title (Gujarati) *</label>
                                <input class="form-control" type="text" name="title" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Title (English)</label>
                                <input class="form-control" type="text" name="title_en">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Audio URL *</label>
                                <input class="form-control" type="text" name="audio_url" required placeholder="https://…mp3">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>
                            <div class="col-md-4">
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
                        <button type="submit" class="btn btn-primary">Save Track</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var catalog = @json($catalog);
            var playlistId = @json($row->id);
            var storeUrl = @json(route('admin.cms.playlists.items.store', $row->id));
            var baseUrl = @json(url('/admin/cms/playlists/'.$row->id));

            var entries = [];
            (catalog.categories || []).forEach(function (cat) {
                entries.push({ key: 'cat:' + cat.id, source_type: 'category', source_id: String(cat.id), title: cat.title, title_en: cat.title_en, recordings: cat.recordings || [] });
            });
            (catalog.surahs || []).forEach(function (sura) {
                entries.push({ key: 'surah:' + sura.id, source_type: 'quran_sura', source_id: String(sura.id), title: sura.title, title_en: sura.title_en, recordings: sura.recordings || [] });
            });
            var byKey = {};
            entries.forEach(function (entry) { byKey[entry.key] = entry; });

            var list = document.getElementById('contentPickerList');
            entries.forEach(function (entry) {
                var option = document.createElement('option');
                option.value = entry.key;
                option.label = entry.title + (entry.title_en ? ' — ' + entry.title_en : '');
                list.appendChild(option);
            });

            var form = document.getElementById('trackForm');
            var picker = document.getElementById('contentPicker');
            var choices = document.getElementById('recordingChoices');

            function setField(name, value) {
                var field = form.querySelector('[name="' + name + '"]');
                if (field) field.value = (value === null || value === undefined) ? '' : value;
            }

            function renderRecordings(recordings) {
                choices.innerHTML = '';
                if (!recordings || recordings.length <= 1) return;
                recordings.forEach(function (rec) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn btn-sm btn-outline-secondary';
                    btn.textContent = rec.reciter || rec.label || 'Recording';
                    btn.addEventListener('click', function () {
                        setField('audio_url', rec.audio_url);
                        setField('reciter', rec.reciter || '');
                    });
                    choices.appendChild(btn);
                });
            }

            picker.addEventListener('change', function () {
                var entry = byKey[picker.value];
                if (!entry) return;
                setField('source_type', entry.source_type);
                setField('source_id', entry.source_id);
                setField('title', entry.title);
                setField('title_en', entry.title_en);
                if (entry.recordings.length) {
                    setField('audio_url', entry.recordings[0].audio_url);
                    setField('reciter', entry.recordings[0].reciter || '');
                }
                renderRecordings(entry.recordings);
            });

            function resetPicker() {
                picker.value = '';
                choices.innerHTML = '';
            }

            document.getElementById('addTrackBtn').addEventListener('click', function () {
                resetPicker();
                openEditor({
                    modal: 'trackModal',
                    form: 'trackForm',
                    titleId: 'trackModalTitle',
                    title: 'Add Track',
                    action: storeUrl,
                    method: 'POST',
                    defaults: { source_type: 'custom', is_visible: '1' },
                    submitText: 'Add Track'
                });
            });

            document.querySelectorAll('.btn-track-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var item = JSON.parse(btn.getAttribute('data-item'));
                    resetPicker();
                    openEditor({
                        modal: 'trackModal',
                        form: 'trackForm',
                        titleId: 'trackModalTitle',
                        title: 'Edit Track #' + item.id,
                        action: baseUrl + '/items/' + item.id,
                        method: 'PUT',
                        data: item,
                        submitText: 'Save Changes'
                    });
                    var entry = null;
                    entries.forEach(function (candidate) {
                        if (candidate.source_type === item.source_type && candidate.source_id === String(item.source_id)) {
                            entry = candidate;
                        }
                    });
                    if (entry) renderRecordings(entry.recordings);
                });
            });

            var editBtn = document.getElementById('editPlaylistBtn');
            if (editBtn) {
                editBtn.addEventListener('click', function () {
                    var playlist = JSON.parse(editBtn.getAttribute('data-playlist'));
                    openEditor({
                        modal: 'playlistModal',
                        form: 'playlistForm',
                        titleId: 'playlistModalTitle',
                        title: 'Edit Playlist #' + playlist.id,
                        action: @json(route('admin.cms.playlists.update', $row->id)),
                        method: 'PUT',
                        data: playlist,
                        submitText: 'Save Changes'
                    });
                });
            }
        })();
    </script>
@endpush

@push('modals')
    <div class="modal fade" id="playlistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="playlistForm" method="POST" action="{{ route('admin.cms.playlists.update', $row->id) }}">
                    @csrf
                    <input type="hidden" name="_method" value="PUT">
                    <div class="modal-header">
                        <h5 class="modal-title" id="playlistModalTitle">Edit Playlist</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Title (Gujarati) *</label>
                                <input class="form-control" type="text" name="title" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Title (English)</label>
                                <input class="form-control" type="text" name="title_en">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Slug</label>
                                <input class="form-control" type="text" name="slug">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Visible</label>
                                <select class="form-select" name="is_visible">
                                    <option value="1">Visible</option>
                                    <option value="0">Hidden</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Cover URL</label>
                                <input class="form-control" type="text" name="cover_url">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Starter playlist?</label>
                                <select class="form-select" name="is_default">
                                    <option value="0">Custom</option>
                                    <option value="1">Starter</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Language</label>
                                <select class="form-select" name="language_code">
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->code }}">{{ $language->name }} ({{ $language->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush
