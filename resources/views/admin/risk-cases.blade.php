@if($riskCases->isNotEmpty())
<b style="font-size:18px">Chargebacks &amp; fraud alerts (from Stripe)</b>
<div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;overflow:hidden">
  @foreach($riskCases as $c)
    <div style="padding:16px 18px;border-bottom:1px solid #F3F4F6;display:flex;flex-direction:column;gap:8px">
      <b style="font-size:15px">{{ \App\Models\RiskCase::TYPES[$c->type] }} · ${{ number_format((float) $c->amount, 2) }} · {{ ucfirst($c->status) }}</b>
      <span style="font-size:13px;color:#4B5563">
        {{ $c->order?->tracking_number ?? 'No matching order' }} · {{ str_replace('_', ' ', (string) $c->reason) }}
        @if($c->due_by && $c->status === 'open') · <b style="color:#B91C1C">Evidence due {{ $c->due_by->format('M j, Y H:i') }} UTC</b> @endif
        @if($c->evidence_submitted_at) · Evidence submitted {{ $c->evidence_submitted_at->format('M j') }} @endif
        @if($c->note) · {{ $c->note }} @endif
        @if($c->type === 'chargeback' || $c->order)
          · <a href="https://dashboard.stripe.com/{{ $c->livemode ? '' : 'test/' }}{{ $c->type === 'chargeback' ? 'disputes/' . $c->stripe_id : 'payments/' . $c->order->stripe_payment_intent }}" target="_blank" rel="noopener" style="font-weight:700">Open in Stripe</a>
        @endif
      </span>
      @if($c->status === 'open')
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          @if($c->type !== 'chargeback')
            <button data-post="{{ route('admin.risk.decide', $c) }}" data-field-action="clear" data-confirm="Release this order? Only do this after checking the payment in Stripe." style="height:40px;padding:0 16px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Payment checked: release hold</button>
          @elseif($c->order && ! $c->evidence_submitted_at)
            <button data-post="{{ route('admin.risk.decide', $c) }}" data-field-action="draft" data-ask="Extra explanation for the bank (optional)" style="height:40px;padding:0 16px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Save evidence draft</button>
            <button data-post="{{ route('admin.risk.decide', $c) }}" data-field-action="submit" data-ask="Extra explanation for the bank (optional). This sends to the bank ONCE and cannot be edited. Press Cancel to stop." style="height:40px;padding:0 16px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Submit evidence to bank</button>
          @endif
        </div>
      @endif
    </div>
  @endforeach
</div>
@endif
