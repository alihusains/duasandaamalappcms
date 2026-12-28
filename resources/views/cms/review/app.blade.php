@extends('layouts.admin')

@section('title', 'Dua Review')

@section('content')
    @include('cms.majmuo._nav')

    <div class="duas-review-app">
        <div class="app">
            <header>
                <button class="back" id="backBtn" onclick="goBack()">← Back</button>
                <h1 id="appTitle">દુઆઓ</h1>
                <button class="home-btn" onclick="openHome()">Home</button>
                <button class="pending-btn" onclick="openReview()">Pending</button>
                <button class="media-btn" onclick="openMedia()">Media</button>
                <button class="sync-btn" onclick="openPending()">Sync</button>
                <button class="history-btn" onclick="openHistory()">History</button>
                <button class="db-btn" onclick="openDb()">DB</button>
                <button class="settings-btn" onclick="openSettings()">Settings</button>
            </header>
            <div class="searchbar">
                <input id="search" type="search" placeholder="Search category or item (Gujarati / English / id)…">
            </div>
            <div class="crumb" id="crumb"></div>
            <main id="view"></main>
        </div>
    </div>
@endsection

@push('styles')
    <link href="{{ asset('css/duas-review.css') }}" rel="stylesheet">
@endpush

@push('scripts')
    <script>
        window.REVIEW_SQL_URL = @json(route('admin.cms.review.sql'));
        window.DATA = @json($tree);
    </script>
    <script src="{{ asset('js/duas-review/app.js') }}"></script>
@endpush
