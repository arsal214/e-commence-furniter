@extends('admin.layouts.app')

@section('title', 'Mobile banners')
@section('page-title', 'Mobile app banners')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-gray-500">Banners shown at the top of the mobile app's Home screen. Lower order number shows first. Best image size: 1200 x 525 px.</p>
    <a href="{{ route('admin.mobile-banners.create') }}"
       class="inline-flex items-center gap-2 px-4 py-2 bg-[#EA580C] text-white text-sm font-medium rounded-lg hover:bg-[#C2410C] transition-colors">
        <i class="mdi mdi-plus"></i> Add banner
    </a>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]">
        <thead class="bg-gray-50 border-b border-gray-100">
            <tr>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Image</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Title</th>
                <th class="text-left px-5 py-3 font-medium text-gray-600">Opens</th>
                <th class="text-center px-5 py-3 font-medium text-gray-600">Order</th>
                <th class="text-center px-5 py-3 font-medium text-gray-600">Status</th>
                <th class="text-right px-5 py-3 font-medium text-gray-600">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($banners as $b)
            <tr class="hover:bg-gray-50">
                <td class="px-5 py-3"><img src="{{ Storage::url($b->image) }}" class="w-28 h-12 rounded object-cover bg-gray-100" alt=""></td>
                <td class="px-5 py-3">
                    <p class="font-medium text-gray-800">{{ $b->title }}</p>
                    @if ($b->subtitle)<p class="text-xs text-gray-400">{{ $b->subtitle }}</p>@endif
                </td>
                <td class="px-5 py-3 text-gray-600">{{ $b->target_type === 'none' ? 'Nothing' : ucfirst($b->target_type).': '.$b->target }}</td>
                <td class="px-5 py-3 text-center text-gray-700">{{ $b->sort_order }}</td>
                <td class="px-5 py-3 text-center">
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $b->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $b->is_active ? 'Active' : 'Hidden' }}</span>
                </td>
                <td class="px-5 py-3 text-right space-x-2">
                    <a href="{{ route('admin.mobile-banners.edit', $b) }}" class="inline-flex px-3 py-1.5 text-xs font-medium text-[#EA580C] border border-[#EA580C] rounded-lg hover:bg-[#EA580C]/10">Edit</a>
                    <form action="{{ route('admin.mobile-banners.destroy', $b) }}" method="POST" class="inline" onsubmit="return confirm('Delete this banner?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="inline-flex px-3 py-1.5 text-xs font-medium text-red-600 border border-red-300 rounded-lg hover:bg-red-50">Delete</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">No banners yet. The app shows a default welcome banner until you add one.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
