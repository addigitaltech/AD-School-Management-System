<?php

namespace Tests\Feature;

use Tests\TestCase;

class SchoolPreflightTest extends TestCase
{
    public function test_production_with_debug_enabled_is_refused(): void
    {
        config(['app.env' => 'production', 'app.debug' => true, 'app.key' => 'base64:K1/7jk88xyfkY47JDAo+GE74WchQ8S9LpWlkslx9m8o=']);

        $this->artisan('school:preflight')->assertExitCode(1);
    }

    public function test_production_with_a_missing_key_is_refused(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'app.key' => '']);

        $this->artisan('school:preflight')->assertExitCode(1);
    }

    public function test_safe_production_settings_start_even_with_warnings(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'app.key' => 'base64:K1/7jk88xyfkY47JDAo+GE74WchQ8S9LpWlkslx9m8o=']);

        $this->artisan('school:preflight')->assertExitCode(0);
    }

    public function test_testing_environment_never_blocks(): void
    {
        config(['app.env' => 'testing', 'app.debug' => true]);

        $this->artisan('school:preflight')->assertExitCode(0);
    }
}
