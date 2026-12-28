@extends('layouts.admin')

@section('title', 'Notifications')

@section('content')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div>
            <h5 class="mb-0 fw-bold">Notifications</h5>
            <div class="text-muted small">Send custom notifications to app users.</div>
        </div>
        <button type="button" class="btn btn-primary ms-auto" id="toggleNotificationForm">
            <i class="bi bi-send"></i> Send Notification
        </button>
    </div>

    <div class="card mb-3 d-none" id="notificationFormCard">
        <div class="card-header"><i class="bi bi-send me-1"></i> Send Notification</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.notifications.store') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="title">Notification title *</label>
                    <input class="form-control" type="text" id="title" name="title" value="{{ old('title') }}" maxlength="100" placeholder="Type here.." required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="text">Notification text *</label>
                    <textarea class="form-control" id="text" name="text" rows="3" maxlength="255" placeholder="Type here.." required>{{ old('text') }}</textarea>
                </div>

                <div class="section-title">Recipients</div>
                <div class="mb-2">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="send_to" id="sendAll" value="all" {{ old('send_to', 'all') === 'all' ? 'checked' : '' }}>
                        <label class="form-check-label" for="sendAll">All active users ({{ $users->count() }})</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="send_to" id="sendSelected" value="selected" {{ old('send_to') === 'selected' ? 'checked' : '' }}>
                        <label class="form-check-label" for="sendSelected">Selected users</label>
                    </div>
                </div>
                <div class="mb-3 {{ old('send_to') === 'selected' ? '' : 'd-none' }}" id="recipientsWrap">
                    <select class="form-select" name="recipient_ids[]" id="recipientIds" multiple size="8">
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" {{ in_array((string) $user->id, array_map('strval', old('recipient_ids', [])), true) ? 'selected' : '' }}>
                                {{ $user->name }} ({{ $user->email }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Hold Ctrl / Cmd to select more than one user.</div>
                </div>

                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-light" id="cancelNotificationForm">Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Notification</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <span><i class="bi bi-bell me-1"></i> Sent Notifications</span>
            <span class="badge badge-soft">{{ $notifications->total() }} total</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Title</th>
                    <th>Text</th>
                    <th>Receivers</th>
                    <th>Sent</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($notifications as $notification)
                    <tr>
                        <td>{{ $notifications->firstItem() + $loop->index }}</td>
                        <td class="fw-semibold">{{ $notification->title }}</td>
                        <td class="text-muted">{{ $notification->text }}</td>
                        <td><span class="badge badge-soft">{{ $notification->receivers_count }}</span></td>
                        <td class="text-muted small">{{ $notification->created_at?->format('d M Y H:i') }}</td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary view-receivers"
                                        data-url="{{ route('admin.notifications.receivers', $notification) }}"
                                        title="View receivers">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.notifications.destroy', $notification) }}"
                                      data-confirm="Delete this notification?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No notifications sent yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($notifications->hasPages())
            <div class="card-body border-top">
                {{ $notifications->links() }}
            </div>
        @endif
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="viewReceiversModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="receiversModalTitle">Receivers</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <table class="table mb-0">
                        <thead><tr><th>User name</th></tr></thead>
                        <tbody id="receiversList"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var formCard = document.getElementById('notificationFormCard');
            var toggleBtn = document.getElementById('toggleNotificationForm');
            var cancelBtn = document.getElementById('cancelNotificationForm');

            toggleBtn.addEventListener('click', function () { formCard.classList.toggle('d-none'); });
            cancelBtn.addEventListener('click', function () { formCard.classList.add('d-none'); });

            var recipientsWrap = document.getElementById('recipientsWrap');
            var recipientSelect = document.getElementById('recipientIds');
            function syncRecipients() {
                var selected = document.querySelector('input[name="send_to"]:checked');
                var isSelected = selected && selected.value === 'selected';
                recipientsWrap.classList.toggle('d-none', !isSelected);
                recipientSelect.disabled = !isSelected;
            }
            document.querySelectorAll('input[name="send_to"]').forEach(function (radio) {
                radio.addEventListener('change', syncRecipients);
            });
            syncRecipients();

            document.querySelectorAll('.view-receivers').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var url = btn.getAttribute('data-url');
                    var list = document.getElementById('receiversList');
                    var title = document.getElementById('receiversModalTitle');
                    list.innerHTML = '<tr><td class="text-muted">Loading...</td></tr>';
                    fetch(url, { headers: { 'Accept': 'application/json' } })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            list.innerHTML = '';
                            title.textContent = 'Receivers — ' + (data.notification.title || '');
                            var receivers = data.notification.receivers || [];
                            if (!receivers.length) {
                                list.innerHTML = '<tr><td class="text-muted">No receivers.</td></tr>';
                            }
                            receivers.forEach(function (item) {
                                var tr = document.createElement('tr');
                                var td = document.createElement('td');
                                td.textContent = item.name;
                                tr.appendChild(td);
                                list.appendChild(tr);
                            });
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('viewReceiversModal')).show();
                        })
                        .catch(function () {
                            list.innerHTML = '<tr><td class="text-danger">Could not load receivers.</td></tr>';
                        });
                });
            });
        })();
    </script>
@endpush
