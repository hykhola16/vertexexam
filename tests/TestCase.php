<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep automated tests isolated from any live Scout engine.
        config()->set('scout.driver', null);
        config()->set('app.url', 'http://localhost');
        URL::forceRootUrl('http://localhost');
    }
}
