<?php

use App\Http\Controllers\Admin\OnlineOrderController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\StoreCustomerLinkController;
use App\Http\Controllers\Admin\StorePaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('ecommerce')->name('ecommerce.')->where(['record' => '[0-9]+', 'item' => '[0-9]+'])->group(function (): void {
    Route::get('/', [OnlineOrderController::class, 'index'])->name('index');
    Route::get('orders/export', [OnlineOrderController::class, 'export'])->name('export');
    Route::get('orders/{record}', [OnlineOrderController::class, 'show'])->name('order');
    Route::get('orders/{record}/packing-slip', [OnlineOrderController::class, 'show'])->name('packing');
    Route::get('orders/{record}/invoice', [OnlineOrderController::class, 'invoice'])->name('invoice');
    Route::get('orders/{record}/payments/{payment}/evidence', [StorePaymentController::class, 'evidence'])->whereNumber('payment')->name('payment.evidence');
    Route::post('orders/{record}/payments/{payment}/refund', [StorePaymentController::class, 'refund'])->whereNumber('payment')->name('payment.refund');
    Route::post('orders/{record}/payments/{payment}/{decision}', [StorePaymentController::class, 'review'])
        ->whereNumber('payment')->whereIn('decision', ['confirm', 'reject'])->name('payment.review');
    Route::post('orders/{record}/{action}', [OnlineOrderController::class, 'transition'])
        ->whereIn('action', ['confirm', 'pack', 'dispatch', 'handover', 'deliver', 'collect', 'complete', 'cancel'])->name('transition');
    Route::post('orders/{record}/returns/{action}', [OnlineOrderController::class, 'transitionReturn'])
        ->whereIn('action', ['approve', 'reject', 'receive', 'credit', 'refund'])->name('return.transition');
    Route::post('orders/{record}/returns/{action}/{returnId}', [OnlineOrderController::class, 'transitionReturn'])
        ->whereNumber('returnId')->whereIn('action', ['approve', 'reject', 'receive', 'restock', 'credit', 'refund'])->name('return.change');
    Route::get('settings', [StoreSettingsController::class, 'settings'])->name('settings');
    Route::get('customer-links', [StoreCustomerLinkController::class, 'index'])->name('customer-links');
    Route::post('customer-links/{record}', [StoreCustomerLinkController::class, 'link'])->name('customer-links.save');
    Route::post('settings', [StoreSettingsController::class, 'saveSettings'])->name('settings.save');
    Route::get('products', [StoreSettingsController::class, 'catalog'])->name('products');
    Route::get('products/{item}', [StoreSettingsController::class, 'product'])->name('product');
    Route::post('products/{item}', [StoreSettingsController::class, 'saveProduct'])->name('product.save');
    Route::get('directory/{kind}', [StoreSettingsController::class, 'directory'])->whereIn('kind', ['categories', 'brands', 'groups'])->name('directory');
    Route::post('directory/{kind}/{record?}', [StoreSettingsController::class, 'saveDirectory'])->whereIn('kind', ['categories', 'brands', 'groups'])->name('directory.save');
    Route::get('checkout/{kind}', [StoreSettingsController::class, 'options'])->whereIn('kind', ['shipping_methods', 'coupons'])->name('options');
    Route::post('checkout/{kind}/{record?}', [StoreSettingsController::class, 'saveOptions'])->whereIn('kind', ['shipping_methods', 'coupons'])->name('options.save');
});
