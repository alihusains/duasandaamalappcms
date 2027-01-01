@extends('layouts.admin')
@section('title', 'Juz ' . $juz)
@section('content')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.juz.index', ['lang' => $lang]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> All Juz</a>
        <h5 class="mb-0 fw-bold">Juz {{ $juz }}</h5>
        <div class="text-muted small">{{ $ayat->count() }} ayahs</div>
        <div class="ms-auto lang-scroll"><div class="btn-group btn-group-sm">@foreach($languages as $language)<a class="btn {{ $lang === $language->code ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.cms.quran.juz.show', ['juz' => $juz, 'lang' => $language->code]) }}">{{ $language->name }}</a>@endforeach</div></div>
    </div>
    @foreach($ayat as $ayah)
        @php $tr = $translations[$ayah->ayat_id] ?? null; @endphp
        <div class="card mb-2"><div class="card-body">
            <div class="d-flex gap-2"><span class="badge badge-soft">Surah {{ $ayah->sura_id }}: Ayah {{ $ayah->ayat_no }}</span><span class="text-muted small">page {{ $ayah->page_no }} &middot; ruku {{ $ayah->ruku_no }}</span><a class="btn btn-sm btn-outline-primary ms-auto" href="{{ route('admin.cms.quran.show', ['sura' => $ayah->sura_id, 'lang' => $lang]) }}">Edit Surah</a></div>
            <div class="quran-arabic mt-3">{{ $ayah->arabic }}</div>
            @if($tr && $tr->translation)<div class="mt-2 {{ $lang === 'gu' ? 'quran-translation' : '' }}">{{ $tr->translation }}</div>@else<div class="mt-2 text-muted small">No translation for {{ $lang }}.</div>@endif
            @if($tr && $tr->transliteration)<div class="mt-2 quran-translit">{{ $tr->transliteration }}</div>@endif
            @if($tr && $tr->notes)<div class="mt-2 small text-muted"><strong>Notes:</strong> {{ $tr->notes }}</div>@endif
        </div></div>
    @endforeach
@endsection
