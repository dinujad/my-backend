@extends('layouts.admin')

@section('title', 'Christmas Season')

@section('content')
<h1 class="text-2xl font-bold text-gray-900 mb-2 flex items-center gap-2">
    <i class="bi bi-snow text-brand-red"></i> Christmas Season
</h1>
<p class="text-sm text-gray-500 mb-6 max-w-3xl">
    Pick the categories for the Christmas season. Their products appear in the animated Christmas frame on the home page
    and on the <span class="font-mono">/christmas-special</span> page, and a highlighted <strong>Christmas Special</strong> item is added to the menu.
</p>

<form method="POST" action="{{ route('admin.christmas-season.update') }}" class="max-w-3xl">
    @csrf @method('PUT')

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
        <label class="flex items-start gap-3 cursor-pointer">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" name="enabled" value="1" class="mt-1 h-4 w-4 accent-red-600" @checked(old('enabled', $season->enabled ? '1' : '0') == '1')>
            <span>
                <span class="block text-sm font-semibold text-gray-800">Turn on the Christmas season</span>
                <span class="block text-xs text-gray-500 mt-0.5">Shows the home page frame, the menu item and the Christmas Special page. Nothing shows until at least one category is selected.</span>
            </span>
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Heading</label>
                <input type="text" name="title" maxlength="120" value="{{ old('title', $season->title) }}"
                       class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-brand-red">
                @error('title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Menu label</label>
                <input type="text" name="menu_label" maxlength="40" value="{{ old('menu_label', $season->menu_label) }}"
                       class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-brand-red">
                @error('menu_label')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Sub-heading</label>
            <input type="text" name="subtitle" maxlength="255" value="{{ old('subtitle', $season->subtitle) }}"
                   class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-brand-red">
            @error('subtitle')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Products in the home page frame</label>
            <input type="number" name="home_limit" min="4" max="40" value="{{ old('home_limit', $season->home_limit) }}"
                   class="w-32 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-brand-red">
            <p class="text-xs text-gray-400 mt-1">The home page slider shows up to this many. The Christmas Special page shows them all.</p>
            @error('home_limit')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    @php
        $selected = array_map('intval', (array) old('category_ids', $season->category_ids ?? []));
    @endphp

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 mt-6">
        <div class="flex items-center justify-between mb-1">
            <h2 class="text-sm font-semibold text-gray-800">Christmas categories</h2>
            <span class="text-xs text-gray-500"><span id="xmas-count">{{ count($selected) }}</span> selected</span>
        </div>
        <p class="text-xs text-gray-500 mb-4">Selecting a parent category also includes the products in all of its sub-categories.</p>
        @error('category_ids')<p class="text-xs text-red-600 mb-3">{{ $message }}</p>@enderror

        <div class="space-y-3">
            @forelse($parents as $parent)
                <div class="rounded-lg border border-gray-100 p-3">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="category_ids[]" value="{{ $parent->id }}" class="xmas-cat h-4 w-4 accent-red-600" @checked(in_array($parent->id, $selected, true))>
                        <span class="text-sm font-semibold text-gray-800">{{ $parent->name }}</span>
                        <span class="text-xs text-gray-400">({{ $parent->products_count }})</span>
                        @unless($parent->is_active)<span class="text-[10px] rounded bg-gray-100 px-1.5 py-0.5 text-gray-500">inactive</span>@endunless
                    </label>
                    @if($childrenOf->has($parent->id))
                        <div class="mt-2 ml-6 grid gap-1.5 sm:grid-cols-2">
                            @foreach($childrenOf[$parent->id] as $child)
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="category_ids[]" value="{{ $child->id }}" class="xmas-cat h-4 w-4 accent-red-600" @checked(in_array($child->id, $selected, true))>
                                    <span class="text-sm text-gray-700">{{ $child->name }}</span>
                                    <span class="text-xs text-gray-400">({{ $child->products_count }})</span>
                                    @unless($child->is_active)<span class="text-[10px] rounded bg-gray-100 px-1.5 py-0.5 text-gray-500">inactive</span>@endunless
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm text-gray-500">No categories yet.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-6">
        <button type="submit" class="flex items-center gap-2 bg-brand-red text-white px-6 py-2.5 rounded-lg font-medium hover:bg-red-dark transition">
            <i class="bi bi-save"></i> Save Christmas season
        </button>
    </div>
</form>

<script>
    document.querySelectorAll('.xmas-cat').forEach(function (box) {
        box.addEventListener('change', function () {
            document.getElementById('xmas-count').textContent = document.querySelectorAll('.xmas-cat:checked').length;
        });
    });
</script>
@endsection
