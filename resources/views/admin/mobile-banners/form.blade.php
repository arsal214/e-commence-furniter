@extends('admin.layouts.app')

@php($editing = $banner->exists)
@section('title', $editing ? 'Edit banner' : 'Add banner')
@section('page-title', $editing ? 'Edit mobile banner' : 'Add mobile banner')

@section('content')

<div class="mb-4">
    <a href="{{ route('admin.mobile-banners.index') }}" class="text-sm text-gray-500 hover:text-[#EA580C]"><i class="mdi mdi-arrow-left"></i> Back to banners</a>
</div>

<form action="{{ $editing ? route('admin.mobile-banners.update', $banner) : route('admin.mobile-banners.store') }}" method="POST" enctype="multipart/form-data" class="max-w-3xl">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-5">
        @php($input = 'w-full text-sm border border-gray-200 rounded-lg px-3 py-2 outline-none focus:border-[#EA580C]')
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Title <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="{{ old('title', $banner->title) }}" required maxlength="120" class="{{ $input }}" placeholder="e.g. Winter sale">
            @error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Subtitle</label>
            <input type="text" name="subtitle" value="{{ old('subtitle', $banner->subtitle) }}" maxlength="160" class="{{ $input }}" placeholder="e.g. Up to 40% off home and kitchen">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Button text (leave empty for no button)</label>
                <input type="text" name="button_text" value="{{ old('button_text', $banner->button_text) }}" maxlength="30" class="{{ $input }}" placeholder="Shop now">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Order</label>
                <input type="number" name="sort_order" min="0" value="{{ old('sort_order', $banner->sort_order ?? 0) }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">When tapped, open</label>
                <select name="target_type" id="tt" class="{{ $input }}">
                    @foreach (['none' => 'Nothing', 'category' => 'A category', 'product' => 'A product'] as $k => $v)
                        <option value="{{ $k }}" @selected(old('target_type', $banner->target_type ?? 'none') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Category (or product slug)</label>
                <input type="text" name="target" list="cats" value="{{ old('target', $banner->target) }}" class="{{ $input }}" placeholder="category slug, or the product's slug">
                <datalist id="cats">@foreach ($categories as $c)<option value="{{ $c->slug }}">{{ $c->name }}</option>@endforeach</datalist>
                @error('target')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Image {{ $editing ? '' : '*' }} (1200 x 525 px, max 4 MB)</label>
            @if ($editing)<img src="{{ Storage::url($banner->image) }}" class="w-60 rounded-lg mb-2" alt="">@endif
            <input type="file" name="image" accept="image/*" {{ $editing ? '' : 'required' }} class="text-sm">
            @error('image')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $banner->is_active))> Show in the app
        </label>
        <button type="submit" class="px-5 py-2 bg-[#EA580C] text-white text-sm font-medium rounded-lg hover:bg-[#C2410C]">{{ $editing ? 'Save changes' : 'Add banner' }}</button>
    </div>
</form>
@endsection
