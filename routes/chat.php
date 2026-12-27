<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::inertia('account/inbox', 'inbox', ['owner' => false])->middleware('role:CUSTOMER')->name('account.inbox');
    Route::inertia('shop-owner/inbox', 'inbox', ['owner' => true])->middleware('role:SHOP_OWNER')->name('shop-owner.inbox');

    Route::prefix('api/chat')->name('chat.')->controller(ChatController::class)->group(function () {
        Route::get('customer/conversations', 'customer')->middleware('role:CUSTOMER')->name('customer');
        Route::post('customer/conversations', 'start')->middleware(['role:CUSTOMER', 'throttle:30,1,chat-start'])->name('start');
        Route::get('shop-owner/conversations', 'owner')->middleware('role:SHOP_OWNER')->name('owner');
        Route::prefix('conversations/{conversation}')->whereUuid('conversation')->group(function () {
            Route::get('messages', 'messages')->name('messages');
            Route::post('messages', 'send')->middleware('throttle:60,1,chat-send')->name('send');
            Route::post('attachments', 'upload')->middleware('throttle:15,1,chat-upload')->name('upload');
            Route::get('attachments/{message}', 'file')->whereUuid('message')->name('file');
            Route::put('read', 'read')->name('read');
        });
    });
});
