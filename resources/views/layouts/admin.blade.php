<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | {{ config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Noto+Sans:wght@400;500;600;700&family=Noto+Sans+Gujarati:wght@400;500;600;700&family=Noto+Serif+Gujarati:wght@400;600;700&family=Noto+Naskh+Arabic:wght@400;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            {{ config('app.name') }}
            <span>Admin &amp; CMS</span>
        </div>
        <nav class="nav flex-column">
            <div class="nav-label">Main</div>
            <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}">
                <i class="bi bi-people"></i> Users
            </a>
            <a class="nav-link {{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}" href="{{ route('admin.notifications.index') }}">
                <i class="bi bi-bell"></i> Notifications
            </a>
            <a class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" href="{{ route('admin.settings.edit') }}">
                <i class="bi bi-gear"></i> App Settings
            </a>

            <div class="nav-label">DNA CMS</div>
            <a class="nav-link {{ request()->routeIs('admin.cms.categories.*') || request()->routeIs('admin.cms.items.*') ? 'active' : '' }}" href="{{ route('admin.cms.categories.index') }}">
                <i class="bi bi-diagram-3"></i> Categories &amp; Duas
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.events.*') ? 'active' : '' }}" href="{{ route('admin.cms.events.index') }}">
                <i class="bi bi-calendar-event"></i> Events
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.majmuo.*') || request()->routeIs('admin.cms.review.*') ? 'active' : '' }}" href="{{ route('admin.cms.majmuo.index') }}">
                <i class="bi bi-arrow-repeat"></i> Majmuo Sync
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.languages.*') ? 'active' : '' }}" href="{{ route('admin.cms.languages.index') }}">
                <i class="bi bi-translate"></i> Languages
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.quran.*') || request()->routeIs('admin.cms.quran-menu.*') ? 'active' : '' }}" href="{{ route('admin.cms.quran.index') }}">
                <i class="bi bi-book"></i> Quran
            </a>

            <a class="nav-link {{ request()->routeIs('admin.cms.playlists.*') ? 'active' : '' }}" href="{{ route('admin.cms.playlists.index') }}">
                <i class="bi bi-music-note-beamed"></i> Playlists
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.recordings.*') ? 'active' : '' }}" href="{{ route('admin.cms.recordings.index') }}">
                <i class="bi bi-vinyl"></i> Recordings
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.slugs.*') ? 'active' : '' }}" href="{{ route('admin.cms.slugs.index') }}">
                <i class="bi bi-link-45deg"></i> Slugs
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.media.*') ? 'active' : '' }}" href="{{ route('admin.cms.media.index') }}">
                <i class="bi bi-music-note-list"></i> Media Library
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.metadata.*') ? 'active' : '' }}" href="{{ route('admin.cms.metadata.index') }}">
                <i class="bi bi-database-gear"></i> Metadata
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.legacy-bookmarks.*') ? 'active' : '' }}" href="{{ route('admin.cms.legacy-bookmarks.index') }}">
                <i class="bi bi-bookmarks"></i> Legacy Bookmarks
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.history.*') ? 'active' : '' }}" href="{{ route('admin.cms.history.index') }}">
                <i class="bi bi-clock-history"></i> History
            </a>
            <a class="nav-link {{ request()->routeIs('admin.cms.export*') ? 'active' : '' }}" href="{{ route('admin.cms.export') }}">
                <i class="bi bi-download"></i> Backup &amp; Export
            </a>

            <div class="nav-label">AI Agents</div>
            <a class="nav-link {{ request()->routeIs('admin.mcp.*') ? 'active' : '' }}" href="{{ route('admin.mcp.index') }}">
                <i class="bi bi-robot"></i> MCP Access
            </a>
        </nav>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <button class="btn btn-light d-lg-none" id="sidebarToggle" type="button" aria-label="Toggle menu">
                <i class="bi bi-list"></i>
            </button>
            <div class="page-title">@yield('title', 'Dashboard')</div>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="user-chip">
                    <i class="bi bi-person-circle"></i> {{ auth()->user()->name ?? 'Admin' }}
                    <span class="badge badge-soft">{{ auth()->user()->role ?? 'admin' }}</span>
                </span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button>
                </form>
            </div>
        </header>

        <main class="content">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>Please fix these errors:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

@stack('modals')

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
<script src="{{ asset('js/admin.js') }}"></script>
@stack('scripts')
</body>
</html>
