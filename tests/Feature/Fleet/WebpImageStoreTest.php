<?php

use App\Domain\Fleet\WebpImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('converts an upload to WebP and keeps no original', function () {
    Storage::fake('public');
    $upload = UploadedFile::fake()->image('car.png', 800, 500);

    $path = app(WebpImageStore::class)->store($upload, 'fleet');

    expect($path)->toStartWith('fleet/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);
    expect(Storage::disk('public')->allFiles())->toBe([$path])
        ->and(mime_content_type(Storage::disk('public')->path($path)))->toBe('image/webp');
});

it('refuses files that are not images', function () {
    Storage::fake('public');

    app(WebpImageStore::class)->store(UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'fleet');
})->throws(InvalidArgumentException::class);
