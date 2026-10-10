<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_public_home_redirects_to_the_secure_landlord_login(): void
    {
        $this->get('/')->assertRedirect(route('landlord.login'));
    }
}
