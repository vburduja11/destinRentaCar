<?php

/* Notion I8: shorter session and a Lock button on the shared counter iPad. */

it('has a Lock button that signs out to the login screen', function () {
    $this->actingAs(counterStaff());
    $this->get('/admin')->assertSee('data-testid="lock"', false)->assertSee('Lock the screen');

    $this->post(filament()->getLogoutUrl())->assertRedirect();
    $this->assertGuest();
});

it('signs counter staff out after a quiet spell, but not managers', function () {
    config(['drc.counter_idle_minutes' => 30]);
    $staff = counterStaff();
    $this->actingAs($staff)->get('/admin')->assertOk();

    $this->travel(31)->minutes();
    $this->get('/admin')->assertRedirect(filament()->getLoginUrl());
    $this->assertGuest();

    $this->actingAs(manager())->get('/admin')->assertOk();
    $this->travel(31)->minutes();
    $this->get('/admin')->assertOk();
});
