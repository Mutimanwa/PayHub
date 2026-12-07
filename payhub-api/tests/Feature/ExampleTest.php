<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->getJson('/')
            ->assertStatus(200)
            ->assertJsonPath('version', 'v1');
    }

    public function test_health_endpoint_is_up(): void
    {
        $this->get('/up')->assertStatus(200);
    }
}
