{{-- resources/views/checkout.blade.php --}}
@extends('layouts.pg')

@section('title', 'Checkout — PeytonGhalib')
@section('robots', 'noindex, nofollow')

@php
    $itemCount = collect($cartItems)->sum('qty');
@endphp

@section('content')


<x-checkout.shell step="details" title="Checkout">

    <form method="POST" action="{{ route('checkout.store') }}" data-co-form novalidate>
        @csrf

        @if ($errors->any())
            <div class="co-alert" role="alert">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <div class="co__grid">

            {{-- ── Left: 1 Contact · 2 Delivery · 3 Payment ── --}}
            <div>
                <section class="co-panel">
                    <h2 class="co-panel__title">1. Contact</h2>
                    <p class="co-panel__hint">We'll send your order confirmation and tracking here. We ship within the US only.</p>

                    <div class="co-grid">
                        <div class="co-field co-field--full">
                            <label class="co-field__label" for="name">
                                Full name <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="name" name="name" type="text"
                                   value="{{ old('name', $prefill?->name ?? auth()->user()?->name) }}"
                                   placeholder="Jane Doe" autocomplete="name"
                                   data-validate data-label="Full name" required
                                   @error('name') aria-invalid="true" @enderror
                                   aria-describedby="name-error">
                            <p class="co-field__error @error('name') is-visible @enderror" id="name-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('name'){{ $message }}@enderror</span>
                            </p>
                        </div>

                        <div class="co-field">
                            <label class="co-field__label" for="email">
                                Email <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="email" name="email" type="email" inputmode="email"
                                   value="{{ old('email', auth()->user()?->email ?? $welcomeEmail) }}"
                                   placeholder="name@example.com" autocomplete="email"
                                   data-validate data-label="Email" required
                                   @error('email') aria-invalid="true" @enderror
                                   aria-describedby="email-error">
                            <p class="co-field__error @error('email') is-visible @enderror" id="email-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('email'){{ $message }}@enderror</span>
                            </p>
                        </div>

                        <div class="co-field">
                            <label class="co-field__label" for="phone">
                                Phone <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="phone" name="phone" type="tel" inputmode="tel"
                                   value="{{ old('phone', $prefill?->phone) }}"
                                   placeholder="+1 555 000 0000" autocomplete="tel"
                                   data-validate data-label="Phone" required
                                   @error('phone') aria-invalid="true" @enderror
                                   aria-describedby="phone-error">
                            <p class="co-field__error @error('phone') is-visible @enderror" id="phone-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('phone'){{ $message }}@enderror</span>
                            </p>
                        </div>
                    </div>
                </section>


                <section class="co-panel">
                    <h2 class="co-panel__title">2. Shipping address</h2>
                    <p class="co-panel__hint">Where should we deliver your order?</p>
                    @if($registry)
                        <label style="display:flex;gap:10px;align-items:flex-start;margin:0 0 14px;padding:12px 14px;border:1.5px solid #C2410C;border-radius:14px;font-size:14px;line-height:1.45">
                            <input type="checkbox" name="ship_to_registry" value="1" id="ship-registry" @checked(old('ship_to_registry', true)) style="margin-top:3px">
                            <span><b>Ship to {{ Str::before($registry->user->name, ' ') }}'s registry address</b> ({{ $registry->address->city }}, {{ $registry->address->state }}).<br>
                            <span style="color:#6B7280">For “{{ $registry->name }}”. Their full address stays private. Everything in this order ships there.</span></span>
                        </label>
                        <script>
                            document.addEventListener('DOMContentLoaded', function () {
                                var box = document.getElementById('ship-registry'), grid = box.closest('.co-panel').querySelector('.co-grid');
                                function sync() {
                                    grid.hidden = box.checked;
                                    grid.querySelectorAll('input,select').forEach(function (f) {
                                        if (box.checked && f.required) { f.dataset.req = '1'; f.required = false; }
                                        if (! box.checked && f.dataset.req) { f.required = true; }
                                    });
                                }
                                box.addEventListener('change', sync); sync();
                            });
                        </script>
                    @endif

                    <div class="co-grid">
                        <div class="co-field co-field--full">
                            <label class="co-field__label" for="address">
                                Address line 1 <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="address" name="address" type="text"
                                   value="{{ old('address', $prefill?->address) }}"
                                   placeholder="123 Main Street" autocomplete="address-line1"
                                   data-validate data-label="Address" required
                                   @error('address') aria-invalid="true" @enderror
                                   aria-describedby="address-error">
                            <p class="co-field__error @error('address') is-visible @enderror" id="address-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('address'){{ $message }}@enderror</span>
                            </p>
                        </div>

                        <div class="co-field co-field--full">
                            <label class="co-field__label" for="address2">Address line 2</label>
                            <input class="co-field__input" id="address2" name="address2" type="text"
                                   value="{{ old('address2', $prefill?->address2) }}"
                                   placeholder="Apartment, suite, etc. (optional)" autocomplete="address-line2">
                        </div>

                        <div class="co-field">
                            <label class="co-field__label" for="city">
                                City <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="city" name="city" type="text"
                                   value="{{ old('city', $prefill?->city) }}" placeholder="Your city" autocomplete="address-level2"
                                   data-validate data-label="Town / City" required
                                   @error('city') aria-invalid="true" @enderror
                                   aria-describedby="city-error">
                            <p class="co-field__error @error('city') is-visible @enderror" id="city-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('city'){{ $message }}@enderror</span>
                            </p>
                        </div>

                        <input type="hidden" id="country" name="country" value="US">

                        {{-- Options are rewritten by JS whenever country changes. The
                             full initial list is still rendered server-side so the
                             field works, and keeps its old() value on a validation
                             bounce, before any script runs. --}}
                        <div class="co-field" data-state-field>
                            <label class="co-field__label" for="state" data-state-label>
                                {{ $countries[$defaultCountry]['subdivision_label'] ?? 'State' }} <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <select class="co-field__input co-field__select" id="state" name="state"
                                    autocomplete="address-level1" data-validate data-label="State" required
                                    @error('state') aria-invalid="true" @enderror
                                    aria-describedby="state-error">
                                <option value="">Choose…</option>
                                @foreach (($countries[old('country', $defaultCountry)]['subdivisions'] ?? []) as $code => $name)
                                    <option value="{{ $code }}" @selected(old('state', $prefill?->state) === $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <p class="co-field__error @error('state') is-visible @enderror" id="state-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('state'){{ $message }}@enderror</span>
                            </p>
                        </div>

                        <div class="co-field">
                            <label class="co-field__label" for="zip" data-zip-label>
                                ZIP / Postcode <span class="co-field__req" aria-hidden="true">*</span><span class="co-sr">(required)</span>
                            </label>
                            <input class="co-field__input" id="zip" name="zip" type="text"
                                   value="{{ old('zip', $prefill?->zip) }}"
                                   placeholder="{{ $countries[$defaultCountry]['postal_example'] ?? '' }}"
                                   autocomplete="postal-code" inputmode="text"
                                   data-validate data-label="ZIP / Postcode" required
                                   @error('zip') aria-invalid="true" @enderror
                                   aria-describedby="zip-error">
                            <p class="co-field__error @error('zip') is-visible @enderror" id="zip-error" role="alert">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                                <span data-error-text>@error('zip'){{ $message }}@enderror</span>
                            </p>
                        </div>
                    </div>
                    <div class="co-grid" style="margin-top:4px">
                    <div class="co-field co-field--full" style="margin-bottom:0">
                        <label class="co-field__label" for="notes">Delivery notes <span style="font-weight:400;color:var(--co-muted)">(optional)</span></label>
                        <textarea class="co-field__area" id="notes" name="notes"
                                  placeholder="Leave at the side door, please." style="height:84px">{{ old('notes') }}</textarea>
                    </div>
                    <div class="co-field co-field--full" style="margin-bottom:0">
                        <label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="checkbox" name="is_gift" value="1" @checked(old('is_gift'))> This order is a gift (no prices on the packing slip)</label>
                        <textarea class="co-field__area" name="gift_message" maxlength="300" placeholder="Gift message (optional)" aria-label="Gift message" style="height:64px;margin-top:8px">{{ old('gift_message') }}</textarea>
                    </div>
                    </div>
                    {{-- data-cost is read by the script, so the displayed total always
                         matches whatever $shippingOptions the controller offers. --}}
                    <fieldset class="co-ship" style="border:0; padding:0; margin:18px 0 0; background:transparent !important; box-shadow:none">
                        <legend class="co-sr">Shipping method</legend>
                        <div class="co-panel__title" aria-hidden="true">3. Delivery</div>

                        @foreach ($shippingOptions as $key => $option)
                            <label class="co-choice">
                                <input class="co-choice__input" type="radio" name="shipping" value="{{ $key }}"
                                       data-cost="{{ $option['cost'] }}"
                                       @checked(old('shipping', array_key_first($shippingOptions)) === $key)>
                                <span class="co-choice__mark" aria-hidden="true"></span>
                                <span class="co-choice__label">{{ $option['label'] }}</span>
                                <span class="co-choice__price">
                                    {{ $option['cost'] > 0 ? '$' . number_format($option['cost'], 2) : 'Free' }}
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                </section>


                {{-- ── Order bump ──────────────────────────────────────────────
                     Up to two add-ons, unchecked by default. A pre-ticked box that
                     adds a charge is a dark pattern and, for a purchase rather than
                     a consent, a worse one than the terms checkbox below — so it
                     opts in, never out. The price is stated plainly and the total
                     updates live, so nothing about the cost is a surprise at the
                     moment of payment. --}}
                @if($orderBumps->isNotEmpty())
                <section class="co-panel co-bump" aria-labelledby="co-bump-title">
                    <h2 class="co-panel__title" id="co-bump-title">Add to your order</h2>
                    <p class="co-panel__hint">Popular extras under $10 — ship free with everything else.</p>

                    @php $oldBumps = (array) old('order_bump', []); @endphp
                    @foreach($orderBumps as $bump)
                    {{-- .co-check__input is visually hidden and its tick is drawn by the
                         adjacent .co-check__box via a `+` sibling selector, so that span
                         must stay immediately after the input — without it the checkbox
                         renders invisible and the offer looks like plain text. --}}
                    <label class="co-bump__row">
                        <input class="co-check__input co-bump__input" type="checkbox" name="order_bump[]"
                               id="co-bump-input-{{ $loop->index }}" value="{{ $bump->id }}"
                               data-price="{{ number_format($bump->effective_price, 2, '.', '') }}"
                               data-name="{{ $bump->name }}"
                               @checked(in_array($bump->id, $oldBumps))>
                        <span class="co-check__box" aria-hidden="true">
                            <svg width="12" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        </span>
                        <img src="{{ $bump->image ? (str_starts_with($bump->image, 'assets/') ? asset($bump->image) : \Storage::url($bump->image)) : asset('assets/logo/logo-mark.svg') }}"
                             alt="" class="co-bump__img" loading="lazy" decoding="async">
                        <span class="co-bump__body">
                            <span class="co-bump__name">{{ $bump->name }}</span>
                            <span class="co-bump__price">{{ $bump->display_price }}</span>
                        </span>
                    </label>
                    @endforeach
                </section>
                @endif


                <section class="co-panel" aria-labelledby="co-pay-title">
                    <h2 class="co-panel__title" id="co-pay-title">4. Payment</h2>
                    <p class="co-panel__hint">All transactions are secure and encrypted. Your card details are entered on the next step.</p>

                    {{-- Stripe is pre-selected: it's the lower-friction default for a
                         first-time buyer who hasn't decided to use PayPal specifically. --}}
                    <label class="co-choice">
                        <input class="co-choice__input" type="radio" name="payment_method" value="stripe"
                               @checked(old('payment_method', 'stripe') === 'stripe')>
                        <span class="co-choice__mark" aria-hidden="true"></span>
                        <span>
                            <span class="co-choice__label">Debit / Credit card</span>
                            <span class="co-choice__note">Processed securely</span>
                        </span>
                    </label>

                    <label class="co-choice">
                        <input class="co-choice__input" type="radio" name="payment_method" value="paypal"
                               @checked(old('payment_method') === 'paypal')>
                        <span class="co-choice__mark" aria-hidden="true"></span>
                        <span>
                            <span class="co-choice__label">PayPal</span>
                            <span class="co-choice__note">Pay with your PayPal balance, card, or Pay Later</span>
                        </span>
                    </label>

                    <div style="margin-top:18px">
                        <label class="co-check">
                            <input class="co-check__input" type="checkbox" name="agree" value="1"
                                   id="agree" data-validate data-label="The terms" required
                                   @checked(old('agree', true))
                                   @error('agree') aria-invalid="true" @enderror
                                   aria-describedby="agree-error">
                            <span class="co-check__box" aria-hidden="true">
                                <svg width="12" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            </span>
                            <span class="co-check__text">
                                I agree to the <a href="{{ url('/terms-and-conditions') }}">Terms &amp; Conditions</a>
                                and <a href="{{ route('refund-policy') }}">Refund Policy</a>.
                            </span>
                        </label>
                        <p class="co-field__error @error('agree') is-visible @enderror" id="agree-error" role="alert">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                            <span data-error-text>@error('agree'){{ $message }}@enderror</span>
                        </p>
                    </div>

                    <button class="co-submit" type="submit" data-co-submit>
                        <svg class="co-submit__spinner" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>
                        <span>Continue to payment</span>
                    </button>

                    <a class="co-back" href="{{ route('cart') }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                        Back to cart
                    </a>

                    <p class="co-secure">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        Secure, encrypted checkout
                    </p>

                    <div class="co-cards" aria-hidden="true">
                        <img src="{{ asset('assets/img/Payment/payment-01.png') }}" alt="" loading="lazy">
                        <img src="{{ asset('assets/img/Payment/payment-02.png') }}" alt="" loading="lazy">
                        <img src="{{ asset('assets/img/Payment/payment-03.png') }}" alt="" loading="lazy">
                    </div>
                </section>
            </div>

            {{-- ── Right: order summary + guarantees ──────── --}}
            <div class="co-summary">
                <section class="co-panel co-sumpanel" aria-labelledby="co-sum-title">
                    <details class="co-sumd" open>
                    <summary class="co-sumd__head"><span>Order summary <span style="font-weight:500; color:var(--co-muted)">({{ $itemCount }})</span></span><b data-co-total-mirror>${{ number_format($cartTotal, 2) }}</b></summary>
                    <p class="co-panel__hint" id="co-sum-title" style="margin-top:6px"><a href="{{ route('cart') }}" style="color:var(--co-gold-ink); font-weight:600; text-decoration:none">Edit cart</a></p>

                    @php
                        $sortedItems = collect($cartItems)->sortBy(fn ($i) => $sellerNames[$i['id'] ?? 0] ?? 'Peyton Ghalib')->values();
                        $prevSeller = null;
                    @endphp
                    <ul class="co-sum__items">
                        @foreach ($sortedItems as $item)
                        @php $thisSeller = $sellerNames[$item['id'] ?? 0] ?? 'Peyton Ghalib'; @endphp
                        @if ($thisSeller !== $prevSeller)<li class="co-group">Sold by {{ $thisSeller }}</li>@php $prevSeller = $thisSeller; @endphp @endif
                            <li class="co-sum__item">
                                <span class="co-sum__figure">
                                    @php
                                        $img = $item['image'] ?? null;
                                        $src = $img
                                            ? (Str::startsWith($img, 'assets/') ? asset($img) : Storage::url($img))
                                            : asset('assets/img/gallery/cart/cart-01.jpg');
                                    @endphp
                                    <img class="co-sum__thumb" src="{{ $src }}" alt="" width="54" height="54" loading="lazy">
                                    <span class="co-sum__qty">{{ $item['qty'] }}</span>
                                </span>

                                <span style="min-width:0">
                                    <span class="co-sum__name">{{ $item['name'] }}</span>
                                    @if (!empty($item['color']) || !empty($item['size']))
                                        <span class="co-sum__variant">
                                            {{ collect([$item['color'] ?? null, $item['size'] ?? null])->filter()->implode(' · ') }}
                                        </span>
                                    @endif
                                </span>

                                <span class="co-sum__line">${{ number_format($item['price'] * $item['qty'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="co-sum__rule"></div>


                    <div class="co-sum__row">
                        <span>Subtotal</span>
                        <span id="co-subtotal">${{ number_format($cartTotal, 2) }}</span>
                    </div>
                    {{-- Only rendered once the bump is actually ticked, so the summary
                         never shows a line for something the customer has not chosen. --}}
                    @if (($giftDiscount ?? 0) > 0)
                        <div class="co-sum__row" style="color:#2f7d4f"><span>Gift card balance</span><span>&minus;${{ number_format($giftDiscount, 2) }}</span></div>
                    @endif
                    @if (($pointsDiscount ?? 0) > 0)
                        <div class="co-sum__row" style="color:#2f7d4f"><span>Reward points ({{ number_format($pointsUsed) }})</span><span>&minus;${{ number_format($pointsDiscount, 2) }}</span></div>
                    @endif
                    @if (($couponDiscount ?? 0) > 0)
                        <div class="co-sum__row" style="color:#2f7d4f"><span>Coupon {{ $couponCode }}</span><span>&minus;${{ number_format($couponDiscount, 2) }}</span></div>
                    @endif
                    @if (($welcomeDiscount ?? 0) > 0)
                        <div class="co-sum__row" style="color:#2f7d4f">
                            <span>Welcome deal ({{ $welcomeEmail }})</span>
                            <span>&minus;${{ number_format($welcomeDiscount, 2) }}</span>
                        </div>
                    @endif
                    <div class="co-sum__row" id="co-bump-row" hidden>
                        <span id="co-bump-label">Added extra</span>
                        <span id="co-bump-amount">$0.00</span>
                    </div>
                    <div class="co-sum__row">
                        <span>Shipping</span>
                        <span id="co-shipping">Free</span>
                    </div>

                    <div class="co-sum__rule"></div>

                    <div class="co-sum__total">
                        <span>Total</span>
                        <b id="co-total">${{ number_format($cartTotal - ($welcomeDiscount ?? 0) - ($couponDiscount ?? 0) - ($pointsDiscount ?? 0) - ($giftDiscount ?? 0), 2) }}</b>
                    </div>
                    </details>
                </section>


                <section class="co-trust" aria-label="Our guarantees">
                    <div class="co-trust__row">
                        <span class="co-trust__ico"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg></span>
                        <span><b>30-day free returns</b><small>Changed your mind? Send it back, full refund.</small></span>
                    </div>
                    <div class="co-trust__row">
                        <span class="co-trust__ico"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg></span>
                        <span><b>Money-back guarantee</b><small>Refund if your order never arrives or isn't as described.</small></span>
                    </div>
                    <div class="co-trust__row">
                        <span class="co-trust__ico"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 18a2 2 0 1 0 4 0 2 2 0 0 0-4 0zM15 18a2 2 0 1 0 4 0 2 2 0 0 0-4 0z"/><path d="M3 6h11v10M14 9h4l3 3v6"/></svg></span>
                        <span><b>Tracked delivery</b><small>Tracking link by email the moment it ships.</small></span>
                    </div>
                </section>

                <p class="co-help">Questions? <a href="tel:+19294699864">+1 (929) 469-9864</a> &middot; <a href="mailto:info@peytonghalib.com">info@peytonghalib.com</a></p>
                <p class="co-help co-help--links"><a href="{{ route('refund-policy') }}">Refunds</a> <a href="{{ url('/terms-and-conditions') }}">Terms</a> <a href="{{ url('/privacy-policy') }}">Privacy</a></p>
            </div>

        </div>
    </form>

</x-checkout.shell>


@endsection


@push('styles')
<style>
.co-num { display: flex; align-items: center; gap: 10px; font-size: 18px; }
.co-num__n { display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: #111827; color: #fff; font-size: 13px; font-weight: 700; flex: none; }
.co-summary { display: flex; flex-direction: column; gap: 16px; }
.co-summary .co-panel + .co-panel { margin-top: 0; }
@media (min-width: 1025px) { .co-summary { position: sticky; top: 24px; } }
.co-sumd__head { display: flex; align-items: center; justify-content: space-between; list-style: none; cursor: pointer; font-size: 16px; font-weight: 700; }
.co-sumd__head::-webkit-details-marker { display: none; }
@media (min-width: 1025px) { .co-sumd__head { pointer-events: none; } .co-sumd__head b { display: none; } }
@media (max-width: 1024px) { .co__grid > .co-summary { order: -1; } .co-sumd__head::after { content: "\25BE"; margin-left: 8px; color: var(--co-muted); } .co-sumd[open] .co-sumd__head::after { content: "\25B4"; } }
.co-trust { display: flex; flex-direction: column; gap: 14px; padding: 18px 20px; border: 1px solid var(--co-border); border-radius: 18px; background: var(--co-surface); }
.co-trust__row { display: flex; gap: 12px; align-items: flex-start; font-size: 13.5px; }
.co-trust__row b { display: block; font-weight: 700; color: var(--co-text); }
.co-trust__row small { display: block; margin-top: 2px; color: var(--co-muted); font-size: 12.5px; line-height: 1.4; }
.co-trust__ico { flex: none; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 50%; background: rgba(234,88,12,.14); color: var(--co-gold-ink); }
.co-help { margin: 0; text-align: center; font-size: 12.5px; color: var(--co-muted); }
.co-help a { color: var(--co-gold-ink); text-decoration: none; margin: 0 6px; }
.co-help--links a { text-decoration: underline; }
.co-submit { height: 56px; border-radius: 999px; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    'use strict';

    var form = document.querySelector('[data-co-form]');
    if (!form) return;

    var SUBTOTAL = {{ (float) $cartTotal - (float) ($welcomeDiscount ?? 0) - (float) ($couponDiscount ?? 0) - (float) ($pointsDiscount ?? 0) - (float) ($giftDiscount ?? 0) }};
    var GOODS = {{ (float) $cartTotal }};                     // pre-discount: what the free-shipping threshold is judged on
    var SHIP_RULE = @json($shipRule);                        // null = shipping is free on every order

    /* ── Totals ─────────────────────────────────────────────────
       Cost comes from the radio's data-cost, rendered from the
       controller's $shippingOptions — no duplicated price table. */
    var shippingEl = document.getElementById('co-shipping');
    var totalEl    = document.getElementById('co-total');

    function money(n) { return '$' + n.toFixed(2); }

    /* Order bump(s): folded into the same total the shipping radios drive, so the
       figure the customer authorises always includes everything they ticked.
       The server re-adds each checked bump to the cart and recomputes
       independently — this is display only and is never what gets charged. */
    var bumpInputs = Array.prototype.slice.call(document.querySelectorAll('.co-bump__input'));
    var bumpRow    = document.getElementById('co-bump-row');
    var bumpAmount = document.getElementById('co-bump-amount');
    var bumpLabel  = document.getElementById('co-bump-label');

    function bumpCost() {
        return bumpInputs.reduce(function (sum, input) {
            if (!input.checked) return sum;
            var p = parseFloat(input.dataset.price);
            return sum + (isFinite(p) ? p : 0);
        }, 0);
    }

    function bumpNames() {
        return bumpInputs.filter(function (input) { return input.checked; })
            .map(function (input) { return input.dataset.name; })
            .filter(Boolean)
            .join(', ');
    }

    function refreshTotals() {
        var checked = form.querySelector('input[name="shipping"]:checked');
        var cost    = checked ? parseFloat(checked.dataset.cost || '0') : 0;
        var extra   = bumpCost();
        if (SHIP_RULE && checked && checked.value === 'free') {
            cost = (GOODS + extra + 0.00001 >= SHIP_RULE.threshold) ? 0 : SHIP_RULE.flat;   // display only; the server recomputes
        }

        if (shippingEl) shippingEl.textContent = cost > 0 ? money(cost) : 'Free';

        if (bumpRow) {
            bumpRow.hidden = extra <= 0;
            if (extra > 0 && bumpAmount) bumpAmount.textContent = money(extra);
            if (extra > 0 && bumpLabel) bumpLabel.textContent = bumpNames() || 'Added extra';
        }

        if (totalEl) totalEl.textContent = money(SUBTOTAL + cost + extra);
        document.querySelectorAll('[data-co-total-mirror]').forEach(function (m) { m.textContent = money(SUBTOTAL + cost + extra); });
    }

    bumpInputs.forEach(function (input) {
        input.addEventListener('change', refreshTotals);
    });

    form.querySelectorAll('input[name="shipping"]').forEach(function (radio) {
        radio.addEventListener('change', refreshTotals);
    });
    refreshTotals();
    var sumD = document.querySelector('.co-sumd');
    if (sumD && window.matchMedia('(max-width: 1024px)').matches) sumD.open = false;

    /* ── Address: country → state → ZIP ─────────────────────────
       One source of truth, rendered from config/checkout.php. The server
       re-validates all of it against the same config, so this is a fast
       correction for the buyer, never the thing standing between a bad
       address and the database. */
    var COUNTRIES   = @json($countryRules);
    var countryEl   = document.getElementById('country');
    var stateEl     = document.getElementById('state');
    var zipEl       = document.getElementById('zip');
    var stateField  = form.querySelector('[data-state-field]');
    var stateLabel  = form.querySelector('[data-state-label]');
    var zipLabel    = form.querySelector('[data-zip-label]');

    function currentCountry() {
        return (countryEl && COUNTRIES[countryEl.value]) || null;
    }

    /* Rebuild the state options for the selected country, preserving the current
       choice when that code exists in the new country too (US "NY" has no
       Canadian counterpart, so it is dropped rather than silently kept). */
    function syncStateOptions(keepValue) {
        var rules = currentCountry();
        if (!stateEl || !rules) return;

        var previous = keepValue ? stateEl.value : '';
        var subs     = rules.subdivisions || {};
        var codes    = Object.keys(subs);

        // A country with no subdivisions hides the field instead of showing an
        // empty dropdown the buyer cannot satisfy.
        if (!codes.length) {
            if (stateField) stateField.hidden = true;
            stateEl.required = false;
            stateEl.value = '';
            setError(stateEl, '');
            return;
        }

        if (stateField) stateField.hidden = false;
        stateEl.required = true;

        var label = rules.subdivision_label || 'State';
        if (stateLabel) {
            stateLabel.childNodes[0].nodeValue = label + ' ';
        }
        stateEl.dataset.label = label;

        stateEl.innerHTML = '';
        var blank = document.createElement('option');
        blank.value = '';
        blank.textContent = 'Choose…';
        stateEl.appendChild(blank);

        codes.forEach(function (code) {
            var opt = document.createElement('option');
            opt.value = code;
            opt.textContent = subs[code];
            stateEl.appendChild(opt);
        });

        stateEl.value = Object.prototype.hasOwnProperty.call(subs, previous) ? previous : '';
    }

    function syncZipField() {
        var rules = currentCountry();
        if (!zipEl || !rules) return;

        zipEl.placeholder = rules.postal_example || '';
        zipEl.required    = !!rules.postal_required;

        if (zipLabel) {
            zipLabel.childNodes[0].nodeValue = (rules.postal_label || 'ZIP / Postcode') + ' ';
        }
        // A US ZIP is digits-only, so the numeric keypad is right there; a
        // Canadian code is alphanumeric and needs the full keyboard.
        zipEl.setAttribute('inputmode', rules.postal_numeric ? 'numeric' : 'text');
    }

    function zipMessage(value) {
        var rules = currentCountry();
        if (!rules || !rules.postal_regex) return '';

        var re;
        try {
            re = new RegExp(rules.postal_regex, rules.postal_flags || '');
        } catch (e) {
            return '';   // a bad pattern must not block checkout; the server still checks
        }

        return re.test(value)
            ? ''
            : 'Enter a valid ' + (rules.postal_label || 'postcode') + ', e.g. ' + rules.postal_example;
    }

    if (countryEl) {
        countryEl.addEventListener('change', function () {
            syncStateOptions(true);
            syncZipField();
            // Re-check a ZIP already typed: switching US → CA can invalidate it.
            if (zipEl && zipEl.value.trim()) setError(zipEl, messageFor(zipEl));
        });
    }

    // Initial paint. The server already rendered the correct options, but the
    // ZIP inputmode/placeholder and the hide-when-no-subdivisions case still
    // have to be applied — and a validation bounce must keep its selection.
    syncStateOptions(true);
    syncZipField();

    /* ── Validation ─────────────────────────────────────────── */
    var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    function messageFor(input) {
        var label = input.dataset.label || 'This field';

        if (input.type === 'checkbox') {
            return input.required && !input.checked
                ? 'Please accept the terms before continuing.'
                : '';
        }

        var value = input.value.trim();
        if (input.required && !value) {
            return input.tagName === 'SELECT'
                ? 'Please choose a ' + label.toLowerCase() + '.'
                : label + ' is required.';
        }
        if (!value) return '';
        if (input.type === 'email' && !EMAIL_RE.test(value)) {
            return 'Enter a valid email address, e.g. name@example.com';
        }
        if (input.type === 'tel' && value.replace(/\D/g, '').length < 6) {
            return 'Enter a phone number we can reach you on.';
        }
        if (input === zipEl) return zipMessage(value);
        return '';
    }

    function setError(input, message) {
        var box = document.getElementById(input.id + '-error');
        if (!box) return;
        var text = box.querySelector('[data-error-text]');

        if (message) {
            input.setAttribute('aria-invalid', 'true');
            if (text) text.textContent = message;
            box.classList.add('is-visible');
        } else {
            input.removeAttribute('aria-invalid');
            box.classList.remove('is-visible');
        }
    }

    var fields = form.querySelectorAll('[data-validate]');

    fields.forEach(function (input) {
        var event = input.type === 'checkbox' ? 'change' : 'blur';
        input.addEventListener(event, function () { setError(input, messageFor(input)); });

        input.addEventListener('input', function () {
            if (input.getAttribute('aria-invalid') === 'true' && !messageFor(input)) {
                setError(input, '');
            }
        });
    });

    /* ── Submit ─────────────────────────────────────────────── */
    var button = form.querySelector('[data-co-submit]');

    form.addEventListener('submit', function (event) {
        var firstInvalid = null;

        fields.forEach(function (input) {
            var message = messageFor(input);
            setError(input, message);
            if (message && !firstInvalid) firstInvalid = input;
        });

        if (firstInvalid) {
            event.preventDefault();
            firstInvalid.focus();          // WCAG: focus the first invalid field
            firstInvalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return;
        }

        if (button) {
            button.setAttribute('aria-busy', 'true');
            button.disabled = true;        // payment forms must not double-submit
        }
    });

    // bfcache can restore the disabled button — re-enable it.
    window.addEventListener('pageshow', function () {
        if (button) {
            button.removeAttribute('aria-busy');
            button.disabled = false;
        }
    });
})();
</script>

{{-- ── Searchable state field ───────────────────────────────────────────────
     The state list runs to 50+ entries for the US and worse elsewhere, so the
     native dropdown made the buyer scroll a wall of names. This upgrades it to
     a type-to-filter combobox.

     The <select> stays the one source of truth: it is what submits, what the
     server validates, and what syncStateOptions() rebuilds when the country
     changes. The combobox only reads its <option>s and writes back to its
     value, so none of that logic needed touching.

     Loaded after the block above deliberately — its `change` listener on the
     country field therefore registers second and runs after syncStateOptions()
     has already rebuilt the options it needs to read. --}}
<script>
(function () {
    var form     = document.querySelector('[data-co-form]');
    var stateEl  = document.getElementById('state');
    var countryEl= document.getElementById('country');
    if (!form || !stateEl || stateEl.dataset.comboReady) return;

    // Below this many options the native control is the better one: it needs no
    // JS, no filtering, and opens faster than anything built here.
    var MIN_OPTIONS = 8;

    var wrap  = document.createElement('div');
    var input = document.createElement('input');
    var caret = document.createElement('span');
    var panel = document.createElement('div');
    var list  = document.createElement('ul');

    wrap.className  = 'co-combo';
    input.className = 'co-field__input co-combo__input';
    input.type = 'text';
    input.id = 'state-combo';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', 'state-combo-list');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-describedby', 'state-error');

    caret.className = 'co-combo__caret';
    caret.setAttribute('aria-hidden', 'true');
    caret.innerHTML = '<svg width="12" height="8" viewBox="0 0 12 8" fill="none"><path d="M1 1.5 6 6.5l5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    panel.className = 'co-combo__panel';
    panel.hidden = true;
    list.className = 'co-combo__list';
    list.id = 'state-combo-list';
    list.setAttribute('role', 'listbox');
    panel.appendChild(list);

    stateEl.parentNode.insertBefore(wrap, stateEl);
    wrap.appendChild(stateEl);
    wrap.appendChild(input);
    wrap.appendChild(caret);
    wrap.appendChild(panel);

    stateEl.classList.add('co-combo__native');
    stateEl.tabIndex = -1;
    stateEl.setAttribute('aria-hidden', 'true');
    stateEl.dataset.comboReady = '1';

    // The label drives the combo now. syncStateOptions() rewrites this same
    // element's text when the country changes, so the rename follows along.
    var label = form.querySelector('[data-state-label]');
    if (label) label.setAttribute('for', 'state-combo');

    var items = [];          // [{value, text}] mirrored from the <option>s
    var shown = [];          // whatever survives the current filter
    var active = -1;         // keyboard cursor into `shown`
    var open = false;
    var justCommitted = false;

    function selectedText() {
        var o = stateEl.options[stateEl.selectedIndex];
        return (o && o.value) ? o.text : '';
    }
    function esc(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
    function escHtml(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

    /* Read the <option>s back out. Called on load and after every country
       change, so the combo can never hold a stale country's states. */
    function refresh() {
        items = [];
        Array.prototype.forEach.call(stateEl.options, function (o) {
            if (o.value) items.push({ value: o.value, text: o.text });
        });

        var enough = items.length >= MIN_OPTIONS;
        input.hidden = !enough;
        caret.hidden = !enough;
        // Hand the field back to the native control when the list is short, or
        // when the country has no subdivisions at all and it must stay hidden.
        stateEl.classList.toggle('co-combo__native', enough);
        stateEl.tabIndex = enough ? -1 : 0;
        if (enough) { stateEl.setAttribute('aria-hidden', 'true'); }
        else { stateEl.removeAttribute('aria-hidden'); }
        if (label) label.setAttribute('for', enough ? 'state-combo' : 'state');

        input.placeholder = 'Search ' + (stateEl.dataset.label || 'state').toLowerCase() + '…';
        setInputToSelection();
        if (!enough) close();
    }

    function setInputToSelection() { input.value = selectedText(); }

    function render(query) {
        var q = query.trim().toLowerCase();
        shown = !q ? items.slice() : items.filter(function (it) {
            return it.text.toLowerCase().indexOf(q) !== -1 ||
                   it.value.toLowerCase().indexOf(q) === 0;
        });

        list.innerHTML = '';
        if (!shown.length) {
            var none = document.createElement('li');
            none.className = 'co-combo__empty';
            none.textContent = 'No matches';
            list.appendChild(none);
            active = -1;
            input.removeAttribute('aria-activedescendant');
            return;
        }

        var re = q ? new RegExp('(' + esc(q) + ')', 'i') : null;
        shown.forEach(function (it, i) {
            var li = document.createElement('li');
            li.className = 'co-combo__opt';
            li.id = 'state-combo-opt-' + i;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', it.value === stateEl.value ? 'true' : 'false');
            li.dataset.value = it.value;
            li.innerHTML = re ? escHtml(it.text).replace(re, '<mark>$1</mark>') : escHtml(it.text);
            list.appendChild(li);
        });

        // Cursor starts on the committed value when it survived the filter, so
        // Enter on an untouched list re-picks what is already chosen.
        var at = shown.findIndex ? shown.findIndex(function (it) { return it.value === stateEl.value; }) : -1;
        setActive(at > -1 ? at : 0, false);
    }

    function setActive(i, scroll) {
        var rows = list.querySelectorAll('.co-combo__opt');
        if (!rows.length) return;
        active = Math.max(0, Math.min(i, rows.length - 1));
        Array.prototype.forEach.call(rows, function (r, n) { r.classList.toggle('is-active', n === active); });
        var el = rows[active];
        input.setAttribute('aria-activedescendant', el.id);
        if (scroll !== false) {
            var top = el.offsetTop, bottom = top + el.offsetHeight;
            if (top < list.scrollTop) list.scrollTop = top;
            else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
        }
    }

    function openPanel() {
        if (open || input.hidden || justCommitted) return;
        open = true;
        panel.hidden = false;
        wrap.classList.add('is-open');
        input.setAttribute('aria-expanded', 'true');
        render('');
        // An empty box with a search icon reads as "type here"; the current choice stays visible as the
        // placeholder and comes back on close if nothing new is picked.
        var now = selectedText();
        input.value = '';
        input.placeholder = (now ? now + ' — ' : '') + 'type to search…';
    }

    function close() {
        if (!open) { setInputToSelection(); return; }
        open = false;
        panel.hidden = true;
        wrap.classList.remove('is-open');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        // A half-typed query is not a choice — the box goes back to showing
        // whatever the select actually holds.
        input.placeholder = 'Search ' + (stateEl.dataset.label || 'state').toLowerCase() + '…';
        setInputToSelection();
    }

    function commit(value) {
        if (stateEl.value !== value) {
            stateEl.value = value;
            stateEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        close();
        // Returning focus must not trip the focus handler and reopen the panel
        // the buyer just dismissed by choosing.
        justCommitted = true;
        input.focus();
        justCommitted = false;
        // Runs the form's own blur validation against the select, clearing the
        // "Please choose a state." error the moment a state is chosen.
        stateEl.dispatchEvent(new Event('blur'));
    }

    /* ── Events ── */
    input.addEventListener('focus', openPanel);
    input.addEventListener('click', openPanel);
    input.addEventListener('input', function () {
        if (!open) openPanel();
        render(input.value);
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!open) { openPanel(); return; }
            setActive(active + (e.key === 'ArrowDown' ? 1 : -1));
            return;
        }
        if (e.key === 'Home' || e.key === 'End') {
            if (!open) return;
            e.preventDefault();
            setActive(e.key === 'Home' ? 0 : shown.length - 1);
            return;
        }
        if (e.key === 'Enter') {
            if (open && shown[active]) { e.preventDefault(); commit(shown[active].value); }
            return;
        }
        if (e.key === 'Escape') {
            if (open) { e.stopPropagation(); close(); }
            return;
        }
        if (e.key === 'Tab' && open) close();
    });

    list.addEventListener('mousedown', function (e) {
        // mousedown, not click: the input would blur first and close the panel
        // out from under the pointer.
        var row = e.target.closest('.co-combo__opt');
        if (!row) return;
        e.preventDefault();
        commit(row.dataset.value);
    });
    list.addEventListener('mousemove', function (e) {
        var row = e.target.closest('.co-combo__opt');
        if (!row) return;
        var rows = Array.prototype.slice.call(list.querySelectorAll('.co-combo__opt'));
        setActive(rows.indexOf(row), false);
    });

    document.addEventListener('mousedown', function (e) {
        if (!wrap.contains(e.target)) close();
    });
    input.addEventListener('blur', function () {
        // Deferred: a click on a row fires blur before the row's handler.
        setTimeout(function () {
            if (wrap.contains(document.activeElement)) return;
            close();
            stateEl.dispatchEvent(new Event('blur'));
        }, 0);
    });

    // The form focuses the first invalid control on submit; the select is not
    // the visible one any more, so hand focus on to the combo.
    stateEl.addEventListener('focus', function () {
        if (!input.hidden) input.focus();
    });
    // Mirror the invalid state the form sets on the select onto the visible box.
    new MutationObserver(function () {
        if (stateEl.getAttribute('aria-invalid') === 'true') input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
    }).observe(stateEl, { attributes: true, attributeFilter: ['aria-invalid'] });

    // Country change rebuilds the options; mirror them. Autofill also fires
    // change on the select itself, so the box follows that too.
    if (countryEl) countryEl.addEventListener('change', refresh);
    stateEl.addEventListener('change', setInputToSelection);

    refresh();
}());
</script>

{{-- ── Meta Pixel InitiateCheckout ──────────────────────────────────────────
     Fires on /checkout only. The Stripe step (checkout-stripe.blade.php) is the
     second half of the same checkout, so firing there as well would report two
     initiations for every card payment and halve the measured checkout→purchase
     rate.

     value is the cart subtotal, which is what the visitor has committed to at
     this point — shipping has not been chosen yet (it defaults to free), so
     folding it in would report a number the buyer never saw.

     content_ids uses product ids to match ViewContent and Purchase. A cart can
     hold the same product in two colours as separate lines, so the ids are
     de-duplicated for content_ids while contents[] keeps each line intact —
     Meta rejects a content_ids array with repeats.

     Per-page-load flag, not sessionStorage: returning to checkout after
     abandoning is a genuine second initiation and should be counted. --}}
@php
    $icUuids = \App\Models\Product::whereIn('id', collect($cartItems)->pluck('id')->filter())->pluck('uuid', 'id');
    $icContents = collect($cartItems)->map(fn ($line) => [
        'id'         => (string) (isset($line['id']) ? ($icUuids[$line['id']] ?? $line['id']) : ('bundle-' . ($line['bundle_id'] ?? ''))),
        'quantity'   => (int) $line['qty'],
        'item_price' => round((float) $line['price'], 2),
    ])->values()->all();

    $icContentIds = array_values(array_unique(array_column($icContents, 'id')));
    $icNames      = collect($cartItems)->pluck('name')->filter()->unique()->values()->all();
    $icNumItems   = array_sum(array_column($icContents, 'quantity'));
@endphp
@if (!empty($icContents) && (float) $cartTotal > 0)
<script>
(function () {
    if (window.__pgMetaInitiateCheckoutFired) return;
    window.__pgMetaInitiateCheckoutFired = true;

    if (typeof gtag === 'function') {
        gtag('event', 'begin_checkout', {
            currency: @json(config('services.meta.currency', 'USD')),
            value: {{ number_format((float) $cartTotal, 2, '.', '') }},
            @if (! empty($welcomeDiscount) && ! empty($welcomeCode)) coupon: @json($welcomeCode), @endif
            items: {!! json_encode(collect($icContents)->map(fn ($c, $i) => ['item_id' => $c['id'], 'item_name' => $icNames[$i] ?? '', 'price' => $c['item_price'], 'quantity' => $c['quantity']])->values()->all(), JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}
        });
    }

    if (typeof fbq !== 'function') return;
    fbq('track', 'InitiateCheckout', {
        content_type: 'product',
        content_ids:  {!! json_encode($icContentIds, JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!},
        content_name: @json(implode(', ', $icNames)),
        contents:     {!! json_encode($icContents, JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!},
        num_items:    {{ (int) $icNumItems }},
        value:        {{ number_format((float) $cartTotal, 2, '.', '') }},
        currency:     @json(config('services.meta.currency', 'USD'))
    }, { eventID: @json($metaIcEventId) });
})();
</script>
@endif
@endpush
