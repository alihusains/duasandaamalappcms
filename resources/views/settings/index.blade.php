@extends('layouts.admin')

@section('title', 'App Settings')

@php
    $switch = function (string $name, string $label, $value) {
        $checked = (bool) old($name, $value);
        return '<div class="form-check form-switch mb-0">'
            . '<input type="hidden" name="' . e($name) . '" value="0">'
            . '<input class="form-check-input" type="checkbox" role="switch" id="' . e($name) . '" name="' . e($name) . '" value="1" ' . ($checked ? 'checked' : '') . '>'
            . '<label class="form-check-label" for="' . e($name) . '">' . e($label) . '</label>'
            . '</div>';
    };
@endphp

@section('content')
    <form method="POST" action="{{ route('admin.settings.update') }}">
        @csrf

        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-phone me-1"></i> Application settings</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="android_version">Android Version *</label>
                        <input class="form-control" type="text" id="android_version" name="android_version" value="{{ old('android_version', $settings->android_version) }}" placeholder="1.15.0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ios_version">iOS Version *</label>
                        <input class="form-control" type="text" id="ios_version" name="ios_version" value="{{ old('ios_version', $settings->ios_version) }}" placeholder="1.14" required>
                    </div>
                    <div class="col-md-4">{!! $switch('android_force_update', 'Android Force Update?', $settings->android_force_update) !!}</div>
                    <div class="col-md-4">{!! $switch('ios_force_update', 'iOS Force Update?', $settings->ios_force_update) !!}</div>
                    <div class="col-md-4">{!! $switch('under_maintenance', 'Under maintenance (Android, iOS)', $settings->under_maintenance) !!}</div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-cash-coin me-1"></i> Donation settings</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="donation_android_version">Android Version *</label>
                        <input class="form-control" type="text" id="donation_android_version" name="donation_android_version" value="{{ old('donation_android_version', $settings->donation_android_version) }}" placeholder="1.15.0" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="donation_ios_version">iOS Version *</label>
                        <input class="form-control" type="text" id="donation_ios_version" name="donation_ios_version" value="{{ old('donation_ios_version', $settings->donation_ios_version) }}" placeholder="1.13" required>
                    </div>
                    <div class="col-md-6">{!! $switch('enable_android_donation', 'Enable donation for Android?', $settings->enable_android_donation) !!}</div>
                    <div class="col-md-6">{!! $switch('enable_ios_donation', 'Enable donation for iOS?', $settings->enable_ios_donation) !!}</div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <a class="btn btn-light" href="{{ route('admin.settings.edit') }}">Cancel</a>
            <button class="btn btn-primary" type="submit"><i class="bi bi-save"></i> Save</button>
        </div>
    </form>
@endsection
