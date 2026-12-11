<?php

use App\Domain\Input\Emails;
use App\Domain\Input\LicenseNumber;
use App\Domain\Input\Names;
use App\Domain\Input\Phone;
use App\Domain\Input\PostalCode;

/* fix/input-validation: the plain-PHP cleaners every form uses (server side of each rule). */

it('stores phones in E.164 and shows them formatted', function (string $typed, string $country, ?string $e164, ?string $shown) {
    expect(Phone::toE164($typed, $country))->toBe($e164)
        ->and($e164 === null ? null : Phone::display($e164))->toBe($shown);
})->with([
    'US with punctuation' => ['(850) 629-9209', 'US', '+18506299209', '(850) 629-9209'],
    'US digits with 1' => ['1 850 629 9209', 'US', '+18506299209', '(850) 629-9209'],
    'US 555 sample' => ['850-555-0142', 'US', '+18505550142', '(850) 555-0142'],
    'already E.164' => ['+18506299209', 'US', '+18506299209', '(850) 629-9209'],
    'UK mobile' => ['07400 123456', 'GB', '+447400123456', '+44 7400 123456'],
    'too short' => ['629-9209', 'US', null, null],
    'impossible area code' => ['(123) 456-7890', 'US', null, null],
    'letters' => ['call me', 'US', null, null],
]);

it('makes tel: links with E.164 and leaves unparseable old values alone when displayed', function () {
    expect(Phone::tel('+18506299209'))->toBe('tel:+18506299209')
        ->and(Phone::display('ask at desk'))->toBe('ask at desk')
        ->and(Phone::display(null))->toBe('');
});

it('cleans names: trims, collapses spaces, smart capitals without breaking McDonald or O\'Neil', function (string $typed, string $clean) {
    expect(Names::clean($typed))->toBe($clean);
})->with([
    ['  jordan   a.  reyes ', 'Jordan A. Reyes'],
    ['SAM R. ORTIZ', 'Sam R. Ortiz'],
    ["mary o'neil", "Mary O'Neil"],
    ['ronald mcdonald', 'Ronald McDonald'],
    ['Ronald McDonald', 'Ronald McDonald'],
    ['anne-marie dupont', 'Anne-Marie Dupont'],
    ['José Núñez', 'José Núñez'],
    ['DeShawn van der Berg', 'DeShawn van der Berg'],
]);

it('accepts only letters, spaces and \' - . in names', function () {
    expect(Names::valid("Jordan A. O'Neil-Reyes"))->toBeTrue()
        ->and(Names::valid('José Núñez'))->toBeTrue()
        ->and(Names::valid('Jordan2'))->toBeFalse()
        ->and(Names::valid('<script>'))->toBeFalse();
});

it('matches a license name to a driver name across case, accents and middle names', function (string $a, string $b, bool $match) {
    expect(Names::matches($a, $b))->toBe($match);
})->with([
    ['Jordan A. Reyes', 'jordan reyes', true],
    ['José Núñez', 'JOSE NUNEZ', true],
    ['Jordan Alexander Reyes', 'Jordan A Reyes', true],
    ['Sam R. Ortiz', 'Jordan A. Reyes', false],
    ['Jordan Reyes', 'Jordan Ortiz', false],
    ['Anne-Marie Dupont', 'Anne Marie Dupont', true],
]);

it('trims and lowercases emails and suggests a fix for common domain typos', function () {
    expect(Emails::normalise('  Jordan.Reyes@GMAIL.COM '))->toBe('jordan.reyes@gmail.com')
        ->and(Emails::suggest('jordan@gmial.com'))->toBe('jordan@gmail.com')
        ->and(Emails::suggest('jordan@yaho.com'))->toBe('jordan@yahoo.com')
        ->and(Emails::suggest('jordan@hotmail.con'))->toBe('jordan@hotmail.com')
        ->and(Emails::suggest('jordan@gmail.com'))->toBeNull()
        ->and(Emails::suggest('jordan@example.com'))->toBeNull();
});

it('uppercases license numbers and allows letters, numbers and dashes, 4 to 20 long', function () {
    expect(LicenseNumber::normalise('  r123-456 789 '))->toBe('R123-456789')
        ->and(LicenseNumber::valid('R123-456789', 4, 20))->toBeTrue()
        ->and(LicenseNumber::valid('R12', 4, 20))->toBeFalse()
        ->and(LicenseNumber::valid(str_repeat('A', 21), 4, 20))->toBeFalse()
        ->and(LicenseNumber::valid('R123/456', 4, 20))->toBeFalse();
});

it('accepts 5-digit ZIPs and ZIP+4', function () {
    expect(PostalCode::valid('32550'))->toBeTrue()
        ->and(PostalCode::valid('32550-1234'))->toBeTrue()
        ->and(PostalCode::valid('3255'))->toBeFalse()
        ->and(PostalCode::valid('32550-12'))->toBeFalse();
});
