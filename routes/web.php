<?php

use App\Domain\Site\Seo\LandingPages;
use App\Http\Controllers\Admin\InspectionPhotoController;
use App\Http\Controllers\Admin\LicenseImageController;
use App\Http\Controllers\AgencyFeedController;
use App\Http\Controllers\BookPhoneController;
use App\Http\Controllers\CustomerExportController;
use App\Http\Controllers\Documents\EmailPreviewController;
use App\Http\Controllers\Documents\RenterDocumentController;
use App\Http\Controllers\Documents\StaffDocumentController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\Manage\OpenBookingController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NewsletterCsvController;
use App\Http\Controllers\Payments\BookingController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\ReportCsvController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\ContentController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\IndexNowKeyController;
use App\Http\Controllers\Site\InfoPagesController;
use App\Http\Controllers\Site\LandingPagesController;
use App\Http\Controllers\Site\LegalPagesController;
use App\Http\Controllers\Site\ShareCardController;
use App\Http\Controllers\Site\WebVitalsController;
use App\Http\Middleware\EnsureManageAccess;
use App\Livewire\Booking\BookingFlow;
use App\Livewire\Booking\SignAgreement;
use App\Livewire\Manage\AddDriverExtras;
use App\Livewire\Manage\AddLicense;
use App\Livewire\Manage\CancelBooking;
use App\Livewire\Manage\ChangeDates;
use App\Livewire\Manage\Dashboard;
use App\Livewire\Manage\DepositCard;
use App\Livewire\Manage\FindBooking;
use App\Livewire\Manage\PayBalance;
use App\Livewire\Manage\ReplacePhoto;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/llms.txt', [LlmsController::class, 'summary'])->name('llms');
Route::get('/llms-full.txt', [LlmsController::class, 'full'])->name('llms.full');

// Booking flow (Figma "Website — Booking flow"): steps 1–4 in one Livewire component.
Route::get('/book', BookingFlow::class)->name('book');
Route::get('/book/return', [BookingController::class, 'return'])->name('book.return');
Route::get('/book/phone/{token}', BookPhoneController::class)->middleware('signed')->whereUuid('token')->name('book.phone');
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
Route::get('/admin/documents/{document}', StaffDocumentController::class)->middleware('auth')->name('admin.document');
Route::get('/admin/emails/{log}', EmailPreviewController::class)->middleware('auth')->name('admin.email');
Route::get('/admin/reports/bookings.csv', ReportCsvController::class)->middleware('auth')->name('admin.reports.csv');
Route::get('/admin/customers/{customer}/export', CustomerExportController::class)->middleware('auth')->name('admin.customers.export');

// Search landing pages: car types and places (SEO part 3), from the fleet and the settings.
Route::get('/cars', [LandingPagesController::class, 'cars'])->name('cars.index');
Route::get('/cars/{slug}', [LandingPagesController::class, 'car'])->where('slug', '[a-z0-9-]+')->name('cars.show');
Route::get('/locations', [LandingPagesController::class, 'places'])->name('locations.index');
Route::get('/locations/{slug}', [LandingPagesController::class, 'place'])->where('slug', '[a-z0-9-]+')->name('locations.show');

// Share card sources for scripts/share-images.mjs (never in production).
if (! app()->isProduction()) {
    Route::get('/_share', [ShareCardController::class, 'index']);
    Route::get('/_share/{key}', [ShareCardController::class, 'show'])->where('key', '[a-z0-9-]+');
}

// Old destinrentacar.com addresses (/en, /en/category/14, /en/single-car/…) move here for good.
Route::get('/en/{path?}', fn (LandingPages $pages, ?string $path = null) => redirect($pages->oldPath('en/'.($path ?? '')), 301))
    ->where('path', '.*')->name('old-site');

// Footer newsletter (Figma "Newsletter signup"): double opt-in; the email links are signed.
Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:6,1')->name('newsletter.subscribe');
Route::middleware('signed')->group(function () {
    Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->name('newsletter.confirm');
    Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->name('newsletter.unsubscribe');
});
Route::get('/admin/newsletter.csv', NewsletterCsvController::class)->middleware('auth')->name('admin.newsletter.csv');

// Info pages (Figma page 3:3).
Route::get('/delivery', [InfoPagesController::class, 'delivery'])->name('delivery');
Route::get('/how-it-works', [InfoPagesController::class, 'howItWorks'])->name('how-it-works');
Route::get('/faq', [InfoPagesController::class, 'faq'])->name('faq');

// Manage My Booking (spec §4.3, Figma 334:897 …): booking number + email → emailed link or code.
Route::get('/my-booking', FindBooking::class)->name('booking.manage');
Route::get('/my-booking/{number}/open', OpenBookingController::class)->middleware('signed:relative')->name('manage.open');
Route::middleware(EnsureManageAccess::class)->prefix('/my-booking/{number}')->group(function () {
    Route::get('/', Dashboard::class)->name('manage.dashboard');
    Route::get('/dates', ChangeDates::class)->name('manage.dates');
    Route::get('/add', AddDriverExtras::class)->name('manage.add');
    Route::get('/photo/{driver}', ReplacePhoto::class)->name('manage.photo');
    Route::get('/license', AddLicense::class)->name('manage.license');
    Route::get('/cancel', CancelBooking::class)->name('manage.cancel');
    Route::get('/pay', PayBalance::class)->name('manage.pay');
    Route::get('/deposit-card', DepositCard::class)->name('manage.deposit-card');
    Route::get('/documents/{kind}', RenterDocumentController::class)->name('manage.document');
});
Route::get('/legal/{page}', [LegalPagesController::class, 'show'])
    ->whereIn('page', ['terms', 'privacy', 'cancellation'])
    ->name('legal');

// SEO phase 2: contact, guides, authors, IndexNow key file, real-user Web Vitals, then content pages last.
Route::get('/contact', ContactController::class)->name('contact');
Route::get('/guides', [ContentController::class, 'guides'])->name('guides.index');
Route::get('/guides/{slug}', [ContentController::class, 'guide'])->where('slug', '[a-z0-9-]+')->name('guides.show');
Route::get('/authors/{slug}', [ContentController::class, 'author'])->where('slug', '[a-z0-9-]+')->name('authors.show');
Route::get('/indexnow-key.txt', IndexNowKeyController::class)->name('indexnow.key');
Route::get('/agency-feed/seo.json', AgencyFeedController::class)->middleware('throttle:30,1')->name('agency.feed');
Route::post('/_vitals', WebVitalsController::class)->middleware('throttle:60,1')->name('vitals');
// One segment, never a reserved path: content pages written in Agency › Content (e.g. /about-us).
Route::get('/{slug}', [ContentController::class, 'page'])
    ->where('slug', '(?!(admin|livewire|filament|storage|build|images|up|book|booking|cars|locations|guides|authors|legal|my-booking|newsletter|contact|faq|delivery|how-it-works|en)$)[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('content.show');
