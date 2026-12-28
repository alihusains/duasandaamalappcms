@foreach ($nodes as $node)
    @php
        $itemCount = (int) ($itemCounts[$node->id] ?? 0);
        $subCount = (int) ($childCounts[$node->id] ?? 0);
        // A category is a content leaf when it has no sub-categories; categories
        // with content lines but no children are also leaves. Empty categories
        // fall back to the stored is_last_level flag.
        if ($subCount > 0) {
            $isLeaf = false;
        } elseif ($itemCount > 0) {
            $isLeaf = true;
        } else {
            $isLeaf = (int) $node->is_last_level === 1;
        }
        $isGu = $node->language_code === 'gu';
        $quranTarget = $menuTargets[$node->id] ?? null;
    @endphp
    <tr data-id="{{ $node->id }}" class="cat-row">
        <td class="drag-cell">
            <span class="drag-handle" title="Drag to reorder"><i class="bi bi-grip-vertical"></i></span>
        </td>
        <td class="text-muted small font-monospace">#{{ $node->id }}</td>
        <td class="text-muted small font-monospace">{{ $node->sequence }}</td>
        <td>
            <div class="d-flex align-items-center gap-2">
                <span class="cat-icon {{ $isLeaf ? 'leaf' : 'folder' }}">
                    <i class="bi {{ $isLeaf ? 'bi-file-earmark-text' : 'bi-folder2' }}"></i>
                </span>
                <div class="min-w-0">
                    <a href="{{ route('admin.cms.categories.show', $node->id) }}"
                       class="fw-semibold text-decoration-none text-dark cat-name {{ $isGu ? 'lang-gu' : '' }}">
                        {{ $node->lang_name }}
                    </a>
                    @if ($node->english_name && $node->english_name !== $node->lang_name)
                        <div class="small text-muted">{{ $node->english_name }}</div>
                    @endif
                </div>
            </div>
        </td>
        <td>
            <span class="type-pill {{ $isLeaf ? 'leaf' : 'folder' }}">
                <i class="bi {{ $isLeaf ? 'bi-file-earmark-text' : 'bi-folder2' }}"></i>
                {{ $isLeaf ? 'Content Leaf' : 'Folder' }}
            </span>
        </td>
        <td class="text-nowrap">
            @if ($itemCount > 0)
                <span class="badge badge-soft" title="Duas / lines in this category"><i class="bi bi-journal-text me-1"></i>{{ $itemCount }} items</span>
            @endif
            @if ($subCount > 0)
                <span class="badge badge-soft" title="Sub-categories"><i class="bi bi-diagram-3 me-1"></i>{{ $subCount }}</span>
            @endif
            @if ($itemCount === 0 && $subCount === 0)
                <span class="text-muted small">Empty</span>
            @endif
        </td>
        <td><span class="badge badge-soft font-monospace text-uppercase">{{ $node->language_code }}</span></td>
        <td class="text-end">
            <div class="cat-actions">
                @if ($quranTarget)
                    @if ($quranTarget->target_type === 'surah_list')
                        <a href="{{ route('admin.cms.quran.index') }}" class="btn btn-sm btn-open-content"><i class="bi bi-journals"></i> Open Quran</a>
                    @elseif ($quranTarget->target_type === 'juz_list')
                        <a href="{{ route('admin.cms.quran.juz.index') }}" class="btn btn-sm btn-open-content"><i class="bi bi-grid-3x3-gap"></i> Open Juz</a>
                    @elseif ($quranTarget->target_type === 'page_list')
                        <a href="{{ route('admin.cms.quran.page.index') }}" class="btn btn-sm btn-open-content"><i class="bi bi-file-earmark-text"></i> Open Pages</a>
                    @elseif ($quranTarget->target_type === 'ruku_list')
                        <a href="{{ route('admin.cms.quran.ruku.index') }}" class="btn btn-sm btn-open-content"><i class="bi bi-list-columns-reverse"></i> Open Ruku</a>
                    @endif
                @elseif ($isLeaf)
                    <a href="{{ route('admin.cms.categories.show', $node->id) }}" class="btn btn-sm btn-open-content" title="Edit content lines and media">
                        <i class="bi bi-pencil-square"></i> Content / Media
                    </a>
                @else
                    <a href="{{ route('admin.cms.categories.index', ['parent' => $node->id, 'lang' => $node->language_code]) }}" class="btn btn-sm btn-open-folder" title="Open this folder">
                        <i class="bi bi-folder2-open"></i> Open
                    </a>
                    @if ($itemCount > 0)
                        <a href="{{ route('admin.cms.categories.show', $node->id) }}" class="btn btn-sm btn-outline-secondary" title="Manage items in this folder">
                            <i class="bi bi-journal-text"></i>
                        </a>
                    @endif
                @endif
                <button type="button" class="btn btn-sm btn-outline-primary btn-cat-edit"
                        data-cat="{{ json_encode($node) }}" title="Edit category">
                    <i class="bi bi-pencil"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary btn-cat-add"
                        data-parent="{{ $node->id }}" data-lang="{{ $node->language_code }}" title="Add sub-category">
                    <i class="bi bi-plus-lg"></i>
                </button>
                <form method="POST" action="{{ route('admin.cms.categories.move', $node->id) }}">
                    @csrf
                    <input type="hidden" name="direction" value="up">
                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move up"><i class="bi bi-arrow-up"></i></button>
                </form>
                <form method="POST" action="{{ route('admin.cms.categories.move', $node->id) }}">
                    @csrf
                    <input type="hidden" name="direction" value="down">
                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Move down"><i class="bi bi-arrow-down"></i></button>
                </form>
                <form method="POST" action="{{ route('admin.cms.categories.destroy', $node->id) }}"
                      data-confirm="Delete '{{ $node->lang_name }}'? All sub-categories and items inside it will also be deleted.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </td>
    </tr>
@endforeach
