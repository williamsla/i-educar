<?php

namespace Tests\Unit\Model\Builder;

use App\Models\Builders\LegacyBuilder;
use App\Models\LegacySchool;
use Database\Factories\LegacyInstitutionFactory;
use Database\Factories\LegacySchoolFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Tests\TestCase;

class LegacyBuilderTest extends TestCase
{
    use DatabaseTransactions;

    private LegacyBuilder $builder;

    private LegacySchool $school;

    private LegacySchool $schoolNotInstitution;

    protected function setUp(): void
    {
        parent::setUp();

        // escola 1 para ser excluído dos filtros
        $this->schoolNotInstitution = LegacySchoolFactory::new()->create();

        // instituição 1 para ser adicionado nos filtros
        $institution = LegacyInstitutionFactory::new()->create();

        // escola 2 para ser adicionado nos filtros
        $this->school = LegacySchoolFactory::new()->create([
            'ref_cod_instituicao' => $institution->id,
        ]);

        // builder para teste
        $this->builder = $this->school->query();
    }

    public function test_builder_return_with_alias_x_expect_resource(): void
    {
        $filtered = $this->builder->filter(['institution' => $this->school->ref_cod_instituicao])->setExcept(['ref_idpes'])->resource(['id', 'id as value'], ['name', 'name as label']);

        $expect = new Collection([
            [
                'id' => $this->school->id, // teste query sem alias
                'value' => $this->school->id, // teste query com alias
                'name' => $this->school->name, // teste adicional sem alias
                'label' => $this->school->name, // teste adicional com alias
            ],
        ]);

        $this->assertJsonStringEqualsJsonString($expect->toJson(), $filtered->toJson());
    }

    public function test_builder_return_expect_empty_resource(): void
    {
        $filtered = $this->builder->filter(['institution' => 0])->setExcept(['ref_idpes'])->resource(['id'], ['name']);

        $this->assertCount(0, $filtered);
    }

    public function test_builder_select_array()
    {
        $school = $this->builder->select(['sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao'])->where('cod_escola', $this->school->id)->first();

        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_builder_select_string()
    {
        $school = $this->builder->select('sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao')->where('cod_escola', $this->school->id)->first();

        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_builder_get_array()
    {
        $school = $this->builder->where('cod_escola', $this->school->id)->get(['sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao']);

        $school = $school->first();
        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_builder_get_string()
    {
        $school = $this->builder->where('cod_escola', $this->school->id)->get('sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao');

        $school = $school->first();
        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_builder_first_array()
    {
        $school = $this->builder->where('cod_escola', $this->school->id)->first(['sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao']);

        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_builder_first_string()
    {
        $school = $this->builder->where('cod_escola', $this->school->id)->first('sigla', 'orgao_vinculado_escola', 'esfera_administrativa', 'unidade_vinculada_outra_instituicao');

        $this->assertArrayHasKey('sigla', $school->toArray());
        $this->assertArrayHasKey('orgao_vinculado_escola', $school->toArray());
        $this->assertArrayHasKey('esfera_administrativa', $school->toArray());
        $this->assertArrayHasKey('unidade_vinculada_outra_instituicao', $school->toArray());
    }

    public function test_filter_keeps_filters_declared_on_the_builder(): void
    {
        $builder = $this->school->query()->filter([
            'institution' => $this->school->ref_cod_instituicao,
        ]);

        $this->assertNotSame($this->school->query()->toSql(), $builder->toSql());
        $this->assertContains($this->school->ref_cod_instituicao, $builder->getBindings());
    }

    public function test_filter_keeps_safe_base_filters(): void
    {
        $sql = $this->school->query()->filter(['limit' => 2])->toSql();

        $this->assertStringContainsString('limit', strtolower($sql));
    }

    public function test_filter_rejects_query_builder_methods(): void
    {
        $expected = $this->school->query()->toSql();
        $attacks = [
            ['raw' => 'not_sql'],
            ['RAW' => 'not_sql'],
            ['Raw' => 'not_sql'],
            ['raw' => ['not_sql', []]],
            ['in' => ['cod_escola', [1]]],
            ['column' => ['cod_escola', 'cod_escola']],
            ['not' => ['cod_escola', 1]],
            ['filter' => 'raw,not_sql'],
            ['whereRaw' => 'not_sql'],
        ];

        foreach ($attacks as $attack) {
            $builder = $this->school->query()->filter($attack);

            $this->assertSame($expected, $builder->toSql(), 'Filtro indevido alterou a query: ' . json_encode($attack));
            $this->assertStringNotContainsString('not_sql', $builder->toSql());
        }
    }
}
