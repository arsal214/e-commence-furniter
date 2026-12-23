@extends('admin.layouts.app')

@section('title', 'Products')
@section('page-title', 'Products')

@section('content')
{{-- Top bar --}}
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-gray-500">
        {{ $products->count() }} product{{ $products->count() !== 1 ? 's' : '' }}
        @if($search) &nbsp;matching <span class="font-medium text-gray-700">"{{ $search }}"</span> @endif
    </p>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.products.export') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 transition-colors">
            <i class="mdi mdi-download"></i> Export CSV
        </a>
        <a href="{{ route('admin.products.import') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 transition-colors">
            <i class="mdi mdi-upload"></i> Import CSV
        </a>
        <a href="{{ route('admin.products.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-[#EA580C] text-white text-sm font-medium rounded-lg hover:bg-[#C2410C] transition-colors">
            <i class="mdi mdi-plus"></i> Add Product
        </a>
    </div>
</div>

{{-- Status filter tabs --}}
@php
    $tabs = [
        ''         => ['label' => 'All',      'count' => $counts['all']],
        'active'   => ['label' => 'Active',   'count' => $counts['active']],
        'inactive' => ['label' => 'Inactive', 'count' => $counts['inactive']],
    ];
@endphp
<div class="flex flex-wrap items-center gap-2 mb-4">
    @foreach ($tabs as $key => $tab)
        @php $isCurrent = (string) $status === $key; @endphp
        <a href="{{ route('admin.products.index', array_filter(['status' => $key ?: null, 'search' => $search ?: null])) }}"
           class="inline-flex items-center gap-2 px-3.5 py-2 text-sm font-medium rounded-lg border transition-colors
                  {{ $isCurrent
                        ? 'bg-[#EA580C] text-white border-[#EA580C]'
                        : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            {{ $tab['label'] }}
            <span class="inline-flex items-center justify-center min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-xs font-semibold
                         {{ $isCurrent ? 'bg-white/25 text-white' : 'bg-gray-100 text-gray-600' }}">
                {{ $tab['count'] }}
            </span>
        </a>
    @endforeach
</div>

{{-- Search bar --}}
<form method="GET" action="{{ route('admin.products.index') }}" class="mb-4">
    {{-- Keep the active status tab when searching --}}
    @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <div class="flex items-center gap-2">
        <div class="relative flex-1 max-w-md">
            <span class="absolute inset-y-0 left-3 flex items-center text-gray-400 pointer-events-none">
                <i class="mdi mdi-magnify text-lg"></i>
            </span>
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="Search by name, SKU or category…"
                class="w-full pl-9 pr-4 py-2.5 text-sm border border-gray-200 rounded-lg bg-white
                       focus:outline-none focus:ring-2 focus:ring-[#EA580C]/40 focus:border-[#EA580C]
                       placeholder-gray-400 transition-all"
                autofocus="{{ $search ? 'autofocus' : false }}"
            >
            @if($search)
            <a href="{{ route('admin.products.index', array_filter(['status' => $status ?: null])) }}"
               class="absolute inset-y-0 right-3 flex items-center text-gray-400 hover:text-gray-600">
                <i class="mdi mdi-close-circle text-base"></i>
            </a>
            @endif
        </div>
        <button type="submit"
                class="px-4 py-2.5 bg-[#EA580C] text-white text-sm font-medium rounded-lg
                       hover:bg-[#C2410C] transition-colors">
            Search
        </button>
    </div>
</form>

{{-- Scrolls sideways on phones rather than crushing eight columns. --}}
<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
    <table data-datatable="nosearch" class="w-full text-sm min-w-[880px]">
        <thead class="bg-gray-50 border-b border-gray-100">
            <tr>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Image</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Name</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Category</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Price</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Stock</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Tag</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Status</th>
                <th class="text-right px-5 py-3 font-medium text-gray-600">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($products as $product)
            <tr class="hover:bg-gray-50 transition-colors">
                <td class="px-5 py-3">
                    @if ($product->image)
                        @if (str_starts_with($product->image, 'assets/'))
                            <img src="{{ asset($product->image) }}" class="w-12 h-12 rounded-lg object-cover" alt="" loading="lazy">
                        @else
                            <img src="{{ Storage::url($product->image) }}" class="w-12 h-12 rounded-lg object-cover" alt="" loading="lazy">
                        @endif
                    @else
                        <div class="w-12 h-12 rounded-lg bg-gray-100 flex items-center justify-center">
                            <i class="mdi mdi-image-off text-gray-400"></i>
                        </div>
                    @endif
                </td>
                <td class="px-5 py-3">
                    <p class="font-medium text-gray-800">{{ $product->name }}</p>
                    @if ($product->sku)<p class="text-xs text-gray-400">SKU: {{ $product->sku }}</p>@endif
                </td>
                <td class="px-5 py-3 text-gray-600">{{ $product->category->name ?? '—' }}</td>
                <td class="px-5 py-3 text-gray-800 font-medium" data-order="{{ $product->price }}">
                    ${{ number_format($product->price, 2) }}
                    @if ($product->sale_price)
                        <span class="text-xs text-gray-400 block">sale: ${{ number_format($product->sale_price, 2) }}</span>
                    @endif
                </td>
                <td class="px-5 py-3">
                    <span class="{{ $product->stock > 0 ? 'text-gray-800' : 'text-red-500' }}">{{ $product->stock }}</span>
                </td>
                <td class="px-5 py-3">
                    @if ($product->tag)
                        @php
                            $tagColors = ['Sale' => 'bg-green-100 text-green-700', 'NEW' => 'bg-purple-100 text-purple-700', 'OFF' => 'bg-red-100 text-red-700', 'OFF1' => 'bg-orange-100 text-orange-700'];
                        @endphp
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $tagColors[$product->tag] ?? 'bg-gray-100 text-gray-600' }}">
                            {{ $product->tag }}
                        </span>
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>
                <td class="px-5 py-3">
                    @if ($product->is_active)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                            <i class="mdi mdi-check-circle text-xs"></i> Active
                        </span>
                    @else
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Inactive</span>
                    @endif
                </td>
                <td class="px-5 py-3 text-right">
                    <div class="flex items-center justify-end gap-2">
                        <a href="{{ route('admin.products.edit', $product) }}"
                           class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-[#EA580C] border border-[#EA580C] rounded-lg hover:bg-[#EA580C]/10 transition-colors">
                            <i class="mdi mdi-pencil"></i> Edit
                        </a>
                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}"
                              onsubmit="return confirm('Delete this product?')">
                            @csrf @method('DELETE')
                            <button type="submit"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-red-600 border border-red-200 rounded-lg hover:bg-red-50 transition-colors">
                                <i class="mdi mdi-delete"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="px-5 py-10 text-center text-gray-400">
                    @if($search)
                        No products match <span class="font-medium text-gray-600">"{{ $search }}"</span>@if($status) in <span class="font-medium text-gray-600">{{ $status }}</span>@endif.
                        <a href="{{ route('admin.products.index', array_filter(['status' => $status ?: null])) }}" class="text-[#EA580C] hover:underline ml-1">Clear search</a>
                    @elseif($status)
                        No <span class="font-medium text-gray-600">{{ $status }}</span> products.
                        <a href="{{ route('admin.products.index') }}" class="text-[#EA580C] hover:underline ml-1">View all</a>
                    @else
                        No products found. <a href="{{ route('admin.products.create') }}" class="text-[#EA580C] hover:underline">Add one?</a>
                    @endif
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
