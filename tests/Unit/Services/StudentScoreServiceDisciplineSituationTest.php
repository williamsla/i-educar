<?php

namespace Tests\Unit\Services;

use App\Services\StudentScoreService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentScoreServiceDisciplineSituationTest extends TestCase
{
    public function test_mapeia_a_situacao_retornada_pela_consulta(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->andReturn([
                (object) ['registration_id' => '99', 'situation' => 'Aprovado'],
                (object) ['registration_id' => 100, 'situation' => null],
            ]);

        $result = (new StudentScoreService())->getDisciplineSituations(10, 3);

        $this->assertSame([
            ['registration_id' => 99, 'situation' => 'Aprovado'],
            ['registration_id' => 100, 'situation' => ''],
        ], $result);
    }
}
