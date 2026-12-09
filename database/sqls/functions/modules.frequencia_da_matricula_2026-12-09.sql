CREATE OR REPLACE FUNCTION modules.frequencia_da_matricula(p_matricula_id integer)
    RETURNS double precision
    LANGUAGE plpgsql
AS $function$
DECLARE
    v_regra_falta integer;
    v_falta_aluno_id  integer;
    v_qtd_dias_letivos_serie NUMERIC;
    v_total_faltas integer;
    v_carga_horaria numeric;
    v_total_hora_falta FLOAT;
BEGIN
    /*
        v_regra_falta:
        1- Global
        2- Por componente
    */
    v_regra_falta:= (
        SELECT regra_avaliacao.tipo_presenca
        FROM pmieducar.matricula
                 INNER JOIN pmieducar.serie
                            ON serie.cod_serie = matricula.ref_ref_cod_serie
                 INNER JOIN modules.regra_avaliacao_serie_ano rasa
                            ON serie.cod_serie = rasa.serie_id
                                AND rasa.ano_letivo = matricula.ano
                 INNER JOIN modules.regra_avaliacao
                            ON regra_avaliacao.id = rasa.regra_avaliacao_id
        WHERE matricula.cod_matricula = p_matricula_id
    );
    v_falta_aluno_id := (
        SELECT id
        FROM modules.falta_aluno
        WHERE matricula_id = p_matricula_id
        ORDER BY id DESC
        LIMIT 1
    );
    IF (v_regra_falta = 1) THEN
        v_qtd_dias_letivos_serie := (
            SELECT s.dias_letivos
            FROM pmieducar.serie s
                     INNER JOIN pmieducar.matricula m
                                ON (m.ref_ref_cod_serie = s.cod_serie)
            WHERE m.cod_matricula = p_matricula_id
        );
        v_total_faltas := (
            SELECT SUM(quantidade)
            FROM modules.falta_geral
            WHERE falta_aluno_id = v_falta_aluno_id
        );

        RETURN TRUNC((((v_qtd_dias_letivos_serie - v_total_faltas) * 100 ) / v_qtd_dias_letivos_serie )::numeric,1);
    ELSE
        /*
            A carga da série é única para todas as escolas. A frequência usa a
            soma das disciplinas da escola e da turma desta matrícula.
            Precedência da carga, a mesma do boletim:
            turma, escola/série/ano, padrão da série.
            Disciplina dispensada ou de ficha fica de fora das horas e das faltas.
        */
        SELECT
            COALESCE(SUM(componentes.carga_horaria), 0),
            COALESCE(SUM(
                COALESCE(faltas.quantidade, 0)::float
                * (modules.hora_falta_por_componente(p_matricula_id, componentes.id)::float * 100)
            ), 0)
        INTO v_carga_horaria, v_total_hora_falta
        FROM (
            SELECT
                cc.id,
                COALESCE(cct.carga_horaria, esd.carga_horaria, ccae.carga_horaria) AS carga_horaria
            FROM pmieducar.matricula m
            JOIN LATERAL (
                SELECT mt.ref_cod_turma AS turma_id
                FROM pmieducar.matricula_turma mt
                WHERE mt.ref_cod_matricula = m.cod_matricula
                ORDER BY mt.ativo DESC, mt.sequencial DESC
                LIMIT 1
            ) turma_aluno ON true
            JOIN pmieducar.escola_serie_disciplina esd
                ON esd.ref_ref_cod_escola = m.ref_ref_cod_escola
                AND esd.ref_ref_cod_serie = m.ref_ref_cod_serie
                AND esd.ativo = 1
                AND (
                    esd.anos_letivos = '{}'::smallint[]
                    OR m.ano = ANY (esd.anos_letivos)
                )
            JOIN modules.componente_curricular cc
                ON cc.id = esd.ref_cod_disciplina
            JOIN modules.area_conhecimento ac
                ON ac.id = cc.area_conhecimento_id
                AND ac.nome NOT LIKE '%Ficha%'
                AND ac.componente_vinculo_id IS NULL
            LEFT JOIN modules.componente_curricular_ano_escolar ccae
                ON ccae.ano_escolar_id = m.ref_ref_cod_serie
                AND ccae.componente_curricular_id = cc.id
            LEFT JOIN modules.componente_curricular_turma cct
                ON cct.turma_id = turma_aluno.turma_id
                AND cct.componente_curricular_id = cc.id
                AND cct.ano_escolar_id = m.ref_ref_cod_serie
                AND cct.escola_id = m.ref_ref_cod_escola
            WHERE m.cod_matricula = p_matricula_id
                AND COALESCE(cct.carga_horaria, esd.carga_horaria, ccae.carga_horaria) > 0
                AND NOT EXISTS (
                    SELECT 1
                    FROM pmieducar.dispensa_disciplina dispensa
                    WHERE dispensa.ref_cod_matricula = m.cod_matricula
                        AND dispensa.ref_cod_disciplina = cc.id
                        AND dispensa.ativo = 1
                )
                AND (
                    NOT EXISTS (
                        SELECT 1
                        FROM modules.componente_curricular_turma cct_turma
                        WHERE cct_turma.turma_id = turma_aluno.turma_id
                    )
                    OR cct.componente_curricular_id IS NOT NULL
                )
        ) componentes
        LEFT JOIN (
            SELECT
                fcc.componente_curricular_id,
                SUM(fcc.quantidade) AS quantidade
            FROM modules.falta_componente_curricular fcc
            WHERE fcc.falta_aluno_id = v_falta_aluno_id
            GROUP BY fcc.componente_curricular_id
        ) faltas ON faltas.componente_curricular_id = componentes.id;

        IF v_carga_horaria IS NULL OR v_carga_horaria <= 0 THEN
            v_carga_horaria := (
                SELECT s.carga_horaria
                FROM pmieducar.serie s
                         INNER JOIN pmieducar.matricula m
                                    ON (m.ref_ref_cod_serie = s.cod_serie)
                WHERE m.cod_matricula = p_matricula_id
            );
            v_total_hora_falta := (
                SELECT COALESCE(SUM(sub_totais.totais), 0)
                FROM (
                    SELECT
                        SUM(fcc.quantidade) * (modules.hora_falta_por_componente(p_matricula_id, fcc.componente_curricular_id)::float * 100)::float AS totais
                    FROM modules.falta_componente_curricular fcc
                    WHERE fcc.falta_aluno_id = v_falta_aluno_id
                    GROUP BY fcc.componente_curricular_id
                ) AS sub_totais
            );
        END IF;

        IF v_carga_horaria IS NULL OR v_carga_horaria <= 0 THEN
            RETURN NULL;
        END IF;

        RETURN TRUNC((100 - (v_total_hora_falta / v_carga_horaria::float))::numeric, 1);
    END IF;
END;
$function$;
