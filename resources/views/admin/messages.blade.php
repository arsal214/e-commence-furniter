@extends('admin.layouts.app')

@section('title', 'Messages')
@section('page-title', 'Messages')

@section('content')
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  <div class="bg-white rounded-xl shadow-sm border border-gray-100" style="flex:1 1 240px;min-width:0">
    @forelse($threads as $t)
      @php $unread = $user?->id === $t->buyer_id ? 0 : $t->unreadFor('admin')->count(); @endphp
      <a href="{{ route('admin.messages', ['u' => $t->buyer_id]) }}" style="display:block;padding:12px 14px;border-bottom:1px solid #F3F4F6;background:{{ $user?->id === $t->buyer_id ? '#FFF1E8' : 'transparent' }}">
        <b style="font-size:14px">{{ $t->buyer->name }}</b> <span style="font-size:11px;color:#6B7280">{{ $t->buyer->seller ? 'Seller' : 'Buyer' }}</span>
        @if($unread)<span style="float:right;border-radius:999px;background:#C2410C;color:#fff;font-size:11px;font-weight:800;padding:1px 7px">{{ $unread }}</span>@endif
        <span style="display:block;font-size:13px;color:#4B5563;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $t->lastMessage?->body }}</span>
      </a>
    @empty
      <p style="padding:16px;font-size:14px;color:#6B7280">No chats yet. Start one from Customers, a seller, an order or a dispute.</p>
    @endforelse
  </div>
  <div class="bg-white rounded-xl shadow-sm border border-gray-100" style="flex:2 1 400px;min-width:0;padding:16px">
    @if($user)
      <p style="margin:0 0 12px"><b>{{ $user->name }}</b> · {{ $user->seller ? 'Seller: ' . $user->seller->store_name : 'Buyer' }} · {{ $user->email }}</p>
      @if($chats->isNotEmpty())
        <div style="margin:0 0 12px;padding:10px 12px;border:1px solid #E5E7EB;border-radius:12px;font-size:13px">
          <b>Buyer–seller chats</b>
          @foreach($chats as $c)
            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:6px">
              <span>{{ $c->buyer->name }} ↔ <a href="{{ route('admin.sellers.show', $c->seller_id) }}" style="font-weight:700;text-decoration:underline">{{ $c->seller->store_name ?: $c->seller->owner_name }}</a></span>
              <a href="{{ route('admin.messages', ['u' => $user->id, 'c' => $c->id]) }}" style="color:#C2410C;font-weight:700">{{ $chat?->id === $c->id ? 'Viewing' : 'View chat' }}</a>
            </div>
          @endforeach
        </div>
      @endif
      @if($chat)
        <p style="margin:0 0 8px;font-size:13px;color:#4B5563">Read only: {{ $chat->buyer->name }} (left) and {{ $chat->seller->store_name }} (right). <a href="{{ route('admin.messages', ['u' => $user->id]) }}" style="font-weight:700;text-decoration:underline">Back to support chat</a></p>
      @endif
      @if($errors->any())<p role="alert" style="color:#B91C1C;font-size:13px">{{ $errors->first() }}</p>@endif
    <div style="display:flex;flex-direction:column;gap:10px;max-height:460px;overflow-y:auto;padding:4px">
      @php $mine = $chat ? 'seller' : 'admin'; @endphp
      @forelse($messages as $m)
        <div style="max-width:80%;align-self:{{ $m->from === $mine ? 'flex-end' : 'flex-start' }};background:{{ $m->from === $mine ? '#111827' : '#F3F4F6' }};color:{{ $m->from === $mine ? '#fff' : '#111827' }};border-radius:16px;padding:10px 14px;font-size:14px;line-height:1.5;white-space:pre-line;word-break:break-word">{{ $m->body }}<br><span style="font-size:11px;opacity:.7">{{ $m->created_at->format('M j, g:i A') }}</span></div>
      @empty
        <p style="margin:0;font-size:14px;color:#4B5563">No messages yet. Write the first one.</p>
      @endforelse
    </div>
    @unless($chat)
    <form method="POST" action="{{ route('admin.messages.send', $user) }}" data-once style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      @csrf
      <textarea name="body" rows="3" required maxlength="2000" placeholder="Write a message…" aria-label="Message" style="flex:1 1 240px;min-width:0;border-radius:12px;border:1px solid #D1D5DB;padding:12px 14px;font-size:16px;font-family:inherit">{{ old('body') }}</textarea>
      <button type="submit" style="align-self:flex-end;height:46px;padding:0 22px;border-radius:999px;border:0;background:#C2410C;color:#fff;font-weight:800;cursor:pointer">Send</button>
    </form>
    @endunless
    @else
      <p style="font-size:14px;color:#6B7280">Pick a conversation.</p>
    @endif
  </div>
</div>
@endsection
