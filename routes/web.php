<?php

use App\Http\Controllers\Admin\InspectionPhotoController;
use App\Http\Controllers\Admin\LicenseImageController;
use App\Http\Controllers\Payments\BookingController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\InfoPagesController;
use App\Livewire\Booking\BookingFlow;
use App\Livewire\Booking\SignAgreement;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Booking flow (Figma "Website — Booking flow"): steps 1–4 in one Livewire component.
Route::get('/book', BookingFlow::class)->name('book');
Route::get('/book/return', [BookingController::class, 'return'])->name('book.return');
Route::middleware('signed')->group(function () {
    Route::get('/booking/{number}/confirmed', [BookingController::class, 'confirmed'])->name('booking.confirmed');
    Route::get('/booking/{number}/agreement', SignAgreement::class)->name('booking.agreement');
    Route::get('/booking/{number}/calendar.ics', [BookingController::class, 'calendar'])->name('booking.calendar');
});

// Stripe webhooks (CSRF-exempt in bootstrap/app.php, signature checked).
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

// License photos for staff: signed, short-lived, never cached, each view logged (spec §11).
Route::get('/admin/licenses/{image}', LicenseImageController::class)->middleware(['auth', 'signed'])->name('admin.license-image');
Route::get('/admin/inspection-photos/{photo}', InspectionPhotoController::class)->middleware(['auth', 'signed'])->name('admin.inspection-photo');

// Info pages (Figma page 3:3).
Route::get('/delivery', [InfoPagesController::class, 'delivery'])->name('delivery');
Route::get('/how-it-works', [InfoPagesController::class, 'howItWorks'])->name('how-it-works');
Route::get('/faq', [InfoPagesController::class, 'faq'])->name('faq');

Route::get('/my-booking', [InfoPagesController::class, 'myBooking'])->name('booking.manage');
Route::get('/legal/{page}', fn (string $page) => view('site.legal', ['page' => $page]))
    ->whereIn('page', ['terms', 'privacy', 'cancellation'])
    ->name('legal');
