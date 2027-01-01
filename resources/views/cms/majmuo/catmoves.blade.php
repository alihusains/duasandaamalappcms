@extends('layouts.admin')

@section('title', 'Majmuo Category Moves')

@section('content')
    @include('cms.majmuo._nav', ['stats' => $stats])

    <ul class="nav nav-underline mb-3 gap-1">
        <li class="nav-item">
            <a class="nav-link" href="{{ route('admin.cms.majmuo.categories') }}">
                <i class="bi bi-layout-three-columns me-1"></i> Browse &amp; add
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active" href="{{ route('admin.cms.majmuo.categories.moves') }}">
                <i class="bi bi-clock-history me-1"></i> Move history
            </a>
        </li>
    </ul>

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
            <div class="empty-icon"><i class="bi bi-clock-history"></i></div>
            <div class="flex-grow-1">
                <div class="fw-bold">Folder moves</div>
                <div class="text-muted small">Every majmuo folder added to the app is listed here. If one was added by mistake,
                    use <strong>Revert</strong> — it works while nothing has been edited inside the new folders.</div>
            </div>
        </div>
    </div>

    @if ($moves->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5">
                <div class="empty-icon mx-auto mb-3"><i class="bi bi-folder-symlink"></i></div>
                <h6 class="fw-bold mb-1">No moves yet</h6>
                <p class="text-muted small mb-3">Folders you bring from majmuo.com into the app will appear here.</p>
                <a href="{{ route('admin.cms.majmuo.categories') }}" class="btn btn-sm btn-primary">Open the folder browser</a>
            </div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>majmuo folder</th>
                            <th>Added to app as</th>
                            <th class="text-nowrap">Size</th>
                            <th class="text-nowrap">By / when</th>
                            <th class="text-end">Move</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($moves as $move)
                            <tr class="{{ $move->reverted_at ? 'text-muted' : '' }}">
                                <td class="small">
                                    <div class="lang-gu">{{ $move->majmuo_path }}</div>
                                    <span class="text-muted">majmuo #{{ $move->majmuo_cat_id }}</span>
                                </td>
                                <td class="small">
                                    @if ($move->local_name)
                                        <span class="lang-gu fw-semibold">{{ $move->local_name }}</span>
                                        <span class="text-muted d-block">category #{{ $move->local_category_id }}</span>
                                    @else
                                        <span class="text-muted"><i>(folder no longer exists)</i></span>
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    <span class="badge badge-soft">{{ $move->category_count }} folder(s)</span>
                                    <span class="badge badge-soft">{{ $move->item_count }} item(s)</span>
                                </td>
                                <td class="small text-nowrap">
                                    {{ $move->user_name ?: 'system' }}
                                    <span class="text-muted d-block">{{ $move->created_at }}</span>
                                </td>
                                <td class="text-end">
                                    @if ($move->reverted_at)
                                        <span class="badge badge-soft"><i class="bi bi-arrow-counterclockwise me-1"></i>Reverted {{ $move->reverted_at }}</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.cms.majmuo.categories.revert') }}"
                                              onsubmit="return confirm('Undo this move? The folders added by it will be removed (only works while they are empty).');">
                                            @csrf
                                            <input type="hidden" name="id" value="{{ $move->id }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Revert
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($moves->hasPages())
            <div class="mt-3">{{ $moves->links() }}</div>
        @endif
    @endif
@endsection