<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\ProductQuestion;
use App\Services\MessageService;
use Illuminate\Http\Request;

/** Seller Center: answer shoppers' questions; answers are public on the listing. */
class QuestionController extends Controller
{
    public function index(Request $request)
    {
        $seller = $request->user()->seller;
        $tab = $request->query('tab', 'open');
        $questions = ProductQuestion::with('product', 'user')->whereHas('product', fn ($p) => $p->where('seller_id', $seller->id))
            ->when($tab === 'open', fn ($q) => $q->whereNull('answered_at')->where('is_hidden', false))
            ->latest()->paginate(20)->withQueryString();

        return view('seller.center.questions', compact('seller', 'questions', 'tab'));
    }

    public function answer(Request $request, ProductQuestion $question, MessageService $messages)
    {
        $seller = $request->user()->seller;
        abort_unless($question->product?->seller_id === $seller->id, 404);
        $data = $request->validate(['answer' => ['nullable', 'string', 'max:2000'], 'hide' => ['nullable', 'boolean']]);

        if ($request->boolean('hide')) {
            $question->update(['is_hidden' => true]);

            return back()->with('status', 'Question hidden from the listing.');
        }
        abort_unless(filled($data['answer'] ?? null), 422);
        $question->update(['answer' => trim(strip_tags($data['answer'])), 'answered_at' => now(), 'is_hidden' => false]);
        $messages->send($messages->open($question->user, $seller), 'seller', $request->user(),
            "[Answer about \"{$question->product->name}\"] Q: {$question->question} A: {$question->answer}");

        return back()->with('status', 'Answer posted on the listing.');
    }
}
