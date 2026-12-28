@extends('layouts.admin')
@section('title', 'Quran Menu')
@section('content')
    <div class="d-flex gap-2 mb-3">
        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-journals me-1"></i> Surahs &amp; Ayahs
        </a>
        <a href="{{ route('admin.cms.quran-menu.index') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-list-nested me-1"></i> Menu
        </a>
    </div>
<div class="card">
  <div class="card-header d-flex align-items-center"><span><i class="bi bi-list-nested me-1"></i> Quran Menu</span><span class="badge badge-soft ms-2">{{ $items->count() }} items</span></div>
  <div class="table-responsive">
    <table class="table mb-0 align-middle"><thead><tr><th>Seq</th><th>Slug</th><th>English</th><th>Gujarati</th><th>Node</th><th>Target</th><th>Status</th><th>Visible</th><th></th></tr></thead><tbody>
    @foreach($items as $row)
      <tr><td>{{ $row->sequence }}</td><td><code>{{ $row->slug }}</code></td><td>{{ $row->title_en }}</td><td class="lang-gu">{{ $row->title_gu }}</td><td>{{ $row->node_type }}</td><td>{{ $row->target_type }} #{{ $row->target_id }}</td><td>{{ $row->content_status }}</td><td>{{ $row->is_visible ? 'Yes' : 'No' }}</td><td><form method="POST" action="{{ route('admin.cms.quran-menu.destroy', $row->id) }}" data-confirm="Delete this Quran menu item?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
    @endforeach
    </tbody></table>
  </div>
</div>
@endsection
