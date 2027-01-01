@php
    $majmuoPendingTotal = $stats['pending_total'] ?? null;
    $majmuoNewDuaTotal = $stats['pending_by_type']['new_dua'] ?? null;
@endphp
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h4 class="mb-1 fw-bold"><i class="bi bi-arrow-repeat me-1"></i> Majmuo Sync</h4>
        <div class="text-muted small">Local mirror, content mapping and review queue. Sync never edits approved local content directly.</div>
    </div>
</div>
<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.index') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.index') }}">
            <i class="bi bi-speedometer2 me-1"></i> Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.pending') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.pending') }}">
            <i class="bi bi-inbox me-1"></i> Pending
            @if ($majmuoPendingTotal !== null)
                <span class="badge {{ $majmuoPendingTotal > 0 ? 'text-bg-danger' : 'badge-soft' }} ms-1">{{ $majmuoPendingTotal }}</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.place') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.place') }}">
            <i class="bi bi-box-arrow-in-down me-1"></i> Add to DNA App
            @if ($majmuoNewDuaTotal !== null)
                <span class="badge {{ $majmuoNewDuaTotal > 0 ? 'text-bg-success' : 'badge-soft' }} ms-1">{{ $majmuoNewDuaTotal }}</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.categories') || request()->routeIs('admin.cms.majmuo.categories.*') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.categories') }}">
            <i class="bi bi-folder-symlink me-1"></i> Majmuo Categories
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.review.*') ? 'active' : '' }}" href="{{ route('admin.cms.review.app') }}">
            <i class="bi bi-ui-checks-grid me-1"></i> Review App
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.mappings') || request()->routeIs('admin.cms.majmuo.duas.show') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.mappings') }}">
            <i class="bi bi-diagram-2 me-1"></i> Mappings
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.events') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.events') }}">
            <i class="bi bi-calendar-event me-1"></i> Events &amp; Aamal
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.today') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.today') }}">
            <i class="bi bi-stars me-1"></i> Today
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.history') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.history') }}">
            <i class="bi bi-clock-history me-1"></i> History
        </a>
    </li>
</ul>
