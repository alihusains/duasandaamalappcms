@extends('layouts.admin')

@section('title', 'Backup & Export')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h4 class="mb-1 fw-bold"><i class="bi bi-download me-1"></i> Backup &amp; Export</h4>
            <div class="text-muted small">Download the CMS DNA SQLite database. Use Client Facing for the customer app database; it never contains Majmuo internal tables or sync columns.</div>
        </div>
        <a href="{{ route('admin.cms.majmuo.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-repeat me-1"></i> Majmuo Sync
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <i class="bi bi-database me-1"></i> Full CMS Backup
                </div>
                <div class="card-body d-flex flex-column">
                    <p class="text-muted small mb-3">
                        Complete internal CMS snapshot including every table in <code>dna_gu_final.sqlite</code>:
                        categories, items, events, Quran data, media, and all <code>majmuo_*</code> mirror/review tables
                        plus the internal sync columns on <code>items</code>. Use this to restore or move the CMS database.
                    </p>
                    <ul class="small text-muted mb-3">
                        <li>Includes <code>majmuo_*</code> tables and <code>events_aamal_list</code></li>
                        <li>Includes <code>items.is_line_by_line</code> and <code>items.majmuo_cont_id</code></li>
                        <li>For CMS admin / developer use only</li>
                    </ul>
                    <div class="mt-auto">
                        <a class="btn btn-outline-primary" href="{{ route('admin.cms.export.full') }}">
                            <i class="bi bi-download me-1"></i> Download Full CMS Backup
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100 border-success">
                <div class="card-header bg-success-subtle">
                    <i class="bi bi-phone me-1"></i> Client Facing
                    <span class="badge text-bg-success ms-1">Customer app</span>
                </div>
                <div class="card-body d-flex flex-column">
                    <p class="text-muted small mb-3">
                        Clean snapshot intended for the customer-facing Duas &amp; Aamal app database.
                        All Majmuo internal tables and sync columns are stripped automatically, and Quran data stays
                        in its own tables separate from navigation categories.
                    </p>
                    <ul class="small text-muted mb-3">
                        <li>Excludes every <code>majmuo_*</code> table and index</li>
                        <li>Excludes <code>events_aamal_list</code> internal table</li>
                        <li>Rewrites <code>items</code> without sync columns</li>
                        <li>Keeps categories, items, events, languages, Quran and media tables intact</li>
                    </ul>
                    <div class="mt-auto">
                        <a class="btn btn-success" href="{{ route('admin.cms.export.client-facing') }}">
                            <i class="bi bi-download me-1"></i> Download Client Facing Export
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
