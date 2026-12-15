@extends('admin.layouts.app')

@section('title', 'Audit log')
@section('page-title', 'Audit log')

@section('content')
<div class="flex flex-wrap gap-2 mb-4">
    <a href="{{ route('admin.audit') }}" class="px-3 py-1.5 rounded-full text-sm font-medium {{ $type === '' ? 'bg-gray-900 text-white' : 'bg-white border text-gray-700' }}">All</a>
    @foreach($types as $t)
        <a href="{{ route('admin.audit', ['type' => $t]) }}" class="px-3 py-1.5 rounded-full text-sm font-medium capitalize {{ $type === $t ? 'bg-gray-900 text-white' : 'bg-white border text-gray-700' }}">{{ $t }}</a>
    @endforeach
</div>
<div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
    <table data-datatable class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
            <tr><th class="px-5 py-3">When</th><th class="px-5 py-3">Admin</th><th class="px-5 py-3">Action</th><th class="px-5 py-3">Details</th><th class="px-5 py-3">IP</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
        @forelse($actions as $a)
            <tr>
                <td class="px-5 py-3 whitespace-nowrap text-gray-600" data-order="{{ $a->created_at?->timestamp ?? 0 }}">{{ $a->created_at?->format('d M Y H:i') }}</td>
                <td class="px-5 py-3">{{ $a->admin?->name ?? '—' }}</td>
                <td class="px-5 py-3 font-medium">{{ str_replace(['.', '_'], [' › ', ' '], $a->action) }}</td>
                <td class="px-5 py-3 text-gray-700">{{ $a->summary }}</td>
                <td class="px-5 py-3 text-gray-500 whitespace-nowrap">{{ $a->ip }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="px-5 py-10 text-center text-gray-400">No admin actions recorded yet. Decisions on sellers, listings, disputes, orders, customers and settings appear here.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
