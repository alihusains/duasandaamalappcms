@extends('layouts.admin')
@section('title', $kind . ' ' . $number)
@section('content')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-journals me-1"></i> Surahs</a>
        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-grid-3x3-gap me-1"></i> Juz / Sipara</a>
        <a href="{{ route('admin.cms.quran.page.index') }}" class="btn {{ $kind === 'Page' ? 'btn-primary' : 'btn-outline-secondary' }} btn-sm"><i class="bi bi-file-earmark-text me-1"></i> Pages</a>
        <a href="{{ route('admin.cms.quran.ruku.index') }}" class="btn {{ $kind === 'Ruku' ? 'btn-primary' : 'btn-outline-secondary' }} btn-sm"><i class="bi bi-list-columns-reverse me-1"></i> Ruku</a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-list-nested me-1"></i> Menu</a>
    </div>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="{{ $kind === 'Page' ? route('admin.cms.quran.page.index', ['lang' => $lang]) : route('admin.cms.quran.ruku.index', ['lang' => $lang]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> All {{ $kind }}s</a>
    <h5 class="mb-0 fw-bold">{{ $kind }} {{ $number }}</h5>
    <div class="text-muted small">{{ $ayat->count() }} ayahs</div>
</div>
@foreach($ayat as $ayah)
@php $tr = $translations[$ayah->ayat_id] ?? null; @endphp
<div class="card mb-2"><div class="card-body">
    <div class="d-flex gap-2">
        <span class="badge badge-soft">Surah {{ $ayah->sura_id }}: Ayah {{ $ayah->ayat_no }}</span>
        <span class="text-muted small">Juz {{ $ayah->juz_no }} &middot; Page {{ $ayah->page_no }} &middot; Ruku {{ $ayah->ruku_no }}</span>
        <a class="btn btn-sm btn-outline-primary ms-auto" href="{{ route('admin.cms.quran.show', ['sura' => $ayah->sura_id, 'lang' => $lang]) }}">Edit Surah</a>
    </div>
    <div class="quran-arabic mt-3">{{ $ayah->arabic }}</div>
    @if($tr && $tr->translation)<div class="mt-2 {{ $lang === 'gu' ? 'quran-translation' : '' }}">{{ $tr->translation }}</div>@else<div class="mt-2 text-muted small">No translation for {{ $lang }}.</div>@endif
    @if($tr && $tr->transliteration)<div class="mt-2 quran-translit">{{ $tr->transliteration }}</div>@endif
    @if($tr && $tr->notes)<div class="mt-2 small text-muted"><strong>Notes:</strong> {{ $tr->notes }}</div>@endif
</div></div>
@endforeach
@endsection
