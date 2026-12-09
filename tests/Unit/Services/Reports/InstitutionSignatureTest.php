<?php

namespace Tests\Unit\Services\Reports;

use App\Services\Reports\InstitutionSignature;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstitutionSignatureTest extends TestCase
{
    public function test_report_path_fica_vazio_sem_anexo(): void
    {
        config(['filesystems.default' => 'local']);
        Storage::fake('local');

        $this->assertSame('', (new InstitutionSignature)->reportPath(null));
        $this->assertSame('', (new InstitutionSignature)->reportPath(''));
        $this->assertSame('', (new InstitutionSignature)->reportPath('ieducar/assinaturas/instituicao-1.png'));
    }

    public function test_report_path_aponta_para_o_arquivo_do_municipio(): void
    {
        config([
            'filesystems.default' => 'local',
            'legacy.app.database.dbname' => 'cidade_teste',
        ]);
        Storage::fake('local');

        $service = new InstitutionSignature;
        $stored = $service->store(7, [
            'name' => 'secretario.png',
            'tmp_name' => $this->temporaryPng(),
        ]);

        $path = $service->reportPath($stored);

        $this->assertNotSame('', $path);
        $this->assertFileExists($path);
        $this->assertStringEndsWith('instituicao-7.png', $path);
    }

    private function temporaryPng(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'assinatura');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return $path;
    }
}
