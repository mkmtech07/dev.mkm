<?php

use App\Http\Controllers\Frontend\ShopController;
use App\Http\Controllers\Frontend\StoreIdentityController;
use App\Http\Controllers\Frontend\StoreSupportController;
use App\Http\Middleware\ResolveTenant;
use App\Services\Ecommerce\Storefront;
use Illuminate\Support\Facades\Route;

Route::prefix('shop/{slug}')->name('shop.')->withoutMiddleware(ResolveTenant::class)
    ->where(['slug' => Storefront::SLUG, 'product' => Storefront::SLUG, 'number' => 'WEB-[A-F0-9]{20}'])
    ->middleware('throttle:120,1,storefront')->group(function (): void {
        Route::get('/', [ShopController::class, 'page'])->name('home');
        Route::get('products/{product}', [ShopController::class, 'page'])->name('product');
        Route::get('policies/{policy}', [ShopController::class, 'page'])->whereIn('policy', array_keys(Storefront::POLICIES))->name('policy');
        Route::get('cart', [ShopController::class, 'page'])->name('cart.page');
        Route::get('account', [ShopController::class, 'page'])->name('account.page');
        Route::prefix('support')->name('support.')->whereNumber(['id', 'message'])->group(function (): void {
            Route::get('/', [StoreSupportController::class, 'index'])->name('index');
            Route::post('/', [StoreSupportController::class, 'store'])->middleware('throttle:10,1,shop-support')->block()->name('store');
            Route::get('{id}', [StoreSupportController::class, 'show'])->name('show');
            Route::post('{id}/replies', [StoreSupportController::class, 'reply'])->middleware('throttle:10,1,shop-support')->block()->name('reply');
            Route::get('{id}/attachments/{message}', [StoreSupportController::class, 'download'])->name('attachment');
        });
        Route::get('track', [ShopController::class, 'trackingPage'])->name('track.page');
        Route::get('image/{image}', [ShopController::class, 'image'])->where('image', '[a-f0-9-]{36}\.(?:jpe?g|png|webp)')->name('image');
        Route::get('sitemap.xml', [ShopController::class, 'sitemap'])->name('sitemap');
        Route::get('orders/{number}/payment-evidence/{id}', [ShopController::class, 'paymentEvidence'])->whereNumber('id')->name('payment.evidence');

        Route::prefix('api')->group(function (): void {
            Route::get('catalog', [ShopController::class, 'catalog'])->name('catalog');
            Route::get('products/{product}', [ShopController::class, 'product'])->name('product.data');
            Route::get('cart', [ShopController::class, 'cart'])->name('cart');
            Route::get('orders', [ShopController::class, 'history'])->name('orders');
            Route::get('orders/{number}', [ShopController::class, 'order'])->name('order');
            Route::get('orders/{number}/invoice', [ShopController::class, 'invoice'])->name('invoice');
            Route::post('orders/{number}/return', [ShopController::class, 'requestReturn'])->middleware('throttle:10,1,shop-return')->block()->name('return');
            Route::post('orders/{number}/payment', [ShopController::class, 'submitPayment'])->middleware('throttle:10,1,shop-payment')->block()->name('payment.submit');
            Route::post('cart/line', [ShopController::class, 'line'])->block()->name('cart.line');
            Route::post('cart/coupon', [ShopController::class, 'coupon'])->block()->name('cart.coupon');
            Route::post('quote', [ShopController::class, 'quote'])->middleware('throttle:30,1,shop-quote')->block()->name('quote');
            Route::post('orders', [ShopController::class, 'place'])->middleware('throttle:12,1,shop-checkout')->block()->name('place');
            Route::post('orders/recover', [ShopController::class, 'recover'])->middleware('throttle:12,1,shop-recover')->block()->name('recover');
            Route::post('track', [ShopController::class, 'track'])->middleware('throttle:12,1,shop-track')->block()->name('track');
            Route::post('register', [ShopController::class, 'authenticate'])->middleware('throttle:5,1,shop-register')->block()->name('register');
            Route::post('login', [ShopController::class, 'authenticate'])->middleware('throttle:8,1,shop-login')->block()->name('login');
            Route::post('logout', [ShopController::class, 'logout'])->block()->name('logout');
            Route::post('password/forgot', [StoreIdentityController::class, 'forgot'])->middleware('throttle:6,10,shop-forgot')->name('password.forgot');
            Route::post('password/reset', [StoreIdentityController::class, 'reset'])->middleware('throttle:8,10,shop-reset')->block()->name('password.reset');
            Route::get('addresses', [StoreIdentityController::class, 'addresses'])->name('addresses');
            Route::post('addresses/{id?}', [StoreIdentityController::class, 'saveAddress'])->whereNumber('id')->block()->name('addresses.save');
            Route::delete('addresses/{id}', [StoreIdentityController::class, 'deleteAddress'])->whereNumber('id')->block()->name('addresses.delete');
        });
    });
