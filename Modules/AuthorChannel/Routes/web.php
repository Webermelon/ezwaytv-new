<?php

use Illuminate\Support\Facades\Route;
use Modules\AuthorChannel\Http\Controllers\API\AuthorChannelRatingController;
use Modules\Frontend\Http\Controllers\ReactMetaController;

Route::group(['prefix' => 'on-demand', 'middleware' => ['web']], function () {
    Route::get('/', [ReactMetaController::class, 'onDemandIndex'])->name('author_channels.index');
    Route::get('{username}', [ReactMetaController::class, 'onDemandShow'])->name('author_channels.show');

    // Channel ratings (session auth, used by the website SPA)
    Route::get('{username}/rating', [AuthorChannelRatingController::class, 'show'])->name('author_channels.rating.show');
    Route::middleware('user')->group(function () {
        Route::post('{username}/rating', [AuthorChannelRatingController::class, 'store'])
            ->middleware('throttle:30,1')->name('author_channels.rating.store');
        Route::delete('{username}/rating', [AuthorChannelRatingController::class, 'destroy'])
            ->middleware('throttle:30,1')->name('author_channels.rating.destroy');
    });
});

Route::group(['prefix' => 'author-channels', 'middleware' => ['web']], function () {
    Route::get('/', fn () => redirect()->route('author_channels.index', [], 301));
    Route::get('{username}', fn ($username) => redirect()->route('author_channels.show', $username, 301));
});
