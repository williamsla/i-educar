<?php

class MatriculaController extends ApiCoreController
{
    protected function canGetMatriculas()
    {
        if (!$this->validatesPresenceOf('ano')) {
            return false;
        }

        $turmaId = $this->getRequest()->turma_id;
        $cursoId = $this->getRequest()->curso_id;

        if (empty($turmaId) && empty($cursoId)) {
            $this->messenger->append('Informe o curso ou a turma para listar os alunos.', 'error');

            return false;
        }

        if (!empty($turmaId)) {
            return $this->validatesExistenceOf('turma', $turmaId);
        }

        return true;
    }

    protected function getMatriculas()
    {
        if ($this->canGetMatriculas()) {
            $matriculas = new clsPmieducarMatricula;
            $matriculas->setOrderby('sequencial_fechamento , translate(nome,\''. 'åáàãâäéèêëíìîïóòõôöúùüûçÿýñÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ'.'\', \''. 'aaaaaaeeeeiiiiooooouuuucyynAAAAAAEEEEIIIIOOOOOUUUUCYN'.'\') ');
            // Na turma multisseriada a série escolhida para abrir a lista
            // pode não ser a série da matrícula. A turma já delimita os alunos.
            $serieId = empty($this->getRequest()->turma_id) ? $this->getRequest()->serie_id : null;

            $matriculas = $matriculas->lista(
                null,
                null,
                $this->getRequest()->escola_id,
                $serieId,
                null,
                null,
                $this->getRequest()->aluno_id,
                null,
                null,
                null,
                null,
                null,
                $ativo = 1,
                $this->getRequest()->ano,
                null,
                $this->getRequest()->instituicao_id,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                $this->getRequest()->curso_id,
                null,
                $this->getRequest()->matricula_id,
                null,
                null,
                null,
                null,
                $this->getRequest()->turma_id,
                null,
                true
            ); // Mostra alunos em abandono/transferidos se não existir nenhuma matricula_turma ativa pra outra turma

            $options = [];

            if (is_array($matriculas)) {
                foreach ($matriculas as $matricula) {
                    $options['__' . $matricula['cod_matricula']] = mb_strtoupper($matricula['nome'], 'UTF-8');
                }
            }

            return ['options' => $options];
        }
    }

    public function Gerar()
    {
        if ($this->isRequestFor('get', 'matriculas')) {
            $this->appendResponse($this->getMatriculas());
        } else {
            $this->notImplementedOperationError();
        }
    }
}
