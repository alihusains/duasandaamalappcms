@extends('layouts.admin')
@section('title', 'Database Metadata')
@section('content')
<div class="card"><div class="card-header"><i class="bi bi-database-gear me-1"></i> db_meta</div><div class="card-body">
@foreach($rows as $row)
<form method="POST" action="{{ route('admin.cms.metadata.update', $row->key) }}" class="mb-3">@csrf @method('PUT')<label class="form-label"><code>{{ $row->key }}</code></label><div class="input-group"><input class="form-control" name="value" value="{{ $row->value }}"><button class="btn btn-primary">Save</button></div></form>
@endforeach
</div></div>
@endsection
