@extends('layouts.admin')

@section('title', 'MCP Access')

@section('content')
    @php
        $endpoint = url('/mcp');
        $sampleToken = session('new_token') ?: 'YOUR_MCP_TOKEN';
        $configJson = json_encode([
            'mcpServers' => [
                'duas-aamal-admin' => [
                    'type' => 'http',
                    'url' => $endpoint,
                    'headers' => [
                        'Authorization' => 'Bearer ' . $sampleToken,
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    @endphp

    @if (session('new_token'))
        <div class="alert alert-success">
            <div class="fw-semibold mb-1"><i class="bi bi-key me-1"></i> New MCP token (copy it now)</div>
            <div class="d-flex gap-2 align-items-center">
                <code id="newMcpToken" class="text-break">{{ session('new_token') }}</code>
                <button type="button" class="btn btn-sm btn-outline-success" id="copyTokenBtn" data-token="{{ session('new_token') }}">
                    <i class="bi bi-clipboard"></i> Copy
                </button>
            </div>
            <div class="small text-muted mt-1">This full token is shown only once. If you lose it, revoke it and create a new one.</div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center gap-2">
                    <span><i class="bi bi-robot me-1"></i> Connect an AI agent</span>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-2">MCP lets AI agents use your admin tools. Create a token below. Then add this server to your AI agent.</p>
                    <div class="mb-3">
                        <div class="small text-muted text-uppercase fw-semibold mb-1">Server URL (HTTP POST)</div>
                        <div class="input-group">
                            <input class="form-control" type="text" value="{{ $endpoint }}" readonly id="mcpEndpoint">
                            <button class="btn btn-outline-secondary" type="button" id="copyEndpointBtn"><i class="bi bi-clipboard"></i></button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="small text-muted text-uppercase fw-semibold mb-1">Auth header</div>
                        <pre class="bg-light border rounded p-2 mb-0"><code>Authorization: Bearer &lt;your token&gt;</code></pre>
                    </div>
                    <div class="mb-0">
                        <div class="small text-muted text-uppercase fw-semibold mb-1">Agent config example (mcpServers JSON)</div>
                        <pre class="bg-light border rounded p-2 mb-0" style="max-height:220px;overflow:auto;"><code id="mcpConfigJson">{{ $configJson }}</code></pre>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="copyConfigBtn" data-config="{{ $configJson }}">
                            <i class="bi bi-clipboard"></i> Copy config
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-key me-1"></i> Create MCP token</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.mcp.tokens.store') }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-sm-8">
                            <label class="form-label" for="token_name">Token name</label>
                            <input class="form-control" type="text" id="token_name" name="name" value="{{ old('name', 'AI agent') }}" maxlength="100" required>
                        </div>
                        <div class="col-sm-4">
                            <button class="btn btn-primary w-100" type="submit"><i class="bi bi-plus-lg"></i> Create Token</button>
                        </div>
                    </form>
                    <div class="small text-muted mt-2">The token gives the same access as your admin account for admin, CMS, notifications and settings actions. Revoke it when you are done.</div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-list-check me-1"></i> Your tokens</div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                        <tr>
                            <th>Name</th>
                            <th>Created</th>
                            <th>Last used</th>
                            <th class="text-end">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($tokens as $token)
                            <tr>
                                <td class="fw-semibold">{{ $token->name }}</td>
                                <td class="text-muted small">{{ $token->created_at?->format('d M Y, H:i') }}</td>
                                <td class="text-muted small">{{ $token->last_used_at ? $token->last_used_at->diffForHumans() : 'Never' }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('admin.mcp.tokens.destroy', $token->id) }}" data-confirm="Revoke this token? Agents using it will stop working.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Revoke</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">No MCP tokens yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-tools me-1"></i> What agents can do</div>
                <div class="card-body">
                    <ul class="mb-0 small">
                        <li><strong>dashboard_summary</strong> — counts and recent activity.</li>
                        <li><strong>manage_users</strong> — list, create, update, delete, activate/deactivate users.</li>
                        <li><strong>manage_notifications</strong> — list, send to all/selected users, delete notifications.</li>
                        <li><strong>manage_settings</strong> — read and update app version, force update, maintenance and donation settings.</li>
                        <li><strong>manage_categories</strong> — list, view, create, update, delete, move and reorder categories.</li>
                        <li><strong>manage_items</strong> — list, create, insert above/below, update, delete, move, hide/show, reorder and bulk add lines.</li>
                        <li><strong>manage_events</strong> — list, create, update, delete events.</li>
                        <li><strong>manage_languages</strong> — list, create, update, delete languages.</li>
                        <li><strong>manage_quran</strong> — list surahs, read ayat with translations, update translation and Arabic text.</li>
                        <li><strong>cms_history</strong> — read the CMS audit history.</li>
                    </ul>
                    <div class="small text-muted mt-2">For local MCP clients (stdio) you can also run <code>php artisan mcp:start admin</code> after registering a local server in <code>routes/ai.php</code>.</div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            function copyText(text, btn, doneLabel) {
                var finish = function () {
                    var old = btn.innerHTML;
                    btn.innerHTML = '<i class="bi bi-check2"></i> ' + doneLabel;
                    setTimeout(function () { btn.innerHTML = old; }, 1500);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(finish);
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); finish(); } catch (e) {}
                    document.body.removeChild(ta);
                }
            }

            var copyTokenBtn = document.getElementById('copyTokenBtn');
            if (copyTokenBtn) {
                copyTokenBtn.addEventListener('click', function () {
                    copyText(copyTokenBtn.getAttribute('data-token'), copyTokenBtn, 'Copied');
                });
            }
            var copyEndpointBtn = document.getElementById('copyEndpointBtn');
            if (copyEndpointBtn) {
                copyEndpointBtn.addEventListener('click', function () {
                    copyText(document.getElementById('mcpEndpoint').value, copyEndpointBtn, 'Copied');
                });
            }
            var copyConfigBtn = document.getElementById('copyConfigBtn');
            if (copyConfigBtn) {
                copyConfigBtn.addEventListener('click', function () {
                    copyText(copyConfigBtn.getAttribute('data-config'), copyConfigBtn, 'Copied');
                });
            }
        })();
    </script>
@endpush
