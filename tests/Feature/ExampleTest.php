<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    public function test_the_public_homepage_renders_from_seeded_school_records(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Demo School')
            ->assertSee('Excellence in Education')
            ->assertSee('Building future leaders through knowledge, science and technology.');
    }
}
