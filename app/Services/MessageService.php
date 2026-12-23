<?php

namespace App\Services;

use App\Mail\NewMessageMail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/** Messages between a shopper and a store. One conversation per shopper and store. */
class MessageService
{
    public const MAX_LENGTH = 2000;
    public const PER_HOUR = 30;

    /** The shopper's conversation with a store, started if there is none. Only live stores can be written to first. */
    public function open(User $buyer, Seller $seller): Conversation
    {
        return Conversation::firstOrCreate(['buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
    }

    /** A user's (buyer or seller) conversation with Peyton Ghalib staff. */
    public function support(User $user): Conversation
    {
        return Conversation::firstOrCreate(['buyer_id' => $user->id, 'seller_id' => null]);
    }

    /** @return true|string true when sent, otherwise what to tell the person */
    public function send(Conversation $conversation, string $from, User $author, string $body): true|string
    {
        $body = trim(strip_tags($body));
        if ($from === 'buyer' && $conversation->seller_id && \App\Models\SellerBlock::blocks($conversation->seller_id, $author->id)) {
            return \App\Models\SellerBlock::MESSAGE;
        }
        if ($conversation->seller_id && \Illuminate\Support\Facades\DB::table('buyer_blocks')->where('user_id', $conversation->buyer_id)->where('seller_id', $conversation->seller_id)->exists()) {
            return $from === 'buyer' ? 'You blocked this store. Unblock it in Account > Blocked stores to write again.' : 'This customer is not receiving messages.';
        }
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            return 'Write a message of up to ' . self::MAX_LENGTH . ' characters.';
        }
        $key = 'message-send:' . $author->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            return 'You are sending messages very quickly. Please try again in a little while.';
        }
        RateLimiter::hit($key, 3600);

        $message = $conversation->messages()->create(['from' => $from, 'body' => $body]);
        $conversation->update(['last_message_at' => now()]);
        $this->notify($conversation, $message);
        $this->push($conversation, $message);

        return true;
    }

    /** Marks what the other side wrote as read by this side. */
    public function markRead(Conversation $conversation, string $side): void
    {
        $conversation->unreadFor($side)->update(['read_at' => now()]);
    }

    public function unreadForBuyer(User $user): int
    {
        return Message::whereHas('conversation', fn ($q) => $q->where('buyer_id', $user->id))->where('from', 'seller')->whereNull('read_at')->count();
    }

    public function unreadForSeller(Seller $seller): int
    {
        return Message::whereHas('conversation', fn ($q) => $q->where('seller_id', $seller->id))->where('from', 'buyer')->whereNull('read_at')->count();
    }

    /** A push for every message (the app shows the sender and the first words). Offers arrive here too, as "[Offer] ..." messages. */
    protected function push(Conversation $conversation, Message $message): void
    {
        $conversation->loadMissing('buyer', 'seller');
        $toSeller = $message->from === 'buyer' && $conversation->seller_id;
        $to = $toSeller ? $conversation->seller?->user_id : ($message->from === 'buyer' ? null : $conversation->buyer_id);
        if (! $to) {
            return; // a shopper writing to staff, or a store with no owner
        }
        $who = $toSeller ? ($conversation->buyer?->name ?: 'A customer') : ($conversation->seller?->store_name ?: 'Peyton Ghalib support');
        app(PushService::class)->send($to, $who, \Illuminate\Support\Str::limit($message->body, 120), ['screen' => 'thread', 'id' => $conversation->id, 'mode' => $toSeller ? 'seller' : 'buyer']);
    }

    /** One email per conversation every ten minutes, however many messages arrive in between. */
    protected function notify(Conversation $conversation, Message $message): void
    {
        if (! Cache::add("message-mail:{$conversation->id}:{$message->from}", 1, now()->addMinutes(10))) {
            return;
        }
        $conversation->loadMissing('buyer', 'seller.user');
        $to = ! $conversation->seller_id
            ? ($message->from === 'admin' ? $conversation->buyer?->email : (config('mail.contact_to') ?: config('mail.from.address')))
            : ($message->from === 'buyer' ? ($conversation->seller?->wantsEmail('messages') ? $conversation->seller?->user?->email : null) : $conversation->buyer?->email);
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->send(new NewMessageMail($conversation, $message));
        } catch (\Throwable $e) {
            Log::warning('New-message email failed: ' . $e->getMessage());
        }
    }
}
