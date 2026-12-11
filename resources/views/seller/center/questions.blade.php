@extends('seller.center.layout')
@section('title', 'Questions from buyers')

@section('content')
<p style="font-size:14px;color:#4B5563;margin:0 0 12px">Answers are public on the listing, so every shopper sees them. Quick answers sell more.</p>
<div class="sc-tabs">
  <a href="{{ route('seller.questions') }}" class="{{ $tab === 'open' ? 'on' : '' }}">Needs answer</a>
  <a href="{{ route('seller.questions', ['tab' => 'all']) }}" class="{{ $tab === 'all' ? 'on' : '' }}">All questions</a>
</div>
<div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;overflow:hidden">
  @forelse($questions as $q)
    <div style="padding:14px 18px;border-bottom:1px solid #F3F4F6;display:flex;flex-direction:column;gap:8px">
      <span style="font-size:12px;color:#6B7280"><a href="{{ $q->product ? route('product-details', $q->product->slug) . '#questions' : '#' }}" style="font-weight:700">{{ $q->product?->name }}</a> · {{ $q->user?->name }} · {{ $q->created_at->diffForHumans() }}@if($q->is_hidden) · <b>Hidden</b>@endif</span>
      <b style="font-size:15px">Q: {{ $q->question }}</b>
      @if($q->answered_at)<span style="font-size:14px;color:#374151">A: {{ $q->answer }}</span>@endif
      <form method="POST" action="{{ route('seller.questions.answer', $q) }}" data-once style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">@csrf
        <textarea name="answer" rows="2" maxlength="2000" required placeholder="{{ $q->answered_at ? 'Edit your answer' : 'Write your answer' }}" aria-label="Answer"
                  style="flex:1 1 320px;border-radius:12px;border:1px solid #D1D5DB;padding:10px 12px;font-size:14px;font-family:inherit">{{ $q->answer }}</textarea>
        <button class="pg-btn sm" type="submit">{{ $q->answered_at ? 'Update answer' : 'Post answer' }}</button>
      </form>
      @unless($q->is_hidden)
        <form method="POST" action="{{ route('seller.questions.answer', $q) }}">@csrf<input type="hidden" name="hide" value="1"><button class="pg-btn ghost sm" type="submit" style="color:#B91C1C">Hide (spam or off-topic)</button></form>
      @endunless
    </div>
  @empty
    <p style="padding:20px;margin:0;color:#4B5563">No questions waiting. Nice work!</p>
  @endforelse
</div>
{{ $questions->links() }}
@endsection
