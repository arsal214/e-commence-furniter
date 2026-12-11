<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductQuestion;
use App\Services\MessageService;
use Illuminate\Http\Request;

/** Shoppers ask a listing's seller a public question. */
class QuestionController extends Controller
{
    public function store(Request $request, string $slug, MessageService $messages)
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:5', 'max:500']]);
        $product = Product::visible()->whereNotNull('seller_id')->where('slug', $slug)->with('seller')->firstOrFail();
        abort_if($product->seller->user_id === $request->user()->id, 403);

        $q = ProductQuestion::create(['product_id' => $product->id, 'user_id' => $request->user()->id, 'question' => trim(strip_tags($data['question']))]);
        $messages->send($messages->open($request->user(), $product->seller), 'buyer', $request->user(), "[Question about \"{$product->name}\"] {$q->question}");

        return redirect(route('product-details', $product->slug) . '#questions')->with('success', 'Question sent. The answer will show here and in your messages.');
    }
}
