<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\LivewireV2Testing;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Asserções do Livewire 2 (assertDispatchedBrowserEvent...) sobre o Livewire 3. Sai na Fase 4.
        LivewireV2Testing::register();
    }
}
