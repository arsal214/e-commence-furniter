@extends('layouts.pg')

@section('title', 'Chat with us')

@section('content')
<div class="mk-wrap" style="max-width:760px;padding-top:24px;padding-bottom:32px">
  <section class="pg-card">
    <h1>Chat with us</h1>
    <p class="pg-muted" style="margin:0">Peyton Ghalib support. We reply here and email you when we do.</p>
    @if($errors->any())<div class="pg-alert err" role="alert">{{ $errors->first() }}</div>@endif
    <div style="display:flex;flex-direction:column;gap:10px;max-height:460px;overflow-y:auto;padding:4px">
      @forelse($messages as $m)
        <div style="max-width:80%;align-self:{{ $m->from === 'buyer' ? 'flex-end' : 'flex-start' }};background:{{ $m->from === 'buyer' ? '#111827' : '#F3F4F6' }};color:{{ $m->from === 'buyer' ? '#fff' : '#111827' }};border-radius:16px;padding:10px 14px;font-size:14px;line-height:1.5;white-space:pre-line;word-break:break-word">{{ $m->body }}<br><span style="font-size:11px;opacity:.7">{{ $m->created_at->format('M j, g:i A') }}</span></div>
      @empty
        <p style="margin:0;font-size:14px;color:#4B5563">Write your question below.</p>
      @endforelse
    </div>
    <form method="POST" action="{{ route('support.send') }}" data-once style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      @csrf
      <textarea name="body" rows="3" required maxlength="2000" placeholder="Write a message…" aria-label="Message" style="flex:1 1 240px;min-width:0;border-radius:12px;border:1px solid #D1D5DB;padding:12px 14px;font-size:16px;font-family:inherit">{{ old('body') }}</textarea>
      <button type="submit" style="align-self:flex-end;height:46px;padding:0 22px;border-radius:999px;border:0;background:#C2410C;color:#fff;font-weight:800;cursor:pointer">Send</button>
    </form>
  </section>
</div>
@endsection
