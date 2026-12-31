@extends('layouts.admin')

@section('title', 'Playlists')

@section('content')
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-music-note-beamed me-1"></i> Playlists</span>
            <span class="badge badge-soft">{{ $playlists->count() }} total</span>
            <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
                <form method="POST" action="{{ route('admin.cms.playlists.seed') }}" data-confirm="Add the starter playlists (Daily Surahs, Morning, Thursday Night, Friday, Rajab)?">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-magic me-1"></i> Add Starter Playlists
                    </button>
                </form>
                <button type="button" class="btn btn-sm btn-primary" id="addPlaylistBtn">
                    <i class="bi bi-plus-lg"></i> Add Playlist
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Seq</th>
                    <th>Title</th>
                    <th>Slug</th>
                    <th>Tracks</th>
                    <th>Starter</th>
                    <th>Visible</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($playlists as $playlist)
                    <tr>
                        <td class="text-muted">{{ $playlist->id }}</td>
                        <td>{{ $playlist->sequence }}</td>
                        <td>
                            <div class="fw-semibold lang-gu">{{ $playlist->title }}</div>
                            @if ($playlist->title_en)
                                <div class="small text-muted">{{ $playlist->title_en }}</div>
                            @endif
                        </td>
                        <td><code>{{ $playlist->slug }}</code></td>
                        <td><span class="badge badge-soft">{{ $playlist->item_count }}</span></td>
                        <td>
                            <span class="badge {{ (int) $playlist->is_default === 1 ? 'text-bg-info' : 'text-bg-light' }}">
                                {{ (int) $playlist->is_default === 1 ? 'Starter' : 'Custom' }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ (int) $playlist->is_visible === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $playlist->is_visible === 1 ? 'Yes' : 'No' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('admin.cms.playlists.show', $playlist->id) }}" class="btn btn-sm btn-outline-secondary" title="Manage tracks">
                                    <i class="bi bi-list-ol"></i>
                                </a>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-playlist-edit"
                                        data-playlist="{{ json_encode($playlist) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.cms.playlists.destroy', $playlist->id) }}" data-confirm="Delete playlist '{{ $playlist->title }}' and its tracks?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No playlists yet. Add one, or use <strong>Add Starter Playlists</strong>.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="playlistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="playlistForm" method="POST" action="{{ route('admin.cms.playlists.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="playlistModalTitle">Add Playlist</h5>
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
                                <input class="form-control" type="text" name="slug" placeholder="auto from title if empty">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Language</label>
                                <select class="form-select" name="language_code">
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->code }}" {{ $language->code === 'gu' ? 'selected' : '' }}>{{ $language->name }} ({{ $language->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sequence</label>
                                <input class="form-control" type="number" name="sequence" min="0">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea class="form-control" name="description" rows="2"></textarea>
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
                        <button type="submit" class="btn btn-primary">Save Playlist</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var storeUrl = @json(route('admin.cms.playlists.store'));
            var baseUrl = @json(url('/admin/cms/playlists'));

            document.getElementById('addPlaylistBtn').addEventListener('click', function () {
                openEditor({
                    modal: 'playlistModal',
                    form: 'playlistForm',
                    titleId: 'playlistModalTitle',
                    title: 'Add Playlist',
                    action: storeUrl,
                    method: 'POST',
                    defaults: { language_code: 'gu', is_visible: '1', is_default: '0' },
                    submitText: 'Create Playlist'
                });
            });

            document.querySelectorAll('.btn-playlist-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var playlist = JSON.parse(btn.getAttribute('data-playlist'));
                    openEditor({
                        modal: 'playlistModal',
                        form: 'playlistForm',
                        titleId: 'playlistModalTitle',
                        title: 'Edit Playlist #' + playlist.id,
                        action: baseUrl + '/' + playlist.id,
                        method: 'PUT',
                        data: playlist,
                        submitText: 'Save Changes'
                    });
                });
            });
        })();
    </script>
@endpush
