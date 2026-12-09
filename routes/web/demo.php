<?php

use App\Http\Controllers\DemoAcceptanceController;
use Illuminate\Support\Facades\Route;
use Tabuna\Breadcrumbs\Trail;

Route::middleware('auth')->group(function () {
    Route::get('demo/acceptances', [DemoAcceptanceController::class, 'index'])->name('demo.acceptances')
        ->breadcrumbs(fn (Trail $trail) => $trail->parent('home')->push(trans('demo.title'), route('demo.acceptances')));
    Route::post('demo/acceptances/{acceptance}', [DemoAcceptanceController::class, 'respond'])
        ->whereNumber('acceptance')->name('demo.acceptances.respond');
});
