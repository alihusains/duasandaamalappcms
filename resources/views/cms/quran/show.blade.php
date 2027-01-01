@extends('layouts.admin')

@section('title', 'Surah ' . $sura)

@section('content')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.cms.quran.index', ['lang' => $lang]) }}">
            <i class="bi bi-arrow-left"></i> All Surahs
        </a>
        <div>
            <h5 class="mb-0 fw-bold">
                Surah {{ $sura }}
                <span class="quran-arabic-sm">{{ $suraNames['ar'] }}</span>
                <span class="{{ $lang === 'gu' ? 'lang-gu' : '' }}">{{ $sura === 1 ? ($suraNames['gu'] ?: $suraNames['en']) : ($suraNames['en'] ?: $suraNames['gu']) }}</span>
            </h5>
            <div class="text-muted small">{{ $ayat->count() }} ayah(s) &middot; editing translations for: <strong>{{ $lang }}</strong></div>
        </div>
        <div class="ms-auto lang-scroll">
            <div class="btn-group btn-group-sm" role="group">
                @foreach ($languages as $language)
                    <a class="btn {{ $lang === $language->code ? 'btn-primary' : 'btn-outline-secondary' }}"
                       href="{{ route('admin.cms.quran.show', ['sura' => $sura, 'lang' => $language->code]) }}">
                        {{ $language->name }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex align-items-center"><span><i class="bi bi-gear me-1"></i> Surah Metadata</span></div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.cms.quran.metadata', $sura) }}">
                @csrf
                @method('PUT')
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label">Arabic name</label><input class="form-control" name="sura_name_ar" value="{{ $suraNames['ar'] }}"></div>
                    <div class="col-md-3"><label class="form-label">Gujarati name</label><input class="form-control" name="sura_name_guj" value="{{ $suraNames['gu'] }}"></div>
                    <div class="col-md-3"><label class="form-label">English name</label><input class="form-control" name="sura_name_en" value="{{ $suraNames['en'] }}"></div>
                    <div class="col-md-3"><label class="form-label">Surah type</label><input class="form-control" name="sura_type" value="{{ $ayat->first()->sura_type ?? '' }}"></div>
                    <div class="col-md-3"><label class="form-label">Total ayahs</label><input class="form-control" type="number" name="total_ayat" value="{{ $ayat->first()->total_ayat ?? '' }}"></div>
                    <div class="col-md-3"><label class="form-label">Sequence</label><input class="form-control" type="number" name="sequence" value="{{ $ayat->first()->sequence ?? 0 }}"></div>
                    <div class="col-md-3"><label class="form-label">Audio URL</label><input class="form-control" name="audio_url" value="{{ $ayat->first()->audio_url ?? '' }}"></div>
                    <div class="col-md-3"><label class="form-label">Video URL</label><input class="form-control" name="video_url" value="{{ $ayat->first()->video_url ?? '' }}"></div>
                </div>
                <button class="btn btn-primary mt-3">Save Surah Metadata</button>
            </form>
        </div>
    </div>

    @foreach ($ayat as $ayah)
        @php
            $tr = $translations[$ayah->ayat_id] ?? null;
            $visible = $tr ? (int) $tr->is_visible : 1;
            $editData = [
                'ayat_id' => $ayah->ayat_id,
                'arabic' => $ayah->arabic,
                'translation' => $tr->translation ?? '',
                'transliteration' => $tr->transliteration ?? '',
                'notes' => $tr->notes ?? '',
                'is_visible' => $visible,
            ];
        @endphp
        <div class="card mb-2">
            <div class="card-body">
                <div class="d-flex align-items-start gap-2">
                    <span class="badge badge-soft">Ayah {{ $ayah->ayat_no }}</span>
                    <span class="text-muted small">ayat_id {{ $ayah->ayat_id }} &middot; juz {{ $ayah->juz_no }}</span>
                    <span class="badge {{ $visible === 1 ? 'text-bg-success' : 'text-bg-secondary' }}">
                        {{ $visible === 1 ? 'Visible' : 'Hidden' }}
                    </span>
                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto btn-ayah-edit"
                            data-ayah="{{ json_encode($editData) }}">
                        <i class="bi bi-pencil"></i> Edit
                    </button>
                    <form method="POST" action="{{ route('admin.cms.quran.ayat.destroy', $ayah->ayat_id) }}" data-confirm="Delete Ayah {{ $ayah->ayat_no }} and its translations?">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                    </form>
                </div>
                <div class="quran-arabic mt-3">{{ $ayah->arabic }}</div>
                @if ($tr && $tr->translation)
                    <div class="mt-3 {{ $lang === 'gu' ? 'quran-translation' : '' }}" @if ($lang !== 'gu') style="font-size:15px;" @endif>{{ $tr->translation }}</div>
                @else
                    <div class="mt-2 text-muted small">No translation for {{ $lang }} yet. Click Edit to add it.</div>
                @endif
                @if ($tr && $tr->transliteration)
                    <div class="mt-2 quran-translit">{{ $tr->transliteration }}</div>
                @endif
                @if ($tr && $tr->transliteration)
                    <div class="mt-2 quran-translit">{{ $tr->transliteration }}</div>
                @endif
                @if ($tr && $tr->notes)
                    <div class="mt-2 small text-muted"><strong>Notes:</strong> {{ $tr->notes }}</div>
                @endif
            </div>
        </div>
    @endforeach

    <div class="modal fade" id="ayahModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="ayahForm" method="POST" action="">
                    @csrf
                    <input type="hidden" name="_method" value="PUT">
                    <input type="hidden" name="language_code" value="{{ $lang }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ayahModalTitle">Edit Ayah</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Arabic</label>
                            <textarea class="form-control quran-arabic-input" name="arabic" rows="4" dir="rtl"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Translation ({{ $lang }})</label>
                            <textarea class="form-control" name="translation" rows="4"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Transliteration</label>
                            <textarea class="form-control" name="transliteration" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="2"></textarea>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-3"><label class="form-label">Ayah no.</label><input class="form-control" type="number" name="ayat_no" min="1"></div>
                            <div class="col-md-3"><label class="form-label">Juz</label><input class="form-control" type="number" name="juz_no" min="1"></div>
                            <div class="col-md-3"><label class="form-label">Ruku</label><input class="form-control" type="number" name="ruku_no" min="1"></div>
                            <div class="col-md-3"><label class="form-label">Page</label><input class="form-control" type="number" name="page_no" min="1"></div>
                            <div class="col-md-4"><label class="form-label">Sequence</label><input class="form-control" type="number" name="sequence" min="0"></div>
                            <div class="col-md-4"><label class="form-label">Sajda</label><select class="form-select" name="is_sajda"><option value="0">No</option><option value="1">Yes</option></select></div>
                            <div class="col-md-4"><label class="form-label">Visibility</label><select class="form-select" name="is_visible"><option value="1">Visible</option><option value="0">Hidden</option></select></div>
                        </div>
                        <div class="row g-2 mb-0">
                            <div class="col-md-6"><label class="form-label">Audio URL</label><input class="form-control" name="audio_url"></div>
                            <div class="col-md-6"><label class="form-label">Video URL</label><input class="form-control" name="video_url"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Translation</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var baseUrl = @json(url('/admin/cms/quran/ayat'));
            document.querySelectorAll('.btn-ayah-edit').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var ayah = JSON.parse(btn.getAttribute('data-ayah'));
                    openEditor({
                        modal: 'ayahModal',
                        form: 'ayahForm',
                        titleId: 'ayahModalTitle',
                        title: 'Edit Ayah (ayat_id ' + ayah.ayat_id + ')',
                        action: baseUrl + '/' + ayah.ayat_id + '/translation',
                        method: 'PUT',
                        data: ayah,
                        submitText: 'Save Translation'
                    });
                });
            });
        })();
    </script>
@endpush
