<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ShoppingList;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Etsy/Amazon-style lists and gift registries. */
class ShoppingListController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'type' => ['nullable', Rule::in(['list', 'registry'])],
            'event_date' => ['nullable', 'date', 'after:yesterday'], 'is_public' => ['nullable', 'boolean'], 'product' => ['nullable', 'string', 'max:40'],
        ]);
        if ($user->shoppingLists()->count() >= ShoppingList::MAX_PER_USER) {
            return back()->with('error', 'You can have up to ' . ShoppingList::MAX_PER_USER . ' lists.');
        }
        $type = $data['type'] ?? 'list';
        $list = $user->shoppingLists()->create(['name' => trim(strip_tags($data['name'])), 'type' => $type,
            'is_public' => $type === 'registry' || $request->boolean('is_public'), 'event_date' => $type === 'registry' ? ($data['event_date'] ?? null) : null]);
        if ($p = Product::fromRef($data['product'] ?? null)) {
            $list->items()->firstOrCreate(['product_id' => $p->id]);
        }

        return back()->with('success', "\"{$list->name}\" created.");
    }

    public function update(Request $request, ShoppingList $list)
    {
        $this->own($request, $list);
        if ($request->has('address_id')) {
            $data = $request->validate(['address_id' => ['nullable', Rule::exists('user_addresses', 'id')->where('user_id', $request->user()->id)]]);
            $list->update(['address_id' => $data['address_id'] ?: null]);

            return back()->with('success', $list->address_id ? 'Gifts can now ship straight to you. Guests never see your address.' : 'Guests will enter the delivery address themselves.');
        }
        $list->update(['is_public' => $list->type === 'registry' || $request->boolean('is_public')]);

        return back()->with('success', $list->is_public ? 'Anyone with the link can now see this list.' : 'This list is private now.');
    }

    public function destroy(Request $request, ShoppingList $list)
    {
        $this->own($request, $list);
        $list->delete();

        return back()->with('success', 'List deleted.');
    }

    public function addItem(Request $request, ShoppingList $list)
    {
        $this->own($request, $list);
        $data = $request->validate(['product' => ['required', 'string', 'max:40'], 'qty_wanted' => ['nullable', 'integer', 'min:1', 'max:99'], 'note' => ['nullable', 'string', 'max:200']]);
        $p = Product::fromRef($data['product']);
        abort_unless($p && Product::visible()->whereKey($p->id)->exists(), 404);
        if ($list->items()->count() >= ShoppingList::MAX_ITEMS) {
            return back()->with('error', 'This list is full.');
        }
        $list->items()->updateOrCreate(['product_id' => $p->id], ['qty_wanted' => $data['qty_wanted'] ?? 1, 'note' => filled($data['note'] ?? null) ? trim(strip_tags($data['note'])) : null]);

        return back()->with('success', "Added to \"{$list->name}\".");
    }

    public function removeItem(Request $request, ShoppingList $list, int $item)
    {
        $this->own($request, $list);
        $list->items()->whereKey($item)->delete();

        return back()->with('success', 'Removed from the list.');
    }

    /** The shareable page. Private lists are only for their owner. */
    public function show(Request $request, string $uuid)
    {
        $list = ShoppingList::where('uuid', $uuid)->with(['user:id,name', 'items.product' => fn ($q) => $q->visible()])->firstOrFail();
        $owner = $request->user()?->id === $list->user_id;
        abort_unless($list->is_public || $owner, 404);
        // Registry: how many of each the guests already bought (paid orders since the list was made).
        $bought = $list->type === 'registry' ? \App\Models\OrderItem::where('shopping_list_id', $list->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))
            ->selectRaw('product_id, sum(qty) as n')->groupBy('product_id')->pluck('n', 'product_id') : collect();

        return view('lists.show', ['list' => $list, 'owner' => $owner, 'bought' => $bought]);
    }

    protected function own(Request $request, ShoppingList $list): void
    {
        abort_unless($list->user_id === $request->user()->id, 404);
    }
}
