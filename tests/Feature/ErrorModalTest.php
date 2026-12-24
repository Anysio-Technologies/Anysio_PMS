<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ErrorModalTest extends TestCase
{
    /** Alpine only opens a teleported popup inside an x-data element, and the layout has none around this one. */
    public function test_shared_error_popup_is_inside_an_alpine_element(): void
    {
        $html = Blade::render('<x-modals.error-modal />');

        $this->assertMatchesRegularExpression('/<div x-data>\s*<template x-teleport="body">/', $html);
        $this->assertStringContainsString('@open-app-error.window', $html);
    }
}
