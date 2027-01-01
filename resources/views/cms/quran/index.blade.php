@extends('layouts.admin')

@section('title', 'Quran')

@section('content')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-journals me-1"></i> Surahs</a>
        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> Juz / Sipara</a>
        <a href="{{ route('admin.cms.quran.page.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-text me-1"></i> Pages</a>
        <a href="{{ route('admin.cms.quran.ruku.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-columns-reverse me-1"></i> Ruku</a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-nested me-1"></i> Menu</a>
    </div>
    <div class="d-flex gap-2 mb-3 d-none">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-journals me-1"></i> Surahs &amp; Ayahs
        </a>
        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-grid-3x3-gap me-1"></i> Juz / Sipara
        </a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-list-nested me-1"></i> Menu
        </a>
    </div>
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <div>
                <h5 class="mb-0 fw-bold">Quran</h5>
                <div class="text-muted small">Browse surahs and edit translations. {{ $suras->count() }} surahs.</div>
            </div>
            <div class="ms-auto lang-scroll">
                <div class="btn-group btn-group-sm" role="group">
                    @foreach ($languages as $language)
                        <a class="btn {{ $lang === $language->code ? 'btn-primary' : 'btn-outline-secondary' }}"
                           href="{{ route('admin.cms.quran.index', ['lang' => $language->code]) }}">
                            {{ $language->name }} ({{ $language->code }})
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    @php
        $nameCol = 'name_' . $lang;
    @endphp

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Surah name ({{ $lang }})</th>
                    <th>Arabic name</th>
                    <th>English name</th>
                    <th>Ayat</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($suras as $sura)
                    <tr>
                        <td>{{ $sura->sura_id }}</td>
                        <td class="fw-semibold {{ $lang === 'gu' ? 'lang-gu' : '' }}">{{ $sura->{$nameCol} ?? $sura->name_gu }}</td>
                        <td class="quran-arabic-sm">{{ $sura->name_ar }}</td>
                        <td>{{ $sura->name_en ?: '—' }}</td>
                        <td><span class="badge badge-soft">{{ $sura->ayat }}</span></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.cms.quran.show', ['sura' => $sura->sura_id, 'lang' => $lang]) }}">
                                <i class="bi bi-book"></i> Open
                            </a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
