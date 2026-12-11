{{-- Public questions and the seller's answers. Only seller listings take questions. --}}
@if($product->seller_id)
@php
  $qs = $product->questions()->where('is_hidden', false)->whereNotNull('answered_at')->latest('answered_at')->take(10)->get();
  $mine = auth()->check() ? $product->questions()->where('user_id', auth()->id())->whereNull('answered_at')->latest()->get() : collect();
  $own = auth()->check() && $product->seller?->user_id === auth()->id();
@endphp
<section id="questions" style="margin-top:48px;max-width:820px;display:flex;flex-direction:column;gap:14px">
  <h2 style="margin:0;font-size:22px;font-weight:800;letter-spacing:-.02em">Questions &amp; answers</h2>
  @forelse($qs as $q)
    <div style="border-top:1px solid #E5E7EB;padding-top:12px;display:flex;flex-direction:column;gap:6px;font-size:15px;line-height:1.5">
      <span><b>Q:</b> {{ $q->question }}</span>
      <span style="color:#374151"><b>A:</b> {{ $q->answer }} <small style="color:#6B7280">· {{ $product->seller?->store_name }}, {{ $q->answered_at->format('M j, Y') }}</small></span>
    </div>
  @empty
    <span style="font-size:14px;color:#4B5563">No questions yet. Ask the seller anything about this item.</span>
  @endforelse
  @foreach($mine as $q)
    <span style="font-size:14px;color:#92400E;background:#FEF3C7;border-radius:12px;padding:8px 12px">Your question "{{ $q->question }}" is waiting for the seller's answer.</span>
  @endforeach
  @unless($own)
    @auth
      <form method="POST" action="{{ route('questions.store', $product->slug) }}" data-once style="display:flex;gap:8px;flex-wrap:wrap">@csrf
        <input name="question" required minlength="5" maxlength="500" placeholder="Ask a question about this item" aria-label="Your question"
               style="flex:1 1 260px;height:46px;border-radius:999px;border:1.5px solid #D1D5DB;padding:0 16px;font-size:15px">
        <button type="submit" style="height:46px;padding:0 20px;border-radius:999px;border:0;background:#111827;color:#FFFFFF;font-weight:800;cursor:pointer">Ask</button>
      </form>
      @error('question')<span style="color:#B91C1C;font-size:13px">{{ $message }}</span>@enderror
    @else
      <a href="{{ route('login') }}" style="font-weight:700;font-size:14px">Sign in to ask a question</a>
    @endauth
  @endunless
</section>
@endif
