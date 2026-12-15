<?php

namespace Tests\Feature\Api\Resource\Country;

use Database\Factories\LegacyUserFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ResourceCountrySecurityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_country_resource_requires_authentication(): void
    {
        $this->getJson(route('api.resource.country', [
            'raw' => 'not_sql',
        ]))->assertUnauthorized();
    }

    public function test_country_resource_ignores_raw_filter_when_authenticated(): void
    {
        $this->actingAs(LegacyUserFactory::new()->admin()->create());

        $this->getJson(route('api.resource.country', [
            'raw' => 'not_sql',
        ]))->assertOk();
    }
}
