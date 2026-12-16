<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les tests ne doivent pas polluer le vrai journal de sécurité.
        config(['logging.channels.security' => config('logging.channels.null')]);
    }
}
