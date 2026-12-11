<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use Illuminate\Http\Request;

/** Shoppers save a listing page with its filters and get new matches by email. */
class SavedSearchController extends Controller
{
    /** Only these query keys are kept, so a saved search is a search and nothing else. */
    private const KEYS = ['q', 'min', 'max', 'instock', 'sale', 'top', 'offers', 'condition', 'spec', 'sort'];

    public function store(Request $request)
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2000']]);
        $parts = parse_url($data['url']);
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $params);
        $params = array_intersect_key($params, array_flip(self::KEYS));

        abort_unless(MarketController::baseFor($path, $params), 422, 'Only shop, search and category pages can be saved.');
        $user = $request->user();
        if ($user->savedSearches()->count() >= SavedSearch::MAX_PER_USER) {
            return back()->with('error', 'You can save up to ' . SavedSearch::MAX_PER_USER . ' searches. Delete one first.');
        }

        $name = $params['q'] ?? ucwords(str_replace(['category/', '-'], ['', ' '], $path === 'shop' ? 'All products' : $path));
        $base = MarketController::filter(MarketController::baseFor($path, $params), $params);
        $user->savedSearches()->create(['name' => mb_substr($name, 0, 120), 'path' => $path, 'params' => $params ?: null, 'last_seen_id' => (int) $base->max('products.id')]);

        return back()->with('success', 'Search saved. We will email you when new listings match it.');
    }

    public function update(Request $request, SavedSearch $search)
    {
        abort_unless($search->user_id === $request->user()->id, 404);
        $search->update(['email_alerts' => $request->boolean('email_alerts')]);

        return back()->with('success', $search->email_alerts ? 'Email alerts are on.' : 'Email alerts are off.');
    }

    public function destroy(Request $request, SavedSearch $search)
    {
        abort_unless($search->user_id === $request->user()->id, 404);
        $search->delete();

        return back()->with('success', 'Saved search deleted.');
    }
}
