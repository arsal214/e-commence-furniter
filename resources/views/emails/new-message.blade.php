@php
  $support = ! $conversation->seller_id;
  $title = $support
    ? ($message->from === 'admin' ? 'Peyton Ghalib support replied' : $conversation->buyer->name . ' wrote to support')
    : ($message->from === 'buyer' ? $conversation->buyer->name . ' wrote to your store' : $conversation->seller->store_name . ' replied');
  $link = $support
    ? ($message->from === 'admin' ? url('/support') : url('/admin/messages?u=' . $conversation->buyer_id))
    : ($message->from === 'buyer' ? url('/seller/messages?c=' . $conversation->id) : url('/my-account/messages?c=' . $conversation->id));
@endphp
<x-mail::message>
# {{ $title }}

> {{ \Illuminate\Support\Str::limit($message->body, 400) }}

<x-mail::button :url="$link">
Open the conversation
</x-mail::button>

Reply from your account so everything stays in one place. Peyton Ghalib will never ask you to pay or share card details by message.
</x-mail::message>
