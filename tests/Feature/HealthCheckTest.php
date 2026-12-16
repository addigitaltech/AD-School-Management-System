<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_ok_and_exposes_nothing_else(): void
    {
        $this->getJson('/_health')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_health_endpoint_is_not_swallowed_by_the_cms_catch_all_route(): void
    {
        $response = $this->get('/_health');

        $response->assertOk();
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }
}
