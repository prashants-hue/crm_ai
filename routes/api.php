<?php

use App\Http\Controllers\ContactController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/contact-details', [ContactController::class, 'getContactDetails']);
Route::post('/search-company-url', [ContactController::class, 'searchCompanyUrl']);
Route::post('/memo-summary', [ContactController::class, 'summarizeMemos']);
Route::post('/stream', [ContactController::class, 'streamChat']);