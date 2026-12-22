<?php

namespace Tests\Feature;

use Tests\TestCase;

class DebugRoutesTest extends TestCase
{
    public function testTestRouteIsNotAccessible(): void
    {
        $this->get('/test')->assertNotFound();
    }

    public function testTest2RouteIsNotAccessible(): void
    {
        $this->get('/test2')->assertNotFound();
    }
}
