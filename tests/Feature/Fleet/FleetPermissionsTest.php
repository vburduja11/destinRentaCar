<?php

/* Notion I4 roles: fleet, extras, zones → Owner ✅ · Manager ✅ · Counter staff view only. */

it('lets every staff role view the fleet and extras', function (string $who) {
    $user = $who();

    expect($user->can('fleet.view'))->toBeTrue();
})->with(['owner', 'manager', 'counterStaff']);

it('lets only the Owner and Manager change the fleet, extras and zones', function (string $who, bool $can) {
    expect($who()->can('fleet.manage'))->toBe($can);
})->with([['owner', true], ['manager', true], ['counterStaff', false]]);
