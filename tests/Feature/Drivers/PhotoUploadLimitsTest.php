<?php

use App\Livewire\Booking\BookingFlow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Livewire\Livewire;

/*
| QA BUG-03: the page promises photos up to 15 MB, so Livewire's temporary upload must take 15 MB too
| (its default is 12 MB), and a refused upload says why in plain words instead of "files.0".
*/

function postTemporaryUpload(object $test, UploadedFile $file)
{
    Storage::fake('tmp-for-tests');

    return $test->post((new GenerateSignedUploadUrl)->forLocal(), ['files' => [$file]], ['Accept' => 'application/json']);
}

it('lets Livewire hold a photo of up to 15 MB while the renter fills in the step', function () {
    expect(config('livewire.temporary_file_upload.rules'))->toBe(['required', 'file', 'max:15360']);

    postTemporaryUpload($this, UploadedFile::fake()->create('IMG_0001.jpg', 13 * 1024, 'image/jpeg'))->assertOk();
});

it('refuses a photo over 15 MB with a message people understand', function () {
    postTemporaryUpload($this, UploadedFile::fake()->create('IMG_0002.jpg', 16 * 1024, 'image/jpeg'))
        ->assertStatus(422)
        ->assertJson(['errors' => ['files.0' => ['That photo is over 15 MB. Try a smaller one.']]]);
});

it('puts a refused upload on the photo field, in plain words', function () {
    seedSettings();

    Livewire::test(BookingFlow::class)
        ->call('_uploadErrored', 'licensePhoto', json_encode(['errors' => ['files.0' => ['That photo is over 15 MB. Try a smaller one.']]]), false)
        ->assertHasErrors(['licensePhoto' => 'That photo is over 15 MB. Try a smaller one.']);

    Livewire::test(BookingFlow::class)
        ->call('_uploadErrored', 'licensePhoto', null, false)
        ->assertHasErrors(['licensePhoto' => 'That photo did not upload. Check your connection and try again, or use a smaller photo.']);
});

it('documents the PHP upload limits for the server', function () {
    expect(file_get_contents(base_path('README.md')))
        ->toContain('upload_max_filesize = 16M')
        ->toContain('post_max_size = 20M');
});

it('clears the refused-upload message once a new photo arrives', function () {
    seedSettings();
    Storage::fake('tmp-for-tests');

    Livewire::test(BookingFlow::class)
        ->call('_uploadErrored', 'licensePhoto', null, false)
        ->assertHasErrors('licensePhoto')
        ->photo('licensePhoto')
        ->assertHasNoErrors('licensePhoto');
});
