<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function store(Request $request, string $slug)
    {
        $request->validate([
            'rating'   => 'required|integer|min:1|max:5',
            'comment'  => 'nullable|string|max:1000',
            'photos'   => ['nullable', 'array', 'max:' . Review::MAX_PHOTOS],
            'photos.*' => [new \App\Rules\ImageSpec('review')],
        ]);

        $product = Product::visible()->where('slug', $slug)->firstOrFail();

        $existing = Review::where('product_id', $product->id)->where('user_id', auth()->id())->first();
        // New photos replace the old set; without new ones the old set stays.
        $photos = $existing?->photos;
        if ($request->hasFile('photos')) {
            collect($photos)->each(fn ($p) => \Illuminate\Support\Facades\Storage::disk('public')->delete($p));
            $photos = collect($request->file('photos'))->map(fn ($f) => $f->store('reviews', 'public'))->all();
        }

        Review::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => auth()->id()],
            [
                'rating'  => $request->rating,
                'comment' => $request->comment,
                'photos'  => $photos ?: null,
                // Earned from the reviewer's own paid orders, never self-declared.
                'is_verified' => Review::hasPurchased(auth()->id(), $product->id),
            ]
        );

        return back()->with('success', 'Thank you! Your review has been submitted.');
    }

    /** "Helpful" vote: one per shopper per review, and not on your own. */
    public function helpful(Request $request, Review $review)
    {
        abort_if($review->user_id === $request->user()->id, 403);
        if (\App\Models\ReviewVote::firstOrCreate(['review_id' => $review->id, 'user_id' => $request->user()->id])->wasRecentlyCreated) {
            $review->increment('helpful_count');
        }

        return redirect(url()->previous() . '#reviews');
    }
}
