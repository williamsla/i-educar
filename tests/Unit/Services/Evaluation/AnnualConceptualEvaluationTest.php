<?php

namespace Tests\Unit\Services\Evaluation;

use App\Services\Evaluation\AnnualConceptualEvaluation;
use Tests\TestCase;

class AnnualConceptualEvaluationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AnnualConceptualEvaluation::reset();
        config(['app.annual_concept' => false]);
        config(['database.connections.idiario.host' => null]);
        config(['database.connections.idiario.database' => null]);
        config(['database.connections.idiario.username' => null]);
        config(['database.connections.idiario.url' => null]);
    }

    protected function tearDown(): void
    {
        AnnualConceptualEvaluation::reset();
        parent::tearDown();
    }

    public function test_disabled_by_default(): void
    {
        $this->assertFalse(AnnualConceptualEvaluation::enabled());
    }

    public function test_enabled_when_annual_concept_env_is_one(): void
    {
        config(['app.annual_concept' => '1']);

        $this->assertTrue(AnnualConceptualEvaluation::enabled());
    }

    public function test_enabled_when_annual_concept_env_is_true(): void
    {
        config(['app.annual_concept' => 'true']);

        $this->assertTrue(AnnualConceptualEvaluation::enabled());
    }
}
