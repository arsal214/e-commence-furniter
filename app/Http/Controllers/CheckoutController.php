<?php

namespace App\Http\Controllers;

use App\Mail\AccountCreatedMail;
use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderSettlement;
use App\Services\PayPalService;
use App\Services\WelcomeOfferService;
use App\Services\TikTokEventsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stripe\Stripe;
use Stripe\PaymentIntent;

class CheckoutController extends Controller
{
    /** @var array<int,int|null> product id => seller id for the order being created */
    protected array $sellerIds = [];

    public function __construct(
        protected CartService $cart,
        protected TikTokEventsService $tiktok,
        protected PayPalService $paypal,
        protected OrderSettlement $settlement,
        protected WelcomeOfferService $welcome,
        protected \App\Services\ShippingService $shipping,
        protected \App\Services\MetaEventsService $meta,
    ) {}

    /**
     * Fire CompletePayment for a paid order.
     *
     * The event_id is derived from the order id rather than randomly generated, so
     * a refreshed Stripe return page cannot register the purchase twice.
     */
    protected function trackCompletePayment(Order $order, Request $request): void
    {
        $properties = [
            'content_type' => 'product',
            'contents'     => $this->tiktok->contents($order->items),
            'currency'     => 'USD',
            'value'        => (float) $order->total,
        ];

        $eventId = 'CompletePayment.order-' . $order->id;

        $this->tiktok->track(
            'CompletePayment',
            $eventId,
            $properties,
            $this->tiktok->buildUser($request, $order->email, $order->phone),
            $request->fullUrl(),
        );

        // Redirect to thank-you follows — flash the twin to the next request.
        $this->tiktok->queueBrowserEvent('CompletePayment', $eventId, $properties);
    }

    public function index()
    {
        if ($this->cart->count() === 0) {
            return redirect()->route('cart')->with('error', 'Your cart is empty.');
        }

        $cartSubtotal = $this->cart->total();
        if ($this->shipping->addonOnlyBelowThreshold($this->cart->items(), $cartSubtotal)) {
            return redirect()->route('cart')->with('error', $this->addonMessage());
        }
        // Platform shipping plus what sellers charge for their own listings.
        $shippingCost = $this->shipping->forCart($cartSubtotal);

        $shippingOptions = [
            'free'  => ['label' => $shippingCost > 0 ? 'Standard shipping' : 'Free Shipping', 'cost' => $shippingCost],
            // 'fast'  => ['label' => 'Fast Shipping',   'cost' => 10],
            // 'local' => ['label' => 'Local Pickup',    'cost' => 15],
        ];

        // Meta InitiateCheckout: server twin of the browser event, same event_id.
        $icEventId = $this->meta->newEventId('InitiateCheckout');
        $icData    = $this->meta->cartData($this->cart->items());
        $this->meta->track('InitiateCheckout', $icEventId, $icData, $this->meta->buildUser(request()), request()->fullUrl());

        $couponQuote = app(\App\Services\CouponService::class)->quote($this->cart->items());
        $claim   = \App\Models\WelcomeClaim::find(session('welcome_claim_id'));
        $preview = $claim
            ? $this->welcome->validateAtCheckout($claim->email, max(0.0, $this->cart->total() - $couponQuote['discount']), 0.0)
            : null;
        $pointsQuote = app(\App\Services\RewardsService::class)->quote(auth()->user(), max(0.0, $this->cart->total() - $couponQuote['discount'] - ($preview['discount'] ?? 0.0)));
        $giftQuote = app(\App\Services\GiftCardService::class)->quote(auth()->user(), max(0.0, $this->cart->total() - $couponQuote['discount'] - ($preview['discount'] ?? 0.0) - $pointsQuote['discount'] + $shippingCost));

        return view('checkout', [
            'metaIcEventId'   => $icEventId,
            'shipRule'        => $this->shipping->enabled() ? ['threshold' => $this->shipping->threshold(), 'flat' => $this->shipping->flatRate()] : null,
            'welcomeEmail'    => $claim?->email,
            'welcomeDiscount' => $preview['discount'] ?? 0.0,
            'welcomeCode'     => $claim?->code,
            'prefill'         => auth()->user()?->addresses()->where('is_default', true)->first(), // the saved default address
            'registry'        => \App\Models\ShoppingList::shippableFromCart($this->cart->items()),
            'couponCode'      => $couponQuote['discount'] > 0 ? $couponQuote['code'] : null,
            'couponDiscount'  => $couponQuote['discount'],
            'pointsUsed'      => $pointsQuote['points'],
            'pointsDiscount'  => $pointsQuote['discount'],
            'giftDiscount'    => $giftQuote,
            'cartItems'       => $this->cart->items(),
            'sellerNames'     => $this->cart->sellerNames($this->cart->items()),
            'cartTotal'       => $this->cart->total(),
            'shippingOptions' => $shippingOptions,
            'stripeKey'       => config('services.stripe.key'),
            'countries'       => config('checkout.countries', []),
            'defaultCountry'  => config('checkout.default_country', 'US'),
            'countryRules'    => $this->countryRulesForJs(),
            'orderBumps'      => $this->orderBumps(),
        ]);
    }

    /**
     * Up to two low-friction add-ons offered at checkout, both under $10 so the
     * ask stays a true impulse decision next to a basket the buyer has already
     * committed to.
     *
     * Slot one favours relevance — the cheapest eligible item sharing a
     * category with something already in the cart (a sofa buyer sees a cheap
     * cushion cover, not a random lamp). Slot two is any other eligible item,
     * picked at random so it doesn't always show the same product. Either slot
     * can come back empty — on an empty catalogue, when the cart already holds
     * everything eligible, or simply because nothing in the catalogue is under
     * $10 yet — and the section renders only what's left after that.
     */
    protected function orderBumps(): \Illuminate\Support\Collection
    {
        $cartIds = collect($this->cart->items())->pluck('id')->filter()->values();
        $eff     = 'COALESCE(NULLIF(sale_price, 0), price)';

        $eligible = Product::visible()
            ->where('stock', '>', 0)
            ->whereRaw("$eff < 10")
            ->when($cartIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $cartIds))
            ->get();

        $cartCategoryIds = $cartIds->isNotEmpty()
            ? Product::whereIn('id', $cartIds)->pluck('category_id')->filter()->unique()
            : collect();

        $relevant = $eligible->whereIn('category_id', $cartCategoryIds)
            ->sortBy(fn ($p) => $p->effective_price)
            ->first();

        // Second slot: the next-cheapest item in the same categories. Never a random
        // item from elsewhere in the catalogue: an unrelated add-on looks like noise.
        $second = $eligible->whereIn('category_id', $cartCategoryIds)
            ->reject(fn ($p) => $relevant && $p->id === $relevant->id)
            ->sortBy(fn ($p) => $p->effective_price)
            ->first();

        return collect([$relevant, $second])->filter()->values();
    }

    /**
     * The country table in a shape the checkout script can use.
     *
     * PCRE patterns cannot be handed to `new RegExp()` as-is — the delimiters and
     * trailing flags are PHP syntax and would be read as part of the pattern — so
     * each one is split into source + flags here. Config stays the single source
     * of truth: the client hint and the server rule are compiled from the same
     * string, and cannot drift into disagreeing about what a valid ZIP is.
     */
    protected function countryRulesForJs(): array
    {
        return collect(config('checkout.countries', []))
            ->map(function (array $country) {
                [$source, $flags] = $this->splitPattern($country['postal_regex'] ?? null);

                return [
                    'subdivision_label' => $country['subdivision_label'] ?? 'State',
                    'subdivisions'      => $country['subdivisions'] ?? [],
                    'postal_regex'      => $source,
                    // 'u' is valid in PHP but changes meaning in JS; only the
                    // case-insensitivity flag is meaningful to both.
                    'postal_flags'      => str_contains($flags, 'i') ? 'i' : '',
                    'postal_example'    => $country['postal_example'] ?? '',
                    'postal_required'   => (bool) ($country['postal_required'] ?? true),
                    'postal_label'      => $country['postal_label'] ?? 'ZIP / Postcode',
                    // Drives inputmode: a digits-only pattern gets the numeric keypad.
                    'postal_numeric'    => $source !== null && ! preg_match('/[a-z]/i', preg_replace('/\\\\[a-z]/i', '', $source)),
                ];
            })
            ->all();
    }

    /**
     * ZIP rules for a country: presence from `postal_required`, format from
     * `postal_regex`. A country with no pattern is length-checked only, rather
     * than having a US format silently imposed on it.
     */
    protected function zipRules(?array $country): array
    {
        $rules = ($country['postal_required'] ?? true)
            ? ['required', 'string', 'max:20']
            : ['nullable', 'string', 'max:20'];

        if (! empty($country['postal_regex'])) {
            $rules[] = 'regex:' . $country['postal_regex'];
        }

        return $rules;
    }

    /**
     * Split a delimited PCRE into [source, flags]. Returns [null, ''] when the
     * pattern is missing or malformed, which makes the caller skip ZIP format
     * checking for that country rather than reject every address in it.
     *
     * @return array{0: ?string, 1: string}
     */
    protected function splitPattern(?string $pattern): array
    {
        if (! is_string($pattern) || strlen($pattern) < 2) {
            return [null, ''];
        }

        $delimiter = $pattern[0];
        $end       = strrpos($pattern, $delimiter);

        if ($end === false || $end === 0) {
            return [null, ''];
        }

        return [substr($pattern, 1, $end - 1), substr($pattern, $end + 1)];
    }

    protected function addonMessage(): string
    {
        return 'Add-on items ship free with orders of ' . $this->shipping->money($this->shipping->threshold())
            . ' or more. Add another item to check out.';
    }

    public function store(Request $request)
    {
        if ($this->cart->count() === 0) {
            return redirect()->route('cart')->with('error', 'Your cart is empty.');
        }

        if (\App\Models\SellerBlock::anyBlocks(Product::whereIn('id', collect($this->cart->items())->pluck('id')->filter())->pluck('seller_id'), $request->user()?->id)) {
            return redirect()->route('cart')->with('error', \App\Models\SellerBlock::MESSAGE . ' Remove that store\'s items to check out.');
        }

        $countries = config('checkout.countries', []);

        // Gift registry: the address comes from the registry owner's saved address, on the server; the buyer never sees it.
        $registry = $request->boolean('ship_to_registry') ? \App\Models\ShoppingList::shippableFromCart($this->cart->items()) : null;
        if ($registry) {
            $a = $registry->address;
            $request->merge(['name' => $a->name ?: $registry->user->name, 'address' => $a->address, 'address2' => $a->address2, 'city' => $a->city,
                'state' => $a->state, 'zip' => $a->zip, 'country' => 'US'] + ($a->phone ? ['phone' => $a->phone] : []));
        }

        // Resolved before validation so the state and ZIP rules can be built for
        // the country actually submitted. An unknown code falls back to the
        // default, and the `in:` rule below still rejects the submission — this
        // only keeps rule construction from blowing up on garbage input.
        $countryCode = $request->input('country');
        $country     = $countries[$countryCode] ?? $countries[config('checkout.default_country', 'US')] ?? null;

        $subdivisions = array_keys($country['subdivisions'] ?? []);

        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|max:255',
            'phone'          => 'required|string|max:30',
            'city'           => 'required|string|max:100',
            'country'        => ['required', 'string', 'size:2', Rule::in(array_keys($countries))],
            // Required only where the country actually has subdivisions, so a
            // future country without them is not blocked by an unanswerable field.
            'state'          => $subdivisions
                ? ['required', 'string', Rule::in($subdivisions)]
                : ['nullable', 'string', 'max:64'],
            'zip'            => $this->zipRules($country),
            'address'        => 'required|string|max:255',
            'address2'       => 'nullable|string|max:255',
            'notes'          => 'nullable|string',
            'is_gift'        => 'nullable|boolean',
            'gift_message'   => 'nullable|string|max:300',
            'payment_method' => 'required|in:stripe,paypal',
            'shipping'       => 'required|in:free,fast,local',
            'agree'          => 'accepted',
            'order_bump'     => 'nullable|array',
            'order_bump.*'   => 'integer|exists:products,id',
        ], [
            'state.in'       => 'Choose a valid ' . strtolower($country['subdivision_label'] ?? 'state') . ' for the selected country.',
            'state.required' => 'Please choose a ' . strtolower($country['subdivision_label'] ?? 'state') . '.',
            'country.in'     => 'We do not currently ship to that country.',
            'zip.regex'      => 'Enter a valid postcode for the selected country, e.g. ' . ($country['postal_example'] ?? ''),
        ]);

        // Store codes uppercase regardless of how they arrived, so 'nj' and 'NJ'
        // are one value in reporting and in the Meta payload.
        $data['country'] = strtoupper($data['country']);
        if (! empty($data['state'])) {
            $data['state'] = strtoupper($data['state']);
        }

        // Order bump: added to the cart before any total is computed, so it flows
        // through pricing, the stock check and the order lines exactly like a
        // normally-added product. Re-checked server-side rather than trusted from
        // the form — the posted id is user input, and the item may have sold out
        // while the checkout page sat open.
        foreach ($data['order_bump'] ?? [] as $bumpId) {
            $bump = Product::visible()->where('id', $bumpId)
                ->first();

            if ($bump && $bump->effectiveStockFor(null, null) > $this->cart->getQty($bump->id, null, null)) {
                $this->cart->add($bump, 1, null, null);
            }
        }

        $subtotal = $this->cart->total();
        if ($this->shipping->addonOnlyBelowThreshold($this->cart->items(), $subtotal)) {
            return redirect()->route('cart')->with('error', $this->addonMessage());
        }

        // The cart may have sat open while someone else bought the last unit.
        if ($short = app(\App\Services\InventoryService::class)->shortfalls($this->cart->items())) {
            return redirect()->route('cart')->with('error', implode(' ', $short));
        }

        $shippingCosts = ['free' => $this->shipping->cost($subtotal), 'fast' => 10, 'local' => 15];
        $lineShipping  = $this->cart->lineShipping();
        $shippingCost  = $shippingCosts[$data['shipping']]; // platform part; sellers' own shipping is added after the welcome deal

        // Welcome offer: decided here from the database; nothing the browser sends
        // can change it. A rejected claim just means no discount, with a reason shown.
        $couponQuote = app(\App\Services\CouponService::class)->quote($this->cart->items());
        $couponDiscount = $couponQuote['discount'];
        $quote    = $this->welcome->validateAtCheckout($data['email'], max(0.0, $subtotal - $couponDiscount), $shippingCost, [
            'address' => $data['address'], 'address2' => $data['address2'] ?? null,
            'zip' => $data['zip'] ?? null, 'country' => $data['country'],
        ]);
        $discount = $quote['discount'];
        // The welcome deal's free shipping covers the platform's shipping, never what a seller charges (the seller is paid that in full).
        $shippingCost = round(max(0.0, $shippingCost - $quote['shipping_discount']) + array_sum($lineShipping), 2);
        $pointsQuote = app(\App\Services\RewardsService::class)->quote(auth()->user(), max(0.0, $subtotal - $couponDiscount - $discount));
        $pointsDiscount = $pointsQuote['discount'];
        $giftDiscount = app(\App\Services\GiftCardService::class)->quote(auth()->user(), max(0.0, round($subtotal - $couponDiscount - $discount - $pointsDiscount + $shippingCost, 2)));
        $total    = max(0.0, round($subtotal - $couponDiscount - $discount - $pointsDiscount - $giftDiscount + $shippingCost, 2));

        if ($quote['reason'] && $quote['reason'] !== 'below_minimum') {
            session()->flash('welcome_notice', \App\Services\WelcomeOfferService::REASONS[$quote['reason']]);
        }

        // Resolve the buyer's account (guest checkout, flow B).
        //  - logged in         → use their account
        //  - email is known    → attach the order to that account, but never log an
        //                        anonymous visitor in or touch its password
        //  - brand-new email   → guest order (user_id null); the thank-you page offers
        //                        an account. Legacy auto-create (temporary password,
        //                        must_reset flag, credentials emailed) stays behind
        //                        checkout.auto_create_account.
        $newUser       = null;
        $plainPassword = null;
        $buyerId       = auth()->id();

        if (! $buyerId) {
            $existing = User::where('email', $data['email'])->first();
            if ($existing) {
                $buyerId = $existing->id;
            } elseif (config('checkout.auto_create_account')) {
                $plainPassword = Str::password(12);
                $newUser = User::create([
                    'name'                => $data['name'],
                    'email'               => $data['email'],
                    'role'                => 'customer',
                    'password'            => Hash::make($plainPassword),
                    'must_reset_password' => true,
                ]);
                $buyerId = $newUser->id;
            }
        }

        // Double-click / retry guard. The same buyer, cart, email and total within 30 minutes
        // is one order: a second request waits for the first, then reuses its pending order
        // instead of creating a duplicate order and a second payment.
        $key = 'checkout:' . sha1(json_encode($this->cart->items()) . '|' . $data['email'] . '|' . $data['payment_method'] . '|' . $total);

        $order = \Illuminate\Support\Facades\Cache::lock('lock:' . $key, 30)->block(15, function () use ($key, $data, $request, $buyerId, $subtotal, $shippingCost, $discount, $quote, $total, $couponQuote, $pointsQuote, $giftDiscount, $lineShipping, $registry) {
            $existing = ($id = \Illuminate\Support\Facades\Cache::get($key)) ? Order::where('id', $id)->where('payment_status', 'pending')->first() : null;
            if ($existing) {
                return $existing;
            }

            $order = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request, $buyerId, $subtotal, $shippingCost, $discount, $quote, $total, $couponQuote, $pointsQuote, $giftDiscount, $lineShipping, $registry) {
                // Who sells each line, for payouts and the seller's own order list.
                $this->sellerIds = Product::whereIn('id', collect($this->cart->items())->pluck('id')->filter())->pluck('seller_id', 'id')->all();
                $order = Order::create([
                'user_id'         => $buyerId,
                'name'            => $data['name'],
                'email'           => $data['email'],
                'phone'           => $data['phone'],
                'city'            => $data['city'] ?? null,
                'state'           => $data['state'] ?? null,
                'zip'             => $data['zip'] ?? null,
                'country'         => $data['country'],
                'address'         => $data['address'],
                'address2'        => $data['address2'] ?? null,
                'notes'           => $data['notes'] ?? null,
                'registry_id'     => $registry?->id,
                'is_gift'         => ! empty($data['is_gift']),
                'gift_message'    => ! empty($data['is_gift']) && filled($data['gift_message'] ?? null) ? trim(strip_tags($data['gift_message'])) : null,
                'payment_method'  => $data['payment_method'],
                'payment_status'  => 'pending',
                'shipping'        => $data['shipping'],
                'subtotal'        => $subtotal,
                'shipping_cost'   => $shippingCost,
                'discount'        => $discount,
                'coupon_code'     => $couponQuote['discount'] > 0 ? $couponQuote['code'] : null,
                'coupon_discount' => $couponQuote['discount'],
                'points_used'     => $pointsQuote['points'],
                'points_discount' => $pointsQuote['discount'],
                'gift_card_discount' => $giftDiscount,
                'utm_source'      => session('attribution.utm_source'),
                'utm_medium'      => session('attribution.utm_medium'),
                'utm_campaign'    => session('attribution.utm_campaign'),
                'utm_content'     => session('attribution.utm_content'),
                'utm_term'        => session('attribution.utm_term'),
                'meta_fbp'        => $request->cookie('_fbp'),
                'meta_fbc'        => $request->cookie('_fbc') ?: (session('attribution.fbclid') ? 'fb.1.' . now()->getTimestampMs() . '.' . session('attribution.fbclid') : null),
                'client_ip'       => $request->ip(),
                'client_user_agent' => substr((string) $request->userAgent(), 0, 512),
                'welcome_claim_id' => $discount > 0 || $quote['shipping_discount'] > 0 ? $quote['claim']?->id : null,
                'total'           => $total,
                'status'          => 'pending',
                'tracking_number' => 'FRN-' . date('Y') . '-' . strtoupper(Str::random(8)),
            ]);

            // Each seller's coupon is shared over that seller's own lines, so the seller's payout is reduced by exactly their coupon.
            $perLine = [];
            foreach (collect($this->cart->items())->reject(fn ($i) => ! empty($i['bundle_id']))->groupBy(fn ($i) => $this->sellerIds[$i["id"]] ?? 0, true) as $sid => $lines) {
                if ($off = $couponQuote['bySeller'][$sid] ?? 0) {
                    $perLine += \App\Services\CouponService::allocate($off, $lines->map(fn ($i) => (float) $i['price'] * (int) $i['qty'])->all());
                }
            }

            // Save order items
            foreach ($this->cart->items() as $key2 => $item) {
                if (! empty($item['bundle_id'])) {
                    $this->expandBundleLine($order, $item);
                    continue;
                }

                OrderItem::create([
                    'order_id'   => $order->id,
                    'product_id' => $item['id'],
                    'seller_id'  => $this->sellerIds[$item['id']] ?? null,
                    'name'       => $item['name'],
                    'color'      => $item['color'] ?? null,
                    'size'       => $item['size'] ?? null,
                    'sku'        => $item['sku'] ?? null,
                    'price'      => $item['price'],
                    'qty'        => $item['qty'],
                    'total'      => $item['price'] * $item['qty'],
                    'coupon_discount' => $perLine[$key2] ?? 0,
                    'offer_id'   => $item['offer_id'] ?? null,
                    'shipping'   => $lineShipping[$key2] ?? 0,
                    'service'    => ($sp = Product::with('seller:id,pickup_city')->find($item['id'])) ? \App\Services\CartService::deliveryLabel($sp, $item) : null,
                    'personalization' => $item['personalization'] ?? null,
                    'shopping_list_id' => $item['list_id'] ?? null,
                ]);
                // An offer is bought once: the order now holds the agreed price.
                if (! empty($item['offer_id'])) {
                    \App\Models\Offer::whereKey($item['offer_id'])->update(['status' => 'purchased', 'order_id' => $order->id]);
                }
            }

                return $order;
            });

            \Illuminate\Support\Facades\Cache::put($key, $order->id, now()->addMinutes(30));

            return $order;
        });

        // A freshly auto-created account: sign the buyer in for this session and
        // email their temporary credentials. Done here (not per payment branch) so
        // both the PayPal and Stripe hand-offs get the same treatment.
        if ($newUser) {
            Auth::login($newUser);
            try {
                Mail::to($newUser->email)->send(new AccountCreatedMail($newUser, $plainPassword));
            } catch (\Exception $e) {
                \Log::warning('Account-created email failed for ' . $newUser->email . ': ' . $e->getMessage());
                \App\Models\EmailLog::recordFailure($newUser->email, AccountCreatedMail::class, $e->getMessage(), $newUser->id);
            }
        }

        // Gift cards, points and offers can cover the whole order: nothing is left to pay, so there is no payment step.
        if ((float) $order->total <= 0) {
            $order->load('items');
            $this->settlement->markPaid($order, 'gift_card', 0);
            $order->refresh();
            $this->settlement->sendConfirmation($order);
            $this->cart->clear();
            session()->put('recent_order', $order->tracking_number);

            return redirect()->route('thank-you');
        }

        if ($data['payment_method'] === 'paypal') {
            // A reused order (double-click) keeps its existing PayPal order.
            if (! $order->paypal_order_id) {
                $paypalOrder = $this->paypal->createOrder($total, (string) $order->id);
                $order->update([
                    'paypal_order_id' => $paypalOrder['id'],
                    'paypal_livemode' => $this->paypal->livemode(),
                ]);
            }

            return view('checkout-paypal', [
                'order'          => $order,
                'paypalOrderId'  => $order->paypal_order_id,
                'paypalClientId' => config('services.paypal.client_id'),
            ]);
        }

        // Stripe payment
        Stripe::setApiKey(config('services.stripe.secret'));

        // Reuses the order's existing intent (double-click) instead of minting a second.
        $intent = $this->paymentIntentFor($order);

        // Stamped here rather than derived at read time: the API keys get swapped
        // from test to live later, and this has to stay a fact about the moment
        // the payment was taken.
        $order->update([
            'stripe_payment_intent' => $intent->id,
            'stripe_livemode'       => $this->stripeLivemode(),
        ]);

        return view('checkout-stripe', [
            'order'        => $order,
            'clientSecret' => $intent->client_secret,
            'stripeKey'    => config('services.stripe.key'),
        ]);
    }

    /**
     * A bundle in the cart becomes one order line per component product, so
     * fulfilment and stock work on real products. The bundle price is spread over
     * the components in proportion to their regular prices; the last line absorbs
     * the rounding so the lines add up to exactly what the customer was charged.
     */
    protected function expandBundleLine(Order $order, array $line): void
    {
        $bundle = \App\Models\Bundle::with('items.product', 'items.variant')->findOrFail($line['bundle_id']);
        $sets   = (int) $line['qty'];
        $charge = round((float) $line['price'] * $sets, 2);
        $parts  = $bundle->items->map(fn ($i) => ['item' => $i, 'weight' => $i->unitPrice() * $i->qty * $sets]);
        $weight = max(0.01, $parts->sum('weight'));
        $left   = $charge;

        foreach ($parts->values() as $n => $part) {
            $i     = $part['item'];
            $total = $n === $parts->count() - 1 ? $left : round($charge * $part['weight'] / $weight, 2);
            $left  = round($left - $total, 2);
            $qty   = $i->qty * $sets;

            OrderItem::create([
                'order_id'    => $order->id,
                'product_id'  => $i->product_id,
                'seller_id'   => $i->product->seller_id,
                'name'        => $i->product->name,
                'color'       => $i->variant?->type === 'color' ? $i->variant->value : null,
                'size'        => $i->variant?->type === 'size' ? $i->variant->value : null,
                'sku'         => $i->variant?->sku ?? $i->product->sku,
                'price'       => round($total / $qty, 2),
                'qty'         => $qty,
                'total'       => $total,
                'bundle_id'   => $bundle->id,
                'bundle_name' => $bundle->name,
            ]);
        }
    }

    /**
     * The pay-by-link page for an order that was placed but never paid for.
     *
     * Reached from the payment-request email an admin sends by hand. The token
     * is the only credential — it is a long random string held on the order, so
     * knowing an order number or an email address is not enough to open it.
     */
    public function payLink(string $token)
    {
        $order = Order::with('items.product')->where('payment_token', $token)->firstOrFail();

        if ($order->payment_status === 'paid') {
            return redirect()->route('track-order', ['tracking' => $order->tracking_number])
                ->with('success', 'This order has already been paid — thank you! Nothing further is needed.');
        }

        if ($order->status === 'cancelled') {
            return redirect('/')->with('error', 'Order ' . $order->tracking_number . ' was cancelled, so it can no longer be paid. Please contact us if this is unexpected.');
        }

        Stripe::setApiKey(config('services.stripe.secret'));

        try {
            $intent = $this->paymentIntentFor($order);
        } catch (\Exception $e) {
            \Log::error('Pay link could not open a payment for order #' . $order->id . ': ' . $e->getMessage());

            return redirect('/')->with('error', 'We could not open the payment page just now. Please try again shortly, or reply to our email and we will help.');
        }

        // Already settled on Stripe's side but never recorded here — most likely
        // the customer closed the tab before the return redirect landed.
        if ($intent->status === 'succeeded') {
            // Through settlement, so sellers get their parcel and the commission is taken.
            if ($this->settlement->markPaid($order, 'stripe', (int) $intent->amount)) {
                $this->settlement->sendConfirmation($order);
            }

            return redirect()->route('track-order', ['tracking' => $order->tracking_number])
                ->with('success', 'This order has already been paid — thank you! Nothing further is needed.');
        }

        $order->update([
            'stripe_payment_intent' => $intent->id,
            'stripe_livemode'       => $this->stripeLivemode(),
        ]);

        return view('checkout-stripe', [
            'order'        => $order,
            'clientSecret' => $intent->client_secret,
            'stripeKey'    => config('services.stripe.key'),
            // No cart sits behind this page, so the "back to details" and "change
            // address" links would lead to an empty checkout.
            'payLink'      => true,
        ]);
    }

    /** Ask the card's bank to verify the buyer (OTP or bank app). The bank has the last word on whether it prompts. */
    public const THREE_D_SECURE = ['card' => ['request_three_d_secure' => 'challenge']];

    /**
     * A usable PaymentIntent for an order, reusing the existing one where we can.
     *
     * Minting a fresh intent on every visit would litter the Stripe dashboard
     * with abandoned intents for the same order and make reconciliation harder.
     * The existing one is reused unless it is unusable — gone, cancelled, or
     * created against the other set of keys — and its amount is re-synced in
     * case the order total moved since.
     */
    protected function paymentIntentFor(Order $order): PaymentIntent
    {
        $amount = (int) round($order->total * 100);

        if ($order->stripe_payment_intent) {
            try {
                $intent = PaymentIntent::retrieve($order->stripe_payment_intent);

                if ($intent->status === 'succeeded') {
                    return $intent;
                }

                if ($intent->status !== 'canceled') {
                    $changes = $intent->amount !== $amount ? ['amount' => $amount] : [];
                    // Intents made before 3D Secure was asked for; only while no card has been submitted.
                    if ($intent->status === 'requires_payment_method' && ($intent->payment_method_options?->card?->request_three_d_secure ?? null) !== 'challenge') {
                        $changes['payment_method_options'] = self::THREE_D_SECURE;
                    }
                    if ($changes) {
                        $intent = PaymentIntent::update($intent->id, $changes);
                    }

                    return $intent;
                }
            } catch (\Exception $e) {
                // Wrong key mode, deleted in a sandbox reset, or a malformed id.
                // A fresh intent below is the right recovery, not a hard failure.
                \Log::info('Reusing payment intent failed for order #' . $order->id . ': ' . $e->getMessage());
            }
        }

        return PaymentIntent::create([
            'amount'   => $amount,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => true], // Apple Pay / Google Pay / Link per dashboard settings
            'payment_method_options' => self::THREE_D_SECURE,
            'metadata' => ['order_id' => $order->id],
            'description' => 'Order ' . $order->tracking_number,
        ] + ($order->address ? ['shipping' => ['name' => $order->name, 'phone' => $order->phone, 'address' => array_filter([
            'line1' => $order->address, 'line2' => $order->address2, 'city' => $order->city, 'state' => $order->state, 'postal_code' => $order->zip, 'country' => $order->country,
        ])]] : []));
    }

    /**
     * Whether the configured Stripe keys are live or test, read from the key
     * prefix (`sk_live_` / `pk_test_` and friends).
     *
     * A test key can only ever create test payments and a live key only live
     * ones, so the prefix settles the question without trusting a field on the
     * API response — where a missing value would coerce to false and label a
     * real, paid order as a sandbox test.
     *
     * Returns null when no key is configured or the prefix is unrecognised, so
     * the admin shows "Mode unknown" rather than asserting something false. The
     * secret key is checked first because it is the key that actually takes the
     * money; if the two were ever mismatched, that is the one that decided.
     */
    protected function stripeLivemode(): ?bool
    {
        foreach ([config('services.stripe.secret'), config('services.stripe.key')] as $key) {
            $key = (string) $key;

            if (str_contains($key, '_live_')) {
                return true;
            }

            if (str_contains($key, '_test_')) {
                return false;
            }
        }

        return null;
    }

    public function stripeSuccess(Request $request)
    {
        $request->validate(['payment_intent' => 'required|string']);

        Stripe::setApiKey(config('services.stripe.secret'));
        $intent = PaymentIntent::retrieve($request->payment_intent);

        if ($intent->status === 'succeeded') {
            $order = Order::with('items')->where('stripe_payment_intent', $intent->id)->first();
            if ($order) {
                // Idempotent: the webhook may have settled this already. The amount
                // Stripe reports must match the total recomputed from the database.
                $this->settlement->markPaid(
                    $order, 'stripe', (int) $intent->amount,
                    StripeWebhookController::fingerprint($intent->id), $this->stripeLivemode(),
                );
                $order->refresh();

                if ($order->payment_status === 'paid') {
                    if ($this->settlement->claimPurchaseTracking($order)) {
                        $this->trackCompletePayment($order, $request);
                    }
                    $this->settlement->sendConfirmation($order);
                }
                $this->settlement->reportPurchase($order);
            }
            $this->cart->clear();

            if ($order) {
                session()->put('recent_order', $order->tracking_number);
            }

            // The order row is the preferred source, but if the lookup missed we
            // still have an authoritative amount on the succeeded intent. Falling
            // back to 0 here used to hand the Meta pixel a zero-value Purchase,
            // which Meta rejects as a malformed conversion.
            return redirect()->route('thank-you')
                ->with('order_total', $order?->total ?? ($intent->amount / 100));
        }

        return redirect()->route('checkout')->with('error', 'Payment was not completed. Please try again.');
    }

    /**
     * Captures the buyer's approved PayPal order and settles it server-side.
     *
     * Called by the checkout-paypal page's onApprove handler rather than via a
     * redirect, because the PayPal JS SDK approves in-page — there is no return
     * URL to hang a GET success route off, unlike Stripe's redirect flow above.
     */
    public function paypalCapture(Request $request, Order $order)
    {
        if ($order->payment_method !== 'paypal' || ! $order->paypal_order_id) {
            return response()->json(['error' => 'Invalid order.'], 422);
        }

        if ($order->payment_status === 'paid') {
            return response()->json(['redirect' => route('thank-you')]);
        }

        try {
            $capture = $this->paypal->captureOrder($order->paypal_order_id);
        } catch (\Exception $e) {
            \Log::warning('PayPal capture failed for order #' . $order->id . ': ' . $e->getMessage());

            return response()->json(['error' => 'Payment could not be confirmed. Please try again or contact us.'], 422);
        }

        if (($capture['status'] ?? null) !== 'COMPLETED') {
            return response()->json(['error' => 'Payment was not completed. Please try again.'], 422);
        }

        $order->load('items');
        $this->settlement->markPaid($order, 'paypal');
        $order->refresh();
        if ($this->settlement->claimPurchaseTracking($order)) {
            $this->trackCompletePayment($order, $request);
        }
        $this->settlement->sendConfirmation($order);
        $this->settlement->reportPurchase($order);

        $this->cart->clear();
        session()->put('recent_order', $order->tracking_number);
        // No redirect() here to flash through, so it's set by hand — the JS
        // client follows the JSON 'redirect' with its own window.location.
        session()->flash('order_total', $order->total);

        return response()->json(['redirect' => route('thank-you')]);
    }
}
