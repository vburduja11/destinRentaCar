<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Manage\ManageAccess;
use App\Models\Driver;
use Illuminate\Support\Facades\Mail;

/* Drag and drop a photo onto the tiles (owner, Dec 10: "drag and drop is not working, only browse"). */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    $this->reservation = managedBooking($this);
    $sam = Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000', 'license_state' => 'Florida, USA', 'license_expires' => '2030-02-02', 'status' => DriverStatus::NeedsPhoto]);
    $this->reservation->drivers()->attach($sam, ['role' => 'main']);
    $this->sam = $sam;
    $link = parse_url(app(ManageAccess::class)->link($this->reservation, 30));
    $this->open = $link['path'].'?'.$link['query'];
});

function dropOn(string $selector, bool $itemsOnly = false, string $type = 'image/png'): string
{
    $items = $itemsOnly ? 'true' : 'false';

    return <<<JS
        (() => {
            const dt = new DataTransfer();
            dt.items.add(new File([new Uint8Array([137, 80, 78, 71])], 'license.png', { type: '{$type}' }));
            if ({$items}) Object.defineProperty(dt, 'files', { value: [] });
            const tile = document.querySelector('[data-drop="license"]');
            const target = document.querySelector('{$selector}');
            const event = (type) => {
                const e = new DragEvent(type, { bubbles: true, cancelable: true, dataTransfer: dt });
                target.dispatchEvent(e);
                return e;
            };
            event('dragenter'); const over = event('dragover');
            const hovering = Alpine.\$data(tile).over && over.defaultPrevented;
            event('drop');
            const state = Alpine.\$data(tile);
            return hovering && (state.scanning || state.file === 'license.png') && state.error === '';
        })()
    JS;
}

it('takes a photo dropped anywhere on the license tile, even from the Photos app', function () {
    $page = visit($this->open)->resize(1440, 900);
    $page->navigate(route('manage.photo', [$this->reservation->number, $this->sam->public_id], false))->assertSee('Upload a new photo');

    $page->assertScript(dropOn('[data-drop="license"] p'), true);
    $page->navigate(route('manage.photo', [$this->reservation->number, $this->sam->public_id], false));
    $page->assertScript(dropOn('[data-drop="license"]', itemsOnly: true), true);
    $page->navigate(route('manage.photo', [$this->reservation->number, $this->sam->public_id], false));
    $page->assertScript(dropOn('[data-drop="license"] span', type: ''), true);
});

it('keeps the page when a photo is dropped next to the tile', function () {
    $page = visit($this->open)->resize(1440, 900);
    $page->navigate(route('manage.photo', [$this->reservation->number, $this->sam->public_id], false));

    $page->assertScript(<<<'JS'
        (() => {
            const dt = new DataTransfer();
            dt.items.add(new File(['x'], 'license.png', { type: 'image/png' }));
            const e = new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt });
            document.querySelector('h1').dispatchEvent(e);
            return e.defaultPrevented;
        })()
    JS, true);
});

it('shows the steps still needed in red at the top (screenshot)', function () {
    $this->reservation->drivers()->detach();
    visit($this->open)->resize(1440, 1100)->assertSee('Send your license')->assertSee('Needed before pickup')
        ->assertNoJavaScriptErrors()->screenshot(true, 'p14-manage-todo');
});

it('turns an iPhone HEIC photo into a JPEG in the browser before it uploads', function () {
    setPolicy('uploads.min_short_side_px', 100); // the sample HEIC is small; this test is about the format
    $heic = base64_encode((string) file_get_contents(base_path('tests/fixtures/license.heic')));
    $page = visit($this->open)->resize(1440, 900);
    $page->navigate(route('manage.photo', [$this->reservation->number, $this->sam->public_id], false))->assertSee('Upload a new photo');

    // What leaves the browser: Livewire sends the photo in an XHR FormData (files[]).
    $page->assertScript(<<<JS
        (async () => {
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function (body) {
                if (body instanceof FormData) window.__sent = body.getAll('files[]').map((f) => f.name + ' ' + f.type);
                return send.call(this, body);
            };
            const bytes = Uint8Array.from(atob('{$heic}'), (c) => c.charCodeAt(0));
            const state = Alpine.\$data(document.querySelector('[data-drop="license"]'));
            state.take([new File([bytes], 'IMG_0420.HEIC', { type: 'image/heic' })]);
            for (let i = 0; i < 150 && ! window.__sent; i++) await new Promise((r) => setTimeout(r, 100));
            return JSON.stringify(window.__sent ?? state.error);
        })()
    JS, '["IMG_0420.jpg image/jpeg"]');
});
