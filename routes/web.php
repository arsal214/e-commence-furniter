<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\SitemapController;

// ──────────────────────────────────────────────
//  Auth routes
// ──────────────────────────────────────────────
Route::get('/login',    [AuthController::class, 'showLogin'])->name('login');
Route::post('/login',   [AuthController::class, 'login']);
Route::get('/auth/google', [AuthController::class, 'google'])->middleware('throttle:20,1,google-auth')->name('auth.google');
Route::get('/auth/google/callback', [AuthController::class, 'googleCallback'])->middleware('throttle:20,1,google-auth')->name('auth.google.callback');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register',[AuthController::class, 'register']);
Route::post('/logout',  [AuthController::class, 'logout'])->name('logout');
Route::get('/login/2fa',  [AuthController::class, 'showTwoFactor'])->name('login.2fa');
Route::post('/login/2fa', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1,login-2fa');
// The only way into the admin: /admin/login. The shopper/seller /login refuses admin accounts.
Route::get('/admin/login',  [AuthController::class, 'showAdminLogin'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:10,1,admin-login');

Route::get('/forgot-password',  [HomeController::class, 'forgerPassword'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}',  [AuthController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password',         [AuthController::class, 'resetPassword'])->name('password.update');
Route::get('/forger-password', fn() => redirect('/forgot-password', 301));

// ──────────────────────────────────────────────
//  Seller sign-up: account -> email code -> business -> owner -> bank -> review
// ──────────────────────────────────────────────
Route::prefix('sell')->group(function () {
    $c = \App\Http\Controllers\Seller\OnboardingController::class;
    $l = \App\Http\Controllers\Seller\LandingController::class;

    Route::get('/', [$l, 'index'])->name('seller.landing');
    Route::get('pricing', [$l, 'pricing'])->name('seller.pricing');

    Route::middleware('guest')->group(function () use ($c) {
        Route::get('signup', [$c, 'signupForm'])->name('seller.signup');
        Route::post('signup', [$c, 'signup'])->middleware('throttle:10,1,sell-signup')->name('seller.signup.store');
    });

    Route::middleware('auth')->group(function () use ($c) {
        Route::get('verify', [$c, 'verifyForm'])->name('seller.verify');
        Route::post('verify', [$c, 'verify'])->middleware('throttle:10,1,sell-verify')->name('seller.verify.check');
        Route::post('verify/resend', [$c, 'resend'])->middleware('throttle:3,1,sell-resend')->name('seller.verify.resend');
        Route::post('verify/email', [$c, 'changeEmail'])->middleware('throttle:3,1,sell-change-email')->name('seller.verify.email');
        Route::get('business', [$c, 'businessForm'])->name('seller.business');
        Route::post('business', [$c, 'business'])->name('seller.business.save');
        Route::get('owner', [$c, 'ownerForm'])->name('seller.owner');
        Route::post('owner', [$c, 'owner'])->name('seller.owner.save');
        Route::get('bank', [$c, 'bank'])->name('seller.bank');
        Route::post('bank', [$c, 'bankStart'])->middleware('throttle:10,1,sell-bank')->name('seller.bank.start');
        Route::post('bank/picker', [$c, 'bankPicker'])->middleware('throttle:10,1,sell-bank-picker')->name('seller.bank.picker');
        Route::post('bank/attach', [$c, 'bankAttach'])->middleware('throttle:10,1,sell-bank-attach')->name('seller.bank.attach');
        Route::get('bank/return', [$c, 'bankReturn'])->name('seller.bank.return');
        Route::get('review', [$c, 'review'])->name('seller.review');
        Route::post('identity', [$c, 'identityStart'])->middleware('throttle:10,1,sell-identity')->name('seller.identity.start');
        Route::get('identity/return', [$c, 'identityReturn'])->name('seller.identity.return');
    });
});

// ──────────────────────────────────────────────
//  Seller Center (approved-or-waiting sellers who finished sign-up)
// ──────────────────────────────────────────────
Route::prefix('seller')->name('seller.')->middleware(['auth', 'seller'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Seller\DashboardController::class, 'index'])->name('dashboard');
    $m = \App\Http\Controllers\Seller\MoneyController::class;
    Route::get('orders',            [$m, 'orders'])->name('orders');
    Route::post('orders/{shipment}/ship', [$m, 'ship'])->middleware('throttle:60,1,ship')->name('orders.ship');
    Route::post('orders/{shipment}/delivered', [$m, 'delivered'])->middleware('throttle:60,1,deliver')->name('orders.delivered');
    Route::post('orders/{shipment}/refund', [$m, 'refund'])->middleware('throttle:20,1,seller-refund')->name('orders.refund');
    Route::post('orders/{shipment}/refund/partial', [$m, 'partialRefund'])->middleware('throttle:20,1,seller-partial-refund')->name('orders.refund.partial');
    Route::post('orders/{shipment}/refund/decline', [$m, 'declineRefund'])->middleware('throttle:20,1,seller-decline')->name('orders.refund.decline');
    Route::post('orders/{shipment}/proofs', [$m, 'addProof'])->middleware('throttle:20,1,seller-proof')->name('orders.proof');
    Route::get('orders/{shipment}/proofs/{proof}', [$m, 'showProof'])->name('orders.proof.show');
    Route::get('payouts',           [$m, 'payouts'])->name('payouts');
    Route::post('payouts/schedule', [$m, 'payoutSchedule'])->middleware('throttle:20,1,payout-schedule')->name('payouts.schedule');
    Route::get('payouts/export',    [$m, 'payoutsCsv'])->name('payouts.export');
    Route::get('orders/export',     [$m, 'ordersCsv'])->name('orders.export');
    Route::post('payouts/bank',     [$m, 'bank'])->middleware('throttle:10,1,bank-link')->name('payouts.bank');
    Route::get('payouts/bank/verify', [$m, 'bankVerifyForm'])->name('payouts.bank.verify');
    Route::post('payouts/bank/verify', [$m, 'bankVerify'])->middleware('throttle:10,1,bank-verify')->name('payouts.bank.verify.check');
    Route::get('levels',            [$m, 'levels'])->name('levels');
    Route::get('billing',           [$m, 'billing'])->name('billing');
    Route::post('resubmit', [\App\Http\Controllers\Seller\DashboardController::class, 'resubmit'])->name('resubmit');
    Route::get('messages', [\App\Http\Controllers\Seller\MessageController::class, 'index'])->name('messages');
    Route::post('messages/{conversation}', [\App\Http\Controllers\Seller\MessageController::class, 'reply'])->middleware('throttle:60,1,seller-message')->name('messages.reply');
    $in = \App\Http\Controllers\Seller\InsightsController::class;
    Route::get('performance', [$in, 'performance'])->name('performance');
    Route::post('reviews/{review}/reply', [$in, 'reply'])->middleware('throttle:30,1,review-reply')->name('reviews.reply');
    Route::post('ratings/{feedback}/reply', [$in, 'replyRating'])->middleware('throttle:30,1,rating-reply')->name('ratings.reply');
    Route::get('help', [$in, 'help'])->name('help');
    $mk = \App\Http\Controllers\Seller\MarketingController::class;
    Route::get('marketing', [$mk, 'index'])->name('marketing');
    Route::post('marketing/coupons', [$mk, 'createCoupon'])->middleware('throttle:30,1,seller-coupon')->name('marketing.coupons.store');
    Route::post('marketing/coupons/{coupon}/toggle', [$mk, 'toggleCoupon'])->name('marketing.coupons.toggle');
    Route::post('marketing/sale', [$mk, 'sale'])->middleware('throttle:10,1,seller-sale')->name('marketing.sale');
    Route::post('marketing/ads', [$mk, 'ads'])->middleware('throttle:20,1,seller-ads')->name('marketing.ads');
    $st = \App\Http\Controllers\Seller\SettingsController::class;
    Route::get('settings',   [$st, 'settings'])->name('settings');
    Route::post('settings',  [$st, 'saveSettings'])->middleware('throttle:30,1,seller-settings')->name('settings.save');
    Route::get('storefront', [$st, 'storefront'])->name('storefront');
    Route::post('storefront', [$st, 'saveStorefront'])->middleware('throttle:30,1,seller-storefront')->name('storefront.save');
    $pi = \App\Http\Controllers\Seller\ProductImportController::class;
    Route::get('products/import', [$pi, 'index'])->name('products.import');
    Route::get('products/import/sample', [$pi, 'sample'])->name('products.import.sample');
    Route::post('products/import', [$pi, 'upload'])->middleware('throttle:20,1,seller-import')->name('products.import.upload');
    Route::post('products/import/run', [$pi, 'run'])->middleware('throttle:10,1,seller-import-run')->name('products.import.run');
    Route::post('products/bulk', [\App\Http\Controllers\Seller\ProductController::class, 'bulk'])->middleware('throttle:30,1,seller-bulk')->name('products.bulk');
    Route::post('products/{product}/watcher-offer', [\App\Http\Controllers\Seller\ProductController::class, 'offerWatchers'])->middleware('throttle:10,1,watcher-offer')->name('products.watcher-offer');
    Route::post('products/{product}/second-chance', [\App\Http\Controllers\Seller\ProductController::class, 'secondChance'])->middleware('throttle:10,1,second-chance')->name('products.second-chance');
    Route::post('products/{product}/relist', [\App\Http\Controllers\Seller\ProductController::class, 'relist'])->name('products.relist');
    Route::resource('products', \App\Http\Controllers\Seller\ProductController::class)->except(['show']);
    Route::get('questions', [\App\Http\Controllers\Seller\QuestionController::class, 'index'])->name('questions');
    Route::post('questions/{question}', [\App\Http\Controllers\Seller\QuestionController::class, 'answer'])->middleware('throttle:60,1,seller-answer')->name('questions.answer');
    $of = \App\Http\Controllers\Seller\OfferController::class;
    Route::get('offers', [$of, 'index'])->name('offers');
    Route::post('offers/{offer}', [$of, 'answer'])->middleware('throttle:60,1,seller-offer')->name('offers.answer');
    $po = \App\Http\Controllers\Seller\PolicyController::class;
    Route::get('policies', [$po, 'index'])->name('policies');
    Route::post('policies', [$po, 'store'])->name('policies.store');
    Route::post('policies/{policy}/default', [$po, 'makeDefault'])->name('policies.default');
    Route::delete('policies/{policy}', [$po, 'destroy'])->name('policies.destroy');
    Route::post('settings/vacation', [$st, 'vacation'])->name('settings.vacation');
    Route::post('settings/replies', [$st, 'saveReplies'])->name('settings.replies');
    Route::post('settings/blocks', [$st, 'block'])->middleware('throttle:20,1,seller-block')->name('settings.block');
    Route::delete('settings/blocks/{block}', [$st, 'unblock'])->name('settings.unblock');
    Route::post('storefront/sections', [$st, 'addSection'])->name('sections.store');
    Route::delete('storefront/sections/{section}', [$st, 'deleteSection'])->name('sections.destroy');
    $ch = \App\Http\Controllers\Seller\ChannelController::class;
    Route::get('channels', [$ch, 'index'])->name('channels');
    Route::get('channels/{channel}/connect', [$ch, 'connect'])->whereIn('channel', ['ebay', 'amazon'])->name('channels.connect');
    Route::get('channels/{channel}/callback', [$ch, 'callback'])->whereIn('channel', ['ebay', 'amazon'])->name('channels.callback');
    Route::patch('channels/{connection}', [$ch, 'update'])->name('channels.update');
    Route::post('channels/{connection}/import', [$ch, 'import'])->middleware('throttle:5,1,channel-import')->name('channels.import');
    Route::delete('channels/{connection}', [$ch, 'destroy'])->name('channels.destroy');
    $ex = \App\Http\Controllers\Seller\EbayExportController::class;
    Route::get('channels/ebay/list/{product}', [$ex, 'form'])->name('ebay.list');
    Route::post('channels/ebay/list/{product}', [$ex, 'store'])->middleware('throttle:30,1,ebay-list')->name('ebay.list.store');
    Route::post('channels/ebay/end/{product}', [$ex, 'end'])->middleware('throttle:30,1,ebay-end')->name('ebay.end');
    $ax = \App\Http\Controllers\Seller\AmazonExportController::class;
    Route::get('channels/amazon/list/{product}', [$ax, 'form'])->middleware('throttle:30,1,amazon-search')->name('amazon.list');
    Route::post('channels/amazon/list/{product}', [$ax, 'store'])->middleware('throttle:20,1,amazon-list')->name('amazon.list.store');
    Route::post('channels/amazon/end/{product}', [$ax, 'end'])->middleware('throttle:20,1,amazon-end')->name('amazon.end');
    $tm = \App\Http\Controllers\Seller\TeamController::class;
    Route::get('team', [$tm, 'index'])->name('team');
    Route::post('team', [$tm, 'store'])->middleware('throttle:20,1,seller-team')->name('team.store');
    Route::patch('team/{member}', [$tm, 'update'])->name('team.update');
    Route::delete('team/{member}', [$tm, 'destroy'])->name('team.destroy');
    $lb = \App\Http\Controllers\Seller\LabelController::class;
    Route::get('orders/{shipment}/label', [$lb, 'form'])->name('orders.label');
    Route::get('orders/{shipment}/packing-slip', [$m, 'packingSlip'])->name('orders.packing-slip');
    Route::post('orders/{shipment}/label/rates', [$lb, 'rates'])->middleware('throttle:20,1,label-rates')->name('orders.label.rates');
    Route::post('orders/{shipment}/return/accept', [$m, 'acceptReturn'])->middleware('throttle:20,1,return-accept')->name('orders.return.accept');
    Route::get('orders/{shipment}/return-label', [$lb, 'returnForm'])->name('orders.return-label');
    Route::post('orders/{shipment}/return-label/rates', [$lb, 'returnRates'])->middleware('throttle:20,1,label-rates')->name('orders.return-label.rates');
    Route::post('orders/{shipment}/return-label/buy', [$lb, 'returnBuy'])->middleware('throttle:10,1,label-buy')->name('orders.return-label.buy');
    Route::post('orders/{shipment}/label/buy', [$lb, 'buy'])->middleware('throttle:10,1,label-buy')->name('orders.label.buy');
});

Route::post('auctions/{product}/bid', [\App\Http\Controllers\BidController::class, 'store'])->middleware(['auth', 'throttle:30,1,bid'])->name('bids.store');

Route::get('/lists/{uuid}', [\App\Http\Controllers\ShoppingListController::class, 'show'])->where('uuid', '[0-9a-f-]{36}')->name('lists.show');

// Best Offer (buyer side)
Route::middleware('auth')->group(function () {
    Route::post('/offers', [\App\Http\Controllers\OfferController::class, 'store'])->middleware('throttle:20,1,offer')->name('offers.store');
    Route::post('/offers/{offer}/respond', [\App\Http\Controllers\OfferController::class, 'respond'])->name('offers.respond');
    Route::post('/offers/{offer}/withdraw', [\App\Http\Controllers\OfferController::class, 'withdraw'])->name('offers.withdraw');
    Route::post('/offers/{offer}/buy', [\App\Http\Controllers\OfferController::class, 'buy'])->name('offers.buy');
    Route::post('/product/{slug}/question', [\App\Http\Controllers\QuestionController::class, 'store'])->middleware('throttle:10,60,ask')->name('questions.store');
    Route::post('/reviews/{review}/helpful', [\App\Http\Controllers\ReviewController::class, 'helpful'])->middleware('throttle:60,1,helpful')->name('reviews.helpful');
    Route::post('/my-account/feedback', [\App\Http\Controllers\FeedbackController::class, 'store'])->middleware('throttle:30,1,feedback')->name('feedback.store');
    $sl = \App\Http\Controllers\ShoppingListController::class;
    Route::post('/lists', [$sl, 'store'])->middleware('throttle:30,1,lists')->name('lists.store');
    Route::patch('/lists/{list}', [$sl, 'update'])->name('lists.update');
    Route::delete('/lists/{list}', [$sl, 'destroy'])->name('lists.destroy');
    Route::post('/lists/{list}/items', [$sl, 'addItem'])->middleware('throttle:60,1,list-items')->name('lists.items.store');
    Route::delete('/lists/{list}/items/{item}', [$sl, 'removeItem'])->name('lists.items.destroy');
    Route::post('/saved-searches', [\App\Http\Controllers\SavedSearchController::class, 'store'])->middleware('throttle:30,1,save-search')->name('saved-searches.store');
    Route::patch('/saved-searches/{search}', [\App\Http\Controllers\SavedSearchController::class, 'update'])->name('saved-searches.update');
    Route::delete('/saved-searches/{search}', [\App\Http\Controllers\SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');
    Route::get('/my-account/orders/{tracking}/receipt', [\App\Http\Controllers\AccountController::class, 'receipt'])->name('account.receipt');
    Route::get('/my-account/data-export', [\App\Http\Controllers\AccountController::class, 'exportData'])->middleware('throttle:5,60,data-export')->name('account.export');
    Route::post('/my-account/delete', [\App\Http\Controllers\AccountController::class, 'destroyAccount'])->middleware('throttle:5,10,account-delete')->name('account.delete');
    Route::post('/my-account/orders/cancel', [\App\Http\Controllers\AccountController::class, 'requestCancel'])->middleware('throttle:10,1,cancel')->name('account.cancel');
    Route::post('/my-account/orders/{shipment}/received', [\App\Http\Controllers\AccountController::class, 'received'])->middleware('throttle:20,1,received')->name('account.received');
    Route::post('/my-account/returns/{dispute}/shipped', [\App\Http\Controllers\AccountController::class, 'returnShipped'])->middleware('throttle:10,1,return-ship')->name('account.return.shipped');
});

// ──────────────────────────────────────────────
//  Protected customer routes
// ──────────────────────────────────────────────
Route::middleware(['auth', 'must-reset'])->group(function () {
    // First-login password setup for guest-checkout accounts (flow B). Kept inside
    // the must-reset group; the middleware exempts these routes so the user can finish.
    Route::get('/account/set-password',  [AuthController::class, 'showSetPassword'])->name('account.set-password');
    Route::post('/account/set-password', [AuthController::class, 'setPassword'])->name('account.set-password.store');

    Route::get('/my-profile',    fn() => redirect('/my-account'));
    Route::get('/my-account/{tab?}', [\App\Http\Controllers\AccountController::class, 'show'])->where('tab', 'orders|returns|wishlist|reviews|rewards|giftcards|wallet|messages|following|searches|lists|notifications|settings')->name('account');
    Route::post('/my-account/settings',      [\App\Http\Controllers\AccountController::class, 'profile'])->middleware('throttle:10,1,account-profile');
    Route::post('/my-account/email/confirm', [\App\Http\Controllers\AccountController::class, 'confirmEmail'])->middleware('throttle:10,1,email-confirm');
    Route::post('/my-account/password',      [\App\Http\Controllers\AccountController::class, 'password'])->middleware('throttle:10,1,account-password');
    Route::post('/my-account/notifications', [\App\Http\Controllers\AccountController::class, 'notifications']);
    $sec = \App\Http\Controllers\SecurityController::class;
    Route::post('/my-account/2fa/start',   [$sec, 'twoFactorStart'])->middleware('throttle:10,1,2fa')->name('2fa.start');
    Route::post('/my-account/2fa/confirm', [$sec, 'twoFactorConfirm'])->middleware('throttle:10,1,2fa')->name('2fa.confirm');
    Route::post('/my-account/2fa/disable', [$sec, 'twoFactorDisable'])->middleware('throttle:10,1,2fa')->name('2fa.disable');
    Route::post('/my-account/sessions/others', [$sec, 'endOthers'])->middleware('throttle:20,1,sessions')->name('sessions.others');
    Route::post('/my-account/sessions/{session}', [$sec, 'end'])->middleware('throttle:20,1,sessions')->name('sessions.end');
    Route::get('/support',  [\App\Http\Controllers\SupportController::class, 'show'])->name('support');
    Route::post('/support', [\App\Http\Controllers\SupportController::class, 'send'])->middleware('throttle:60,1,support')->name('support.send');
    Route::post('/my-account/messages', [\App\Http\Controllers\MessageController::class, 'start'])->middleware('throttle:20,1,message-start');
    Route::post('/my-account/messages/{conversation}', [\App\Http\Controllers\MessageController::class, 'reply'])->middleware('throttle:60,1,message-reply');
    Route::post('/my-account/gift-cards/buy', [\App\Http\Controllers\GiftCardController::class, 'buy'])->middleware('throttle:10,1,giftcard-buy')->name('giftcards.buy');
    Route::get('/gift-cards/return', [\App\Http\Controllers\GiftCardController::class, 'returned'])->name('giftcards.return');
    Route::post('/my-account/gift-cards/redeem', [\App\Http\Controllers\GiftCardController::class, 'redeem'])->middleware('throttle:10,1,giftcard-redeem')->name('giftcards.redeem');
    Route::post('/my-account/addresses', [\App\Http\Controllers\AccountController::class, 'addAddress'])->middleware('throttle:20,1,address-add');
    Route::post('/my-account/addresses/{address}/default', [\App\Http\Controllers\AccountController::class, 'defaultAddress']);
    Route::post('/my-account/addresses/{address}/delete', [\App\Http\Controllers\AccountController::class, 'deleteAddress']);
    Route::post('/store/{slug}/follow', [\App\Http\Controllers\AccountController::class, 'follow'])->middleware('throttle:60,1,store-follow')->name('store.follow');
    // Addresses of the old pages.
    Route::get('/edit-account',  fn() => redirect('/my-account/settings'));
    Route::get('/order-history', fn() => redirect('/my-account/orders'));
    Route::get('/wishlist',      fn() => redirect('/my-account/wishlist'));
    Route::post('/my-account/refunds', [\App\Http\Controllers\AccountController::class, 'requestRefund'])->middleware('throttle:10,60,refund-request')->name('account.refund');
    Route::post('/wishlist/toggle',  [WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::post('/wishlist/remove',  [WishlistController::class, 'remove'])->name('wishlist.remove');

    Route::post('/product/{slug}/review', [ReviewController::class, 'store'])->name('product.review.store');
});

// Checkout is open to guests. Placing an order auto-creates an account (flow B).
Route::get('/checkout',         [CheckoutController::class, 'index'])->name('checkout');
Route::post('/checkout',        [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/checkout/success', [CheckoutController::class, 'stripeSuccess'])->name('checkout.stripe-success');

// Pay-by-link for an unpaid order, emailed from the admin. The token is the credential.
Route::get('/pay/{token}', [CheckoutController::class, 'payLink'])->name('order.pay');

// ──────────────────────────────────────────────
//  Admin routes
// ──────────────────────────────────────────────
Route::prefix('admin')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', [Admin\MarketAdminController::class, 'overview'])->name('admin.overview');
    Route::get('/store', [Admin\DashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('messages',                [\App\Http\Controllers\SupportController::class, 'adminIndex'])->name('admin.messages');
    Route::post('messages/{user}',        [\App\Http\Controllers\SupportController::class, 'adminSend'])->name('admin.messages.send');
    Route::get('disputes',                [Admin\MarketAdminController::class, 'disputes'])->name('admin.disputes.index');
    Route::post('disputes/{dispute}',     [Admin\MarketAdminController::class, 'decideDispute'])->name('admin.disputes.decide');
    Route::post('risk/{riskCase}',        [Admin\MarketAdminController::class, 'decideRisk'])->name('admin.risk.decide');
    Route::get('payouts',                 [Admin\MarketAdminController::class, 'payouts'])->name('admin.payouts.index');
    $f = Admin\FinanceController::class;
    Route::get('finance',                         [$f, 'index'])->name('admin.finance.index');
    Route::get('finance/sellers/{seller}',        [$f, 'seller'])->name('admin.finance.seller');
    Route::post('finance/sellers/{seller}/pay',   [$f, 'pay'])->middleware('throttle:30,1,finance-pay')->name('admin.finance.pay');
    Route::post('finance/sellers/{seller}/sync',  [$f, 'syncSeller'])->name('admin.finance.sync-seller');
    Route::post('finance/pay-all',                [$f, 'payAll'])->middleware('throttle:5,1,finance-pay-all')->name('admin.finance.pay-all');
    Route::post('finance/sync',                   [$f, 'sync'])->name('admin.finance.sync');
    Route::post('finance/withdraw',               [$f, 'withdraw'])->middleware('throttle:5,1,finance-withdraw')->name('admin.finance.withdraw');
    Route::post('finance/settings',               [$f, 'settings'])->name('admin.finance.settings');
    Route::get('marketing',               [Admin\MarketAdminController::class, 'marketing'])->name('admin.marketing.index');
    Route::post('marketing/banners/{slider}', [Admin\MarketAdminController::class, 'toggleBanner'])->name('admin.marketing.banner');
    Route::get('reports',                 [Admin\MarketAdminController::class, 'reports'])->name('admin.reports.index');
    Route::get('reports/export',          [Admin\MarketAdminController::class, 'reportsCsv'])->name('admin.reports.export');
    Route::resource('categories', Admin\CategoryController::class)->names('admin.categories')->except(['show']);
    Route::get('products/export', [Admin\ProductController::class, 'export'])->name('admin.products.export');
    Route::get('products/import',  [Admin\ProductImportController::class, 'index'])->name('admin.products.import');
    Route::post('products/import', [Admin\ProductImportController::class, 'store'])->name('admin.products.import.store');
    Route::resource('products',   Admin\ProductController::class)->names('admin.products')->except(['show']);
    Route::resource('orders',     Admin\OrderController::class)->names('admin.orders')->only(['index', 'show', 'update']);
    Route::post('orders/{order}/request-payment', [Admin\OrderController::class, 'requestPayment'])->name('admin.orders.request-payment');
    Route::post('orders/{order}/delivery-proofs', [Admin\OrderController::class, 'storeDeliveryProof'])->name('admin.orders.delivery-proofs.store');
    Route::get('orders/{order}/delivery-proofs/{proof}', [Admin\OrderController::class, 'showDeliveryProof'])->name('admin.orders.delivery-proofs.show');
    Route::delete('orders/{order}/delivery-proofs/{proof}', [Admin\OrderController::class, 'destroyDeliveryProof'])->name('admin.orders.delivery-proofs.destroy');
    Route::resource('reviews',    Admin\ReviewController::class)->names('admin.reviews')->except(['show']);
    Route::resource('sliders',    Admin\SliderController::class)->names('admin.sliders')->except(['show']);
    Route::resource('mobile-banners', Admin\MobileBannerController::class)->names('admin.mobile-banners')->except(['show']);
    Route::get('email-logs',     [Admin\EmailLogController::class, 'index'])->name('admin.email-logs.index');

    // Marketplace approvals: seller applications and listing moderation.
    Route::get('sellers',                  [Admin\SellerController::class, 'index'])->name('admin.sellers.index');
    Route::get('sellers/{seller}',         [Admin\SellerController::class, 'show'])->name('admin.sellers.show');
    Route::put('sellers/{seller}',          [Admin\SellerController::class, 'update'])->name('admin.sellers.update');
    Route::post('sellers/{seller}/decision', [Admin\SellerController::class, 'decide'])->name('admin.sellers.decide');
    Route::get('sellers/{seller}/documents/{type}', [Admin\SellerController::class, 'document'])->name('admin.sellers.document');
    Route::get('moderation',               [Admin\ModerationController::class, 'index'])->name('admin.moderation.index');
    Route::get('moderation/{product}',     [Admin\ModerationController::class, 'show'])->name('admin.moderation.show');
    Route::post('moderation-bulk',         [Admin\ModerationController::class, 'bulk'])->name('admin.moderation.bulk');
    Route::post('moderation/{product}',    [Admin\ModerationController::class, 'decide'])->name('admin.moderation.decide');

    // Marketing: one-to-one deals & offers email.
    Route::get('customers',        [Admin\CustomerController::class, 'index'])->name('admin.customers.index');
    Route::post('customers/{user}/ban',   [Admin\CustomerController::class, 'ban'])->name('admin.customers.ban');
    Route::post('customers/{user}/reset', [Admin\CustomerController::class, 'sendReset'])->middleware('throttle:10,1,admin-reset')->name('admin.customers.reset');
    Route::get('audit-log',        [Admin\CustomerController::class, 'audit'])->name('admin.audit');
    Route::get('campaigns/compose',  [Admin\CampaignController::class, 'compose'])->name('admin.campaigns.compose');
    Route::post('campaigns/preview', [Admin\CampaignController::class, 'preview'])->name('admin.campaigns.preview');
    Route::post('campaigns/send',    [Admin\CampaignController::class, 'send'])->name('admin.campaigns.send');
    Route::resource('email-templates', Admin\EmailTemplateController::class)->names('admin.email-templates')->except(['show']);
    // Shared by both editors: images must be hosted before they can go in a mail body.
    Route::post('email-images', [Admin\EmailImageController::class, 'store'])->name('admin.email-images.store');
    Route::get('flash-deal',     [Admin\FlashDealController::class, 'index'])->name('admin.flash-deal.index');
    Route::put('flash-deal',     [Admin\FlashDealController::class, 'update'])->name('admin.flash-deal.update');
    Route::get('store-settings', [Admin\StoreSettingsController::class, 'index'])->name('admin.store-settings.index');
    Route::put('store-settings', [Admin\StoreSettingsController::class, 'update'])->name('admin.store-settings.update');
    Route::get('site-text',      [Admin\SiteTextController::class, 'index'])->name('admin.site-text.index');
    Route::put('site-text',      [Admin\SiteTextController::class, 'update'])->name('admin.site-text.update');
    Route::get('bundles',        [Admin\BundleController::class, 'index'])->name('admin.bundles.index');
    Route::put('bundles/{bundle}', [Admin\BundleController::class, 'update'])->name('admin.bundles.update');
    Route::get('welcome-offer',  [Admin\WelcomeOfferController::class, 'index'])->name('admin.welcome-offer.index');
    Route::put('welcome-offer',  [Admin\WelcomeOfferController::class, 'update'])->name('admin.welcome-offer.update');
});

// ──────────────────────────────────────────────
//  Public frontend routes
// ──────────────────────────────────────────────
Route::get('/sitemap.xml', [SitemapController::class, 'index']);

Route::get('/', [\App\Http\Controllers\MarketController::class, 'home'])->name('home');
Route::get('/ad/{slug}', [\App\Http\Controllers\MarketController::class, 'adClick'])->middleware('throttle:120,1,ad-click')->name('ad.click');

// Company, help and policy pages (copy in resources/docs/pages.json).
foreach (\App\Support\Docs::PATHS as $slug => $path) {
    $route = Route::get($path, [\App\Http\Controllers\PageController::class, 'doc'])->defaults('slug', $slug);
    if ($name = ['returns' => 'return-policy', 'shipping' => 'shipping-policy', 'privacy' => 'privacy-policy', 'contact' => 'contact.show'][$slug] ?? null) {
        $route->name($name);
    }
}
Route::get('/refund-policy', [\App\Http\Controllers\PageController::class, 'doc'])->defaults('slug', 'returns')->name('refund-policy');
Route::get('/faq', [\App\Http\Controllers\PageController::class, 'help'])->name('faq');
Route::get('/sitemap', [\App\Http\Controllers\PageController::class, 'sitemap'])->name('sitemap');



Route::get('/thank-you',   [HomeController::class, 'thankYou'])->name('thank-you');
Route::post('/thank-you/account', [HomeController::class, 'createAccountFromOrder'])->middleware('throttle:5,1')->name('thank-you.account');
Route::post('/track-order/{tracking}/claim', [\App\Http\Controllers\ClaimController::class, 'store'])->middleware('throttle:6,60,claim')->name('claim.store');
Route::get('/track-order', [HomeController::class, 'trackOrder'])->middleware('throttle:30,1,track-order')->name('track-order');

Route::redirect('/shipping-method', '/shipping-policy', 301); // SEO: duplicate of shipping-policy

Route::get('/shop',             [\App\Http\Controllers\MarketController::class, 'shop'])->name('shop');
Route::post('/location',         [\App\Http\Controllers\MarketController::class, 'location'])->middleware('throttle:30,1,location')->name('location');
Route::post('/location/detect',  [\App\Http\Controllers\MarketController::class, 'detectLocation'])->middleware('throttle:10,1,locdetect')->name('location.detect');
Route::get('/search',           [\App\Http\Controllers\MarketController::class, 'search'])->name('search');
Route::get('/stores/{slug}/page/{uuid}', [\App\Http\Controllers\MarketController::class, 'store'])->where('uuid', '[0-9A-Fa-f-]{36}')->name('store.show');
Route::get('/store/{slug}', [\App\Http\Controllers\MarketController::class, 'storeLegacy']); // old address: sent on to the new one
Route::get('/shop-v1',          fn() => redirect('/shop', 301));
Route::redirect('/categories', '/sitemap', 301); // the old categories page
Route::redirect('/category/beauty-produts', '/category/beauty-health', 301); // SEO: typo fix (must precede dynamic route)
Route::get('/category/deals',   [\App\Http\Controllers\MarketController::class, 'deals'])->name('deals');
Route::get('/category/{slug}',  [\App\Http\Controllers\MarketController::class, 'category'])->name('category.landing');
Route::redirect('/product-category', '/shop', 301); // SEO: duplicate of /shop


Route::get('/search/suggestions',      [ProductController::class, 'suggestions'])->name('search.suggestions');
Route::redirect('/product-details', '/', 301);
Route::get('/product-details/{slug}',  [ProductController::class, 'show'])->name('product-details');

Route::get('/cart',          [CartController::class, 'index'])->name('cart');
Route::post('/cart/add',     [CartController::class, 'add'])->name('cart.add');
// Bundle add ("Frequently bought together" on the product page).
Route::post('/cart/add-many', [CartController::class, 'addMany'])->name('cart.add-many');
Route::post('/cart/add-bundle', [CartController::class, 'addBundle'])->name('cart.add-bundle');
Route::post('/cart/update',  [CartController::class, 'update'])->name('cart.update');
Route::post('/cart/remove',  [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/delivery', [CartController::class, 'delivery'])->name('cart.delivery');
Route::post('/cart/save-for-later', [CartController::class, 'saveForLater'])->name('cart.save-later');
Route::post('/cart/clear',   [CartController::class, 'clear'])->name('cart.clear');
Route::post('/cart/coupon',  [CartController::class, 'coupon'])->middleware('throttle:20,1,cart-coupon')->name('cart.coupon');
Route::post('/cart/coupon/remove', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::post('/cart/points', [CartController::class, 'points'])->name('cart.points');

// Stripe -> us. Signature-verified inside the controller; no session/CSRF.
Route::post('/stripe/webhook', \App\Http\Controllers\StripeWebhookController::class)->name('stripe.webhook');



Route::redirect('/contactus', '/contact', 301);
Route::post('/contactus', [ContactController::class, 'send'])->name('contact.send');
Route::post('/newsletter', [ContactController::class, 'newsletter'])->name('newsletter.subscribe');

// Opt-out target for the unsubscribe link in promotional email. Signed, so the
// URL itself is the credential; POST is what one-click unsubscribe clients use.
Route::match(['get', 'post'], '/unsubscribe', [MarketingController::class, 'unsubscribe'])
    ->middleware('signed')
    ->name('marketing.unsubscribe');

// New-customer welcome offer. Server-decided; the JSON only drives what the page shows.
Route::get('/welcome/status', [\App\Http\Controllers\WelcomeOfferController::class, 'status'])->name('welcome.status');
Route::post('/welcome/claim', [\App\Http\Controllers\WelcomeOfferController::class, 'claim'])->middleware('throttle:5,60')->name('welcome.claim');
