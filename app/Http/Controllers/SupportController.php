<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Services\MessageService;
use Illuminate\Http\Request;

/** Chat between staff and any buyer or seller. */
class SupportController extends Controller
{
    public function __construct(private MessageService $messages) {}

    public function show(Request $request)
    {
        $thread = Conversation::where('buyer_id', $request->user()->id)->whereNull('seller_id')->first();
        if ($thread) {
            $this->messages->markRead($thread, 'buyer');
        }

        return view('support', ['messages' => $this->latest($thread)]);
    }

    public function send(Request $request)
    {
        return $this->post($request, $request->user(), 'buyer', route('support'));
    }

    public function adminIndex(Request $request)
    {
        $threads = Conversation::with('buyer.seller', 'lastMessage')->whereNull('seller_id')->whereHas('messages')->orderByDesc('last_message_at')->limit(100)->get();
        $user = $request->query('u') ? User::findOrFail((int) $request->query('u')) : $threads->first()?->buyer;
        $thread = $user ? Conversation::where('buyer_id', $user->id)->whereNull('seller_id')->first() : null;
        // This person's buyer-seller chats, for staff to check. Read only: nothing is marked read.
        $chats = $user ? Conversation::with('buyer', 'seller', 'lastMessage')->whereNotNull('seller_id')->whereHas('messages')
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->when($user->seller, fn ($q, $s) => $q->orWhere('seller_id', $s->id)))
            ->orderByDesc('last_message_at')->get() : collect();
        $chat = $request->query('c') ? ($chats->firstWhere('id', (int) $request->query('c')) ?? abort(404)) : null;
        if ($thread && ! $chat) {
            $this->messages->markRead($thread, 'admin');
        }

        return view('admin.messages', ['threads' => $threads, 'user' => $user, 'chats' => $chats, 'chat' => $chat, 'messages' => $this->latest($chat ?? $thread)]);
    }

    public function adminSend(Request $request, User $user)
    {
        return $this->post($request, $user, 'admin', route('admin.messages', ['u' => $user->id]));
    }

    private function post(Request $request, User $owner, string $from, string $back)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:' . MessageService::MAX_LENGTH]]);
        $result = $this->messages->send($this->messages->support($owner), $from, $request->user(), $data['body']);

        return $result === true ? redirect($back) : redirect($back)->with('error', $result)->withInput();
    }

    private function latest(?Conversation $thread)
    {
        return $thread ? $thread->messages()->latest('id')->limit(200)->get()->reverse() : collect();
    }
}
