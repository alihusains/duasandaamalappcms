@extends('layouts.admin')

@section('title', 'Users')

@section('content')
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <span><i class="bi bi-people me-1"></i> Users</span>
            <span class="badge badge-soft">{{ $users->total() }} total</span>
            <form class="ms-auto d-flex gap-2" method="GET" action="{{ route('admin.users.index') }}">
                <input class="form-control form-control-sm" type="search" name="search" value="{{ $search }}" placeholder="Search name, email, phone...">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Search</button>
                @if ($search !== '')
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.users.index') }}">Clear</a>
                @endif
            </form>
            <button type="button" class="btn btn-sm btn-primary" id="addUserBtn">
                <i class="bi bi-person-plus"></i> Add User
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone number</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td>{{ $users->firstItem() + $loop->index }}</td>
                        <td class="fw-semibold">{{ $user->name }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->phone_number ?: '—' }}</td>
                        <td>
                            <span class="badge {{ (int) $user->status === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ (int) $user->status === 1 ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-user"
                                        data-user="{{ json_encode($user) }}" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('admin.users.toggle', $user) }}"
                                      data-confirm="{{ (int) $user->status === 1 ? 'Deactivate this user?' : 'Activate this user?' }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ (int) $user->status === 1 ? 'Deactivate' : 'Activate' }}">
                                        <i class="bi {{ (int) $user->status === 1 ? 'bi-lock' : 'bi-unlock' }}"></i>
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                      data-confirm="Delete this user? This cannot be undone.">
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
                    <tr><td colspan="6" class="text-center text-muted py-4">No users found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="card-body border-top">
                {{ $users->links() }}
            </div>
        @endif
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="userForm" method="POST" action="{{ route('admin.users.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="userModalTitle">Add User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Name *</label>
                            <input class="form-control" type="text" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email *</label>
                            <input class="form-control" type="email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Phone number</label>
                            <input class="form-control" type="text" name="phone_number">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password <span id="passwordHint" class="text-muted fw-normal"></span></label>
                            <input class="form-control" type="password" name="password" autocomplete="new-password">
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status">
                                    <option value="1">Active</option>
                                    <option value="2">Inactive</option>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Role</label>
                                <select class="form-select" name="role">
                                    <option value="admin">Admin</option>
                                    <option value="editor">Editor</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var baseUrl = @json(url('/admin/users'));
            var addBtn = document.getElementById('addUserBtn');
            var passwordInput = document.querySelector('#userForm [name="password"]');
            var passwordHint = document.getElementById('passwordHint');

            addBtn.addEventListener('click', function () {
                passwordInput.required = true;
                passwordHint.textContent = '(required)';
                openEditor({
                    modal: 'userModal',
                    form: 'userForm',
                    titleId: 'userModalTitle',
                    title: 'Add User',
                    action: baseUrl,
                    method: 'POST',
                    defaults: { status: '1', role: 'admin' },
                    submitText: 'Create User'
                });
            });

            document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var user = JSON.parse(btn.getAttribute('data-user'));
                    passwordInput.required = false;
                    passwordHint.textContent = '(leave blank to keep current)';
                    openEditor({
                        modal: 'userModal',
                        form: 'userForm',
                        titleId: 'userModalTitle',
                        title: 'Edit User',
                        action: baseUrl + '/' + user.id,
                        method: 'PUT',
                        data: {
                            name: user.name,
                            email: user.email,
                            phone_number: user.phone_number,
                            status: user.status,
                            role: user.role,
                            password: ''
                        },
                        submitText: 'Save Changes'
                    });
                });
            });
        })();
    </script>
@endpush
