<?php

it('loads the home page on desktop (1440) with no console errors', function () {
    $page = visit('/')->resize(1440, 900);

    $page->assertSee('Destin Rent A Car')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('loads the home page on a phone (390) with no console errors', function () {
    $page = visit('/')->resize(390, 844);

    $page->assertSee('Destin Rent A Car')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
