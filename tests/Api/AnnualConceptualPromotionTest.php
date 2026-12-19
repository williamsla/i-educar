<?php

namespace Tests\Api;

use App\Models\LegacyAcademicYearStage;
use App\Services\Evaluation\AnnualConceptualEvaluation;
use App_Model_MatriculaSituacao;
use Database\Factories\LegacyEvaluationRuleFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RegraAvaliacao_Model_TipoPresenca;
use RegraAvaliacao_Model_TipoProgressao;
use Tests\TestCase;

class AnnualConceptualPromotionTest extends TestCase
{
    use DatabaseTransactions;
    use DiarioApiFakeDataTestTrait;
    use DiarioApiRequestTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        AnnualConceptualEvaluation::reset();
        config(['app.annual_concept' => false]);
        config(['database.connections.idiario.host' => null]);
        config(['database.connections.idiario.database' => null]);
        config(['database.connections.idiario.url' => null]);
    }

    protected function tearDown(): void
    {
        AnnualConceptualEvaluation::reset();
        parent::tearDown();
    }

    public function test_one_stage_concept_keeps_student_studying_when_annual_conceptual_is_off()
    {
        $enrollment = $this->conceptualEnrollment();
        $this->closeLastStageWindow($enrollment->schoolClass->school_id);

        foreach ($enrollment->schoolClass->refresh()->disciplines as $discipline) {
            $this->postAbsenceForStages([1 => 1, 2 => 1, 3 => 1, 4 => 1], $discipline, $enrollment);
            $response = $this->postScore($enrollment, $discipline->id, 1, 8);
            $this->assertEquals('Cursando', $response->situacao);
        }

        $this->assertEquals(
            App_Model_MatriculaSituacao::EM_ANDAMENTO,
            $enrollment->registration->refresh()->aprovado
        );
    }

    public function test_one_stage_concept_promotes_when_municipality_uses_annual_conceptual_evaluation()
    {
        config(['app.annual_concept' => '1']);
        AnnualConceptualEvaluation::reset();

        $enrollment = $this->conceptualEnrollment();
        $this->closeLastStageWindow($enrollment->schoolClass->school_id);

        foreach ($enrollment->schoolClass->refresh()->disciplines as $discipline) {
            $this->postAbsenceForStages([1 => 1, 2 => 1, 3 => 1, 4 => 1], $discipline, $enrollment);
            $response = $this->postScore($enrollment, $discipline->id, 1, 8);
        }

        $this->assertEquals('Aprovado', $response->situacao);
        $this->assertEquals(
            App_Model_MatriculaSituacao::APROVADO,
            $enrollment->registration->refresh()->aprovado
        );
    }

    public function test_annual_conceptual_still_requires_attendance_on_every_stage()
    {
        config(['app.annual_concept' => '1']);
        AnnualConceptualEvaluation::reset();

        $enrollment = $this->conceptualEnrollment();
        $this->closeLastStageWindow($enrollment->schoolClass->school_id);

        foreach ($enrollment->schoolClass->refresh()->disciplines as $discipline) {
            $this->postAbsence($enrollment, $discipline->id, 1, 1);
            $response = $this->postScore($enrollment, $discipline->id, 1, 8);
            $this->assertEquals('Cursando', $response->situacao);
        }

        $this->assertEquals(
            App_Model_MatriculaSituacao::EM_ANDAMENTO,
            $enrollment->registration->refresh()->aprovado
        );
    }

    public function test_annual_conceptual_reproves_by_absence_when_frequency_is_below_minimum()
    {
        config(['app.annual_concept' => '1']);
        AnnualConceptualEvaluation::reset();

        $enrollment = $this->conceptualEnrollment([
            'tipo_progressao' => RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA,
        ]);

        $discipline = $enrollment->schoolClass->refresh()->disciplines->first();
        $this->postScore($enrollment, $discipline->id, 1, 8);
        $response = $this->postAbsence($enrollment, $discipline->id, 1, 400);

        $this->assertEquals('Reprovado por faltas', $response->situacao);
        $this->assertEquals(
            App_Model_MatriculaSituacao::REPROVADO_POR_FALTAS,
            $enrollment->registration->refresh()->aprovado
        );
    }

    private function conceptualEnrollment(array $rule = [])
    {
        $evaluationRule = LegacyEvaluationRuleFactory::new()->progressaoContinuadaNotaConceitual()->create(array_merge([
            'tipo_presenca' => RegraAvaliacao_Model_TipoPresenca::POR_COMPONENTE,
            'porcentagem_presenca' => 75,
        ], $rule));

        $enrollment = $this->getCommonFakeData($evaluationRule);
        $this->createStages($enrollment->schoolClass->school, 4);
        $this->createDisciplines($enrollment->schoolClass, 2);

        return $enrollment->refresh();
    }

    private function closeLastStageWindow(int $schoolId): void
    {
        LegacyAcademicYearStage::query()
            ->where('ref_ref_cod_escola', $schoolId)
            ->where('sequencial', 4)
            ->update([
                'data_inicio' => now()->subDays(40),
                'data_fim' => now()->subDay(),
            ]);
    }

    private function postAbsenceForStages(array $absences, $discipline, $enrollment): void
    {
        foreach ($absences as $stage => $absence) {
            $this->postAbsence($enrollment, $discipline->id, $stage, $absence);
        }
    }
}
