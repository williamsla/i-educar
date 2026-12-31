<?php

namespace App\Services;

use App\Models\LegacyRegistration;
use Avaliacao_Service_Boletim;
use Exception;
use Illuminate\Support\Facades\DB;

class StudentScoreService
{
    /**
     * Retorna a nota de um aluno em uma etapa, disciplina e turma específicos
     *
     * @param int $registrationId ID da matrícula
     * @param int $disciplineId ID do componente curricular/disciplina
     * @param int|string $stage Etapa/bimestre (ex: 1, 2, 3, 4 ou 'Rc' para recuperação)
     * @param int|null $schoolClassId ID da turma (opcional, mas recomendado para turmas multisseriadas)
     * @return array Retorna array com informações da nota ou null se não houver nota lançada
     * @throws Exception
     */
    public function getStudentScore(int $registrationId, int $disciplineId, $stage, ?int $schoolClassId = null): ?array
    {
        $registration = LegacyRegistration::findOrFail($registrationId);

        // Se não foi informada a turma, busca a turma ativa da matrícula
        if (!$schoolClassId) {
            $enrollment = $registration->enrollments()
                ->where('ativo', 1)
                ->orderBy('sequencial', 'desc')
                ->first();

            if (!$enrollment) {
                throw new Exception("Matrícula {$registrationId} não possui enturmação ativa.");
            }

            $schoolClassId = $enrollment->ref_cod_turma;
        }

        // Prepara os parâmetros para o serviço de boletim
        $params = [
            'matricula' => $registrationId,
            'usuario' => auth()->id() ?? 1,
            'componenteCurricularId' => $disciplineId,
            'turmaId' => $schoolClassId,
        ];

        // Instancia o serviço de boletim
        $boletimService = new Avaliacao_Service_Boletim($params);

        // Normaliza a etapa para garantir comparação correta (pode ser string "1" ou int 1)
        $stageNormalized = is_numeric($stage) ? (int) $stage : $stage;

        // Recupera a nota do componente na etapa especificada
        $notaComponente = $boletimService->getNotaComponente($disciplineId, $stageNormalized);

        if (!$notaComponente) {
            return null;
        }

        // Verifica se a etapa da nota corresponde à etapa solicitada
        $notaEtapa = $notaComponente->etapa;
        if ((string) $notaEtapa !== (string) $stageNormalized) {
            return null;
        }

        // Retorna os dados formatados - apenas a nota da etapa específica
        return [
            'registration_id' => $registrationId,
            'discipline_id' => $disciplineId,
            'stage' => (string) $stageNormalized,
            'school_class_id' => $schoolClassId,
            'score' => $notaComponente->nota ? str_replace(',', '.', urldecode($notaComponente->nota)) : null,
            'original_score' => $notaComponente->notaOriginal ? str_replace(',', '.', urldecode($notaComponente->notaOriginal)) : null,
            'recovery_parallel_score' => $notaComponente->notaRecuperacaoParalela ? str_replace(',', '.', urldecode($notaComponente->notaRecuperacaoParalela)) : null,
            'recovery_specific_score' => $notaComponente->notaRecuperacaoEspecifica ? str_replace(',', '.', urldecode($notaComponente->notaRecuperacaoEspecifica)) : null,
        ];
    }

    /**
     * Retorna todas as notas de um aluno em uma disciplina para todas as etapas
     *
     * @param int $registrationId ID da matrícula
     * @param int $disciplineId ID do componente curricular/disciplina
     * @param int|null $schoolClassId ID da turma (opcional)
     * @return array Array com as notas de todas as etapas
     * @throws Exception
     */
    public function getStudentScoresByDiscipline(int $registrationId, int $disciplineId, ?int $schoolClassId = null): array
    {
        $notasComponentes = $this->boletimScores($registrationId, $schoolClassId, $disciplineId);

        if (!isset($notasComponentes[$disciplineId])) {
            return [];
        }

        return $this->formatStageScores($notasComponentes[$disciplineId]);
    }

    /**
     * Todas as disciplinas da matrícula, com as notas de cada etapa.
     * O boletim já carrega os componentes juntos; o relatório deixa de
     * repetir essa carga uma vez por disciplina.
     *
     * @return array<int, array{discipline_id: int, stages: array}>
     * @throws Exception
     */
    public function getStudentScoresByRegistration(int $registrationId, ?int $schoolClassId = null): array
    {
        $notasComponentes = $this->boletimScores($registrationId, $schoolClassId);
        $scores = [];

        foreach ($notasComponentes as $disciplineId => $notas) {
            $scores[] = [
                'discipline_id' => (int) $disciplineId,
                'stages' => $this->formatStageScores($notas),
            ];
        }

        return $scores;
    }

    /**
     * @return array<int, array>
     * @throws Exception
     */
    private function boletimScores(int $registrationId, ?int $schoolClassId, ?int $disciplineId = null): array
    {
        $registration = LegacyRegistration::findOrFail($registrationId);

        if (!$schoolClassId) {
            $enrollment = $registration->enrollments()
                ->where('ativo', 1)
                ->orderBy('sequencial', 'desc')
                ->first();

            if (!$enrollment) {
                throw new Exception("Matrícula {$registrationId} não possui enturmação ativa.");
            }

            $schoolClassId = $enrollment->ref_cod_turma;
        }

        $params = [
            'matricula' => $registrationId,
            'usuario' => auth()->id() ?? 1,
            'turmaId' => $schoolClassId,
        ];

        if ($disciplineId) {
            $params['componenteCurricularId'] = $disciplineId;
        }

        $boletimService = new Avaliacao_Service_Boletim($params);
        $notasComponentes = $boletimService->getNotasComponentes();

        return is_array($notasComponentes) ? $notasComponentes : [];
    }

    /**
     * @param array $notas
     * @return array<int, array>
     */
    private function formatStageScores($notas): array
    {
        $formatted = [];

        foreach ($notas as $nota) {
            $formatted[] = [
                'stage' => $nota->etapa,
                'score' => $nota->nota ? str_replace(',', '.', urldecode($nota->nota)) : null,
                'original_score' => $nota->notaOriginal ? str_replace(',', '.', urldecode($nota->notaOriginal)) : null,
                'recovery_parallel_score' => $nota->notaRecuperacaoParalela ? str_replace(',', '.', urldecode($nota->notaRecuperacaoParalela)) : null,
                'recovery_specific_score' => $nota->notaRecuperacaoEspecifica ? str_replace(',', '.', urldecode($nota->notaRecuperacaoEspecifica)) : null,
            ];
        }

        return $formatted;
    }

    /**
     * Situação do aluno na disciplina, na matrícula desta escola e turma.
     * Transferência, remanejamento, abandono, reclassificação e falecimento
     * são os da matrícula. Nos demais casos vale a situação do componente.
     *
     * @return array<int, array{registration_id: int, situation: string}>
     */
    public function getDisciplineSituations(int $schoolClassId, int $disciplineId): array
    {
        $rows = DB::select(
            <<<'SQL'
                SELECT DISTINCT ON (matricula.cod_matricula)
                    matricula.cod_matricula AS registration_id,
                    CASE
                        WHEN matricula_turma.remanejado
                            OR matricula_turma.transferido
                            OR matricula_turma.reclassificado
                            OR matricula_turma.abandono
                            OR matricula_turma.falecido
                            OR matricula.aprovado IN (4, 5, 6, 15)
                            THEN view_situacao.texto_situacao
                        WHEN COALESCE(relatorio.get_situacao_componente(nota_componente_curricular_media.situacao), '') = ''
                            THEN view_situacao.texto_situacao
                        ELSE relatorio.get_situacao_componente(nota_componente_curricular_media.situacao)
                    END AS situation
                FROM pmieducar.matricula
                INNER JOIN pmieducar.matricula_turma
                    ON matricula_turma.ref_cod_matricula = matricula.cod_matricula
                INNER JOIN relatorio.view_situacao
                    ON view_situacao.cod_matricula = matricula.cod_matricula
                   AND view_situacao.cod_turma = matricula_turma.ref_cod_turma
                   AND view_situacao.sequencial = matricula_turma.sequencial
                LEFT JOIN modules.nota_aluno
                    ON nota_aluno.matricula_id = matricula.cod_matricula
                LEFT JOIN modules.nota_componente_curricular_media
                    ON nota_componente_curricular_media.nota_aluno_id = nota_aluno.id
                   AND nota_componente_curricular_media.componente_curricular_id = ?
                WHERE matricula_turma.ref_cod_turma = ?
                  AND matricula.ativo = 1
                ORDER BY matricula.cod_matricula, matricula_turma.sequencial DESC
            SQL,
            [$disciplineId, $schoolClassId]
        );

        return array_map(static function ($row) {
            return [
                'registration_id' => (int) $row->registration_id,
                'situation' => $row->situation !== null ? (string) $row->situation : '',
            ];
        }, $rows);
    }
}

