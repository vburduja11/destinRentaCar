<?php

use App\Models\User;
use Spatie\Activitylog\Models\Activity;

it('records a model change in the activity log', function () {
    $user = User::factory()->create(['name' => 'Jordan A. Reyes']);

    $user->update(['name' => 'Sam R. Ortiz']);

    $entry = Activity::query()
        ->where('subject_type', $user->getMorphClass())
        ->where('subject_id', $user->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($entry)->not->toBeNull();
    expect($entry->attribute_changes['old']['name'])->toBe('Jordan A. Reyes');
    expect($entry->attribute_changes['attributes']['name'])->toBe('Sam R. Ortiz');
});

it('never logs passwords or remember tokens', function () {
    $user = User::factory()->create();
    $user->update(['password' => 'something-new-123']);

    $entries = Activity::where('subject_id', $user->id)->get();
    foreach ($entries as $entry) {
        expect(json_encode($entry->toArray()))->not->toContain('password')->not->toContain('remember_token');
    }
});
