@extends('layouts.admin')
@section('title', 'Quran Ruku')
@section('content')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-journals me-1"></i> Surahs</a>
        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> Juz / Sipara</a>
        <a href="{{ route('admin.cms.quran.page.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-text me-1"></i> Pages</a>
        <a href="{{ route('admin.cms.quran.ruku.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-list-columns-reverse me-1"></i> Ruku</a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-nested me-1"></i> Menu</a>
    </div>
<div class="card mb-3"><div class="card-body"><h5 class="mb-0 fw-bold">Quran Ruku</h5><div class="text-muted small">{{ $items->count() }} of {{ $maximum }} Ruku values contain Ayahs.</div></div></div>
<div class="row g-2">@foreach($items as $item)<div class="col-6 col-md-4 col-lg-3 col-xl-2"><div class="card"><div class="card-body py-3"><div class="fw-semibold">Ruku {{ $item->number }}</div><div class="small text-muted">{{ $item->ayat_count }} ayahs</div><a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('admin.cms.quran.ruku.show', ['ruku' => $item->number, 'lang' => $lang]) }}">Open</a></div></div></div>@endforeach</div>
@endsection
