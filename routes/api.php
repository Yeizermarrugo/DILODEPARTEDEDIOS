<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BulkUploadController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ShortUrlController;

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::post('/bulk-upload', [BulkUploadController::class, 'store']);
    Route::post('/bulk-upload/video', [BulkUploadController::class, 'storeVideo']);
    Route::get('/bucket/images', [BulkUploadController::class, 'index']);
});

//-------- Likes API ---------
Route::get('/likes/{type}/{id}',  [LikeController::class, 'show']);
Route::post('/likes/{type}/{id}', [LikeController::class, 'toggle'])->middleware('throttle:30,1,like');


Route::get('/short-url/{type}/{id}', [ShortUrlController::class, 'getOrCreate'])
    ->middleware('throttle:30,1,short-url');
Route::post('/share/{type}/{id}', [ShortUrlController::class, 'trackShare'])
    ->middleware('throttle:20,1,share');

Route::post('/push/subscribe',   [PushSubscriptionController::class, 'subscribe'])->middleware('throttle:10,1,push');
Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe'])->middleware('throttle:10,1,push');
Route::get('/push/vapid-key',    [PushSubscriptionController::class, 'vapidKey']);

//-------- Contact --------
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1,contact');