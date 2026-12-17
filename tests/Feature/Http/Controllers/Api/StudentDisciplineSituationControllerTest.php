<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Services\StudentScoreService;
use Tests\TestCase;

class StudentDisciplineSituationControllerTest extends TestCase
{
    public function test_recusa_chave_invalida(): void
    {
        config()->set('legacy.apis.access_key', 'chave');
        config()->set('legacy.apis.secret_key', 'segredo');

        $this->getJson('/api/student-discipline-situations?school_class_id=10&discipline_id=3')
            ->assertUnauthorized();
    }

    public function test_retorna_as_situacoes_da_disciplina(): void
    {
        config()->set('legacy.apis.access_key', 'chave');
        config()->set('legacy.apis.secret_key', 'segredo');

        $this->mock(StudentScoreService::class, function ($mock) {
            $mock->shouldReceive('getDisciplineSituations')
                ->once()
                ->with(10, 3)
                ->andReturn([
                    ['registration_id' => 99, 'situation' => 'Em exame'],
                ]);
        });

        $this->getJson('/api/student-discipline-situations?access_key=chave&secret_key=segredo&school_class_id=10&discipline_id=3')
            ->assertOk()
            ->assertJsonPath('data.0.situation', 'Em exame')
            ->assertJsonPath('data.0.registration_id', 99);
    }
}
