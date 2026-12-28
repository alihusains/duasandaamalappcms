@extends('layouts.admin')
@section('title', 'Quran Juz / Sipara')
@section('content')
    <div class="d-flex gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-journals me-1"></i> Surahs &amp; Ayahs</a>
        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> Juz / Sipara</a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-nested me-1"></i> Menu</a>
    </div>
    <div class="card mb-3"><div class="card-body d-flex align-items-center"><div><h5 class="mb-0 fw-bold">Juz / Sipara</h5><div class="text-muted small">{{ $juzs->count() }} Juz entries found in the Quran data.</div></div></div></div>
    <div class="row g-3">
        @foreach($juzs as $juz)
        <div class="col-sm-6 col-lg-4 col-xl-3"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center"><span class="stat-value">Juz {{ $juz->juz_no }}</span><a class="btn btn-sm btn-outline-primary ms-auto" href="{{ route('admin.cms.quran.juz.show', ['juz' => $juz->juz_no, 'lang' => $lang]) }}">Open</a></div><div class="text-muted small mt-2">{{ $juz->ayat_count }} ayahs &middot; {{ $juz->surah_count }} surahs</div><div class="text-muted small">Surah {{ $juz->first_sura }}–{{ $juz->last_sura }}</div></div></div></div>
        @endforeach
    </div>
@endsection
