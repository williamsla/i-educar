<?php

namespace Tests\Feature\Security;

use App\Models\Country;
use App\Models\Exporter\Export;
use App\Models\Exporter\Student;
use Database\Factories\CountryFactory;
use Database\Factories\LegacyUserFactory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

class ApiInjectionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_routes_that_change_data_require_authentication(): void
    {
        $this->postJson('/api/students/1/rotate-picture', ['url' => 'http://169.254.169.254/'])->assertUnauthorized();
        $this->deleteJson('/api/employee-withdrawal/1')->assertUnauthorized();
        $this->getJson('/api/school-class/calendars')->assertUnauthorized();
        $this->getJson('/api/school-class/stages/1')->assertUnauthorized();
    }

    public function test_include_only_accepts_relations(): void
    {
        $this->actingAs(LegacyUserFactory::new()->admin()->create());
        CountryFactory::new()->create();
        $count = Country::query()->count();

        $this->getJson('/api/country?include=truncate')->assertStatus(422);
        $this->getJson('/api/country?include=delete')->assertStatus(422);

        $this->assertSame($count, Country::query()->count());
    }

    public function test_order_and_columns_reject_sql(): void
    {
        $this->actingAs(LegacyUserFactory::new()->admin()->create());

        $this->getJson('/api/country?order=' . urlencode("name->x')) is not null--"))->assertStatus(422);
        $this->getJson('/api/country?order=name,' . urlencode('asc; select 1'))->assertStatus(422);
        $this->getJson('/api/country?only=' . urlencode("name->x') as y--"))->assertStatus(422);
        $this->getJson('/api/country?order=name,desc&only=id,name')->assertOk();
    }

    public function test_export_filters_only_accept_integers(): void
    {
        $export = new Export([
            'model' => Student::class,
            'fields' => ['name'],
            'filters' => [
                ['column' => 'exporter_student.status', 'operator' => '=', 'value' => '1 or 1=1; select pg_sleep(5)'],
                ['column' => 'exporter_student.school_id', 'operator' => 'in', 'value' => ['3', '4) or (1=1']],
            ],
        ]);

        $sql = $export->getExportQuery()->toSql();

        $this->assertStringNotContainsString('pg_sleep', $sql);
        $this->assertStringNotContainsString('1=1', $sql);
        $this->assertStringContainsString('exporter_student.school_id in (3)', $sql);
    }

    public function test_export_rejects_unknown_columns_and_models(): void
    {
        $export = new Export([
            'model' => Student::class,
            'fields' => ['name', "name->x') --", 'whereRaw.1'],
            'filters' => [],
        ]);

        $sql = $export->getExportQuery()->toSql();
        $this->assertStringNotContainsString("->x'", $sql);

        $this->expectException(InvalidArgumentException::class);
        (new Export(['model' => Country::class, 'fields' => ['name'], 'filters' => []]))->getExportQuery();
    }

    public function test_export_rejects_invalid_filter_column(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Export([
            'model' => Student::class,
            'fields' => ['name'],
            'filters' => [['column' => 'status = 1 or true --', 'operator' => '=', 'value' => 1]],
        ]))->getExportQuery();
    }
}
