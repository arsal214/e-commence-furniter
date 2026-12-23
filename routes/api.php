<?php

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\Api\SellerMobileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('banners', [MobileController::class, 'banners']);
    Route::get('app-config', [MobileController::class, 'appConfig']);
    Route::get('categories', [MobileController::class, 'categories']);
    Route::get('categories/{slug}', [MobileController::class, 'category']);
    Route::get('products', [MobileController::class, 'products']);
    Route::get('products/{slug}', [MobileController::class, 'product']);
    Route::get('products/{slug}/quote', [MobileController::class, 'quote']);
    Route::post('register', [MobileController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [MobileController::class, 'login'])->middleware('throttle:10,1');
    Route::post('login/two-factor', [MobileController::class, 'twoFactor'])->middleware('throttle:10,1');
    Route::post('auth/google', [MobileController::class, 'google'])->middleware('throttle:10,1');
    Route::post('auth/apple', [MobileController::class, 'apple'])->middleware('throttle:10,1');
    Route::post('forgot-password', [AccountApiController::class, 'forgot'])->middleware('throttle:5,1');

    Route::middleware(['auth:sanctum', 'not-banned'])->group(function () {
        Route::get('me', [AccountApiController::class, 'me']);
        Route::patch('me', [AccountApiController::class, 'update']);
        Route::post('me/password', [AccountApiController::class, 'password'])->middleware('throttle:10,1');
        Route::delete('me', [AccountApiController::class, 'destroy'])->middleware('throttle:5,1');
        Route::post('logout', [MobileController::class, 'logout']);
        Route::post('push-token', [MobileController::class, 'pushToken'])->middleware('throttle:20,1');

        Route::post('orders', [MobileController::class, 'order'])->middleware('throttle:20,1');
        Route::get('orders', [MobileController::class, 'orders']);
        Route::get('orders/{tracking}', [MobileController::class, 'orderShow']);
        Route::post('orders/{tracking}/pay', [MobileController::class, 'pay'])->middleware('throttle:20,1');
        Route::post('coupon', [MobileController::class, 'couponQuote'])->middleware('throttle:30,1');

        Route::get('wishlist', [MobileController::class, 'wishlist']);
        Route::post('wishlist/{slug}', [MobileController::class, 'toggleWishlist'])->middleware('throttle:60,1');
        Route::post('products/{slug}/bid', [MobileController::class, 'bid'])->middleware('throttle:30,1');
        Route::post('products/{slug}/offer', [MobileController::class, 'makeOffer'])->middleware('throttle:20,1');
        Route::post('offers/{offer}', [MobileController::class, 'answerOffer'])->middleware('throttle:30,1');
        Route::post('products/{slug}/reviews', [MobileController::class, 'review'])->middleware('throttle:20,1');

        Route::get('addresses', [AccountApiController::class, 'addresses']);
        Route::post('addresses', [AccountApiController::class, 'addAddress'])->middleware('throttle:30,1');
        Route::post('addresses/{id}/default', [AccountApiController::class, 'defaultAddress']);
        Route::delete('addresses/{id}', [AccountApiController::class, 'deleteAddress']);

        Route::get('conversations', [AccountApiController::class, 'conversations']);
        Route::post('conversations', [AccountApiController::class, 'start'])->middleware('throttle:20,1');
        Route::get('conversations/{id}', [AccountApiController::class, 'messages']);
        Route::post('conversations/{id}', [AccountApiController::class, 'send'])->middleware('throttle:60,1');
        Route::post('conversations/{id}/block', [AccountApiController::class, 'block'])->middleware('throttle:20,1');
        Route::get('blocks', [AccountApiController::class, 'blocks']);
        Route::delete('blocks/{seller}', [AccountApiController::class, 'unblock']);
        Route::post('reviews/{id}/report', [\App\Http\Controllers\Api\MobileController::class, 'reportReview'])->middleware('throttle:10,1');
        Route::post('conversations/{id}/report', [AccountApiController::class, 'report'])->middleware('throttle:10,1');

        Route::prefix('seller')->group(function () {
            Route::get('listings', [SellerMobileController::class, 'listings']);
            Route::patch('listings/{id}', [SellerMobileController::class, 'update'])->middleware('throttle:60,1');
            Route::get('payments', [SellerMobileController::class, 'payments']);
            Route::get('analytics', [SellerMobileController::class, 'analytics']);
            Route::get('orders', [SellerMobileController::class, 'orders']);
            Route::post('orders/{shipment}/ship', [SellerMobileController::class, 'ship'])->middleware('throttle:60,1');
            Route::post('orders/{shipment}/delivered', [SellerMobileController::class, 'delivered'])->middleware('throttle:60,1');
        });
    });
});
