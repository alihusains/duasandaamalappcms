@foreach ($nodes as $node)
    @php
        $children = $byParent[$node->id] ?? [];
        $hasChildren = count($children) > 0;
        $collapsed = $depth >= 1;
    @endphp
    <li class="tree-item" data-id="{{ $node->id }}">
        <div class="tree-row">
            <span class="drag-handle" title="Drag to reorder">⠿</span>
            @if ($hasChildren)
                <button type="button" class="toggle-tree" data-target="#cat-children-{{ $node->id }}">{{ $collapsed ? '▸' : '▾' }}</button>
            @else
                <span class="tree-spacer"></span>
            @endif
            @php
                $treeIsLeaf = !$hasChildren && ((isset($itemCounts[$node->id]) && (int) $itemCounts[$node->id] > 0) || (int) $node->is_last_level === 1);
            @endphp
            <span class="badge {{ $treeIsLeaf ? 'text-bg-secondary' : 'text-bg-info' }}">
                {{ $treeIsLeaf ? 'Leaf' : 'Folder' }}
            </span>
            <a href="{{ route('admin.cms.categories.show', $node->id) }}" class="tree-name">
                <span class="{{ $node->language_code === 'gu' ? 'lang-gu' : '' }}">{{ $node->lang_name }}</span>
                @if ($node->english_name && $node->english_name !== $node->lang_name)
                    <small class="text-muted">— {{ $node->english_name }}</small>
                @endif
            </a>
            <span class="text-muted small">#{{ $node->id }}</span>
            @if (isset($itemCounts[$node->id]))
                <span class="badge badge-soft">{{ $itemCounts[$node->id] }} items</span>
            @endif

            <span class="ms-auto tree-actions">
                <a href="{{ route('admin.cms.categories.show', $node->id) }}" class="btn btn-sm btn-outline-secondary" title="Open">
                    <i class="bi bi-folder2-open"></i>
                </a>
                <button type="button" class="btn btn-sm btn-outline-primary btn-cat-edit"
                        data-cat="{{ json_encode($node) }}" title="Edit category">
                    <i class="bi bi-pencil"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary btn-cat-add"
                        data-parent="{{ $node->id }}" data-lang="{{ $node->language_code }}" title="Add child category">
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
            </span>
        </div>

        @if ($hasChildren)
            <ul class="tree-children sortable {{ $collapsed ? 'd-none' : '' }}"
                id="cat-children-{{ $node->id }}"
                data-reorder-url="{{ route('admin.cms.categories.reorder') }}">
                @include('cms.categories._tree', ['nodes' => $children, 'byParent' => $byParent, 'itemCounts' => $itemCounts, 'depth' => $depth + 1])
            </ul>
        @endif
    </li>
@endforeach
