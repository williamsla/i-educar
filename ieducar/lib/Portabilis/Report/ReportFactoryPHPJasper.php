<?php

use Illuminate\Support\Facades\Log;
use JasperPHP\JasperPHP;

class Portabilis_Report_ReportFactoryPHPJasper extends Portabilis_Report_ReportFactory
{
    /**
     * Define as configurações dos relatórios.
     *
     * @param object $config
     * @return void
     */
    public function setSettings($config)
    {
        $this->settings['db'] = $config->app->database;
        $this->settings['logo_file_name'] = $config->report->logo_file_name;
    }

    /**
     * Retorna o diretório dos relatórios.
     *
     * @return string
     */
    public function getReportsPath()
    {
        return config('legacy.report.source_path');
    }

    /**
     * Diretório passado ao JasperPHP como resource path (-r do JasperStarter).
     * O padrão da lib (subir ../../../../.. a partir do vendor) não aponta para ReportSources;
     * sem -r correto, subrelatórios e recursos costumam falhar com "reportResource not found".
     */
    private function jasperResourceDirectory(string $reportsPath): string
    {
        $trimmed = rtrim($reportsPath, DIRECTORY_SEPARATOR . '/');
        $resolved = realpath($trimmed);

        if ($resolved !== false && is_dir($resolved)) {
            return $resolved . DIRECTORY_SEPARATOR;
        }

        if (is_dir($trimmed)) {
            return $trimmed . DIRECTORY_SEPARATOR;
        }

        throw new Exception("Diretório de fontes de relatório inválido ou inacessível: {$reportsPath}");
    }

    /**
     * Retorna o arquivo da logo utilizada nos relatórios.
     *
     * @return string
     *
     * @throws CoreExt_Exception
     * @throws Exception
     */
    public function logoPath()
    {
        $logo = $this->settings['logo_file_name'];

        if (!$logo) {
            throw new Exception('No report.logo_file_name defined in configurations!');
        }

        if (filter_var($logo, FILTER_VALIDATE_URL)) {
            $tmpFile = sys_get_temp_dir() . '/logo_' . hash('sha256', $logo) . '.png';

            if (!file_exists($tmpFile)) {
                $imageData = file_get_contents($logo);
                if ($imageData === false) {
                    throw new Exception("Erro ao baixar logo da URL: $logo");
                }
                file_put_contents($tmpFile, $imageData);
            }

            $resolvedTmp = realpath($tmpFile);

            return $resolvedTmp !== false ? $resolvedTmp : $tmpFile;
        }

        $rootPath = dirname(dirname(dirname(dirname(__FILE__))));
        $filePath = $rootPath . "/modules/Reports/ReportLogos/{$logo}";

        if (!file_exists($filePath)) {
            throw new CoreExt_Exception("Report logo '{$this->settings['logo_file_name']}' not found in path '$filePath'");
        }

        $resolved = realpath($filePath);

        return $resolved !== false ? $resolved : $filePath;
    }

    /**
     * O cabeçalho Jasper (ex.: header-landscape) usa $P{logo}; se o ficheiro não existir ou não for legível,
     * o motor costuma devolver apenas "reportResource not found" no .jasper do cabeçalho.
     */
    private function assertReadableLogoParameter(Portabilis_Report_ReportCore $report): void
    {
        if (! isset($report->args['logo']) || ! is_string($report->args['logo']) || $report->args['logo'] === '') {
            return;
        }

        $logo = $report->args['logo'];

        if (! is_file($logo) || ! is_readable($logo)) {
            throw new Exception(
                'O ficheiro da logo do relatório não existe ou não pode ser lido pelo processo Jasper (parâmetro logo). Caminho: '
                . $logo
            );
        }
    }

    /**
     * Renderiza o relatório.
     *
     * @param Portabilis_Report_ReportCore $report
     * @param array                        $options
     * @return void
     *
     * @throws Exception
     */
    public function dumps($report, $options = [])
    {
        $options = self::mergeOptions($options, [
            'add_logo_arg' => true,
        ]);

        if ($options['add_logo_arg']) {
            $report->addArg('logo', $this->logoPath());
        }

        // PDF, JSON e saida .pdf em /tmp. Compilacao .jrxml -> .jasper: preferir ReportSources quando gravavel,
        // porque compilar o relatorio principal em /tmp quebra subrelatorios (ex.: header-landscape) com JSON.
        $tmp = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR);
        $dataFile = $tmp . DIRECTORY_SEPARATOR . 'ieducar_jasper_data_' . uniqid('', true);
        $outputFile = $tmp . DIRECTORY_SEPARATOR . 'ieducar_jasper_out_' . uniqid('', true);

        $reportsPath = $this->getReportsPath();
        $resourceDir = $this->jasperResourceDirectory($reportsPath);
        $report->args['SUBREPORT_DIR'] = $resourceDir;

        $baseName = $resourceDir . $report->templateName();
        $jasperFile = $baseName . '.jasper';
        $jrxmlFile = $baseName . '.jrxml';
        $tempCompiledJasper = null;

        foreach ($report->args as $key => $value) {
            if (is_bool($value)) {
                $report->args[$key] = ($value ? 'true' : 'false');
            }
        }

        $builder = new JasperPHP($resourceDir);

        // Compila quando o .jasper não existe ou o .jrxml (ex.: overlay do cdn-config) é mais novo.
        // Um .jasper antigo sem o parâmetro assinatura faz o JasperStarter falhar.

        $jrxmlIsNewer = file_exists($jrxmlFile)
            && file_exists($jasperFile)
            && filemtime($jrxmlFile) > filemtime($jasperFile);

        if (file_exists($jasperFile) === false || $jrxmlIsNewer) {
            if (file_exists($jrxmlFile)) {
                // redirect_output=true para stderr do Java ir para o mesmo pipe que o exec() captura
                if (is_writable($resourceDir)) {
                    $builder->compile($jrxmlFile, $baseName, false, true);
                    $this->jasperExecute($builder);
                    $tempCompiledJasper = null;
                } else {
                    $compileBase = $tmp . DIRECTORY_SEPARATOR . 'ieducar_jasper_cmp_' . uniqid('', true);
                    $builder->compile($jrxmlFile, $compileBase, false, true);
                    $this->jasperExecute($builder);
                    $jasperFile = $compileBase . '.jasper';
                    $tempCompiledJasper = $jasperFile;
                }
            } elseif (file_exists($jasperFile) === false) {
                // FALLBACK PARA HTML
                return $this->renderHtmlFallback($report);
            }
        }

        $this->assertReadableLogoParameter($report);

        try {

        // Com o intuito de manter a compatibilidade até finalizar a migração
        // de todos os relatórios será utilizado o método useJson() para
        // informar qual tipo de data source será utilizado.

        if ($report->useJson()) {
            $data = $report->getJsonData();
            $data = $report->modify($data);
            $json = json_encode($data);

            file_put_contents($dataFile, $json);

            $report->addArg('source', $dataFile);

            try{
                $builder->process(
                    $jasperFile,
                    $outputFile,
                    ['pdf'],
                    $report->args,
                    [
                        'driver' => 'json',
                        'json_query' => $report->getJsonQuery(),
                        'data_file' => $dataFile,
                    ],
                    false // Não executar em background garante que o erro será retornado
                );
                $this->jasperExecute($builder);

                unlink($dataFile);
            } catch (Exception $e) {
                error_log("JSON Data: $json");
                error_log("\n JASPER File: $jasperFile");
                error_log("\n OUTPUT File: $outputFile");
                
                error_log("Erro ao gerar relatório: " . $e->getMessage());
                throw $e;
            }

            
        } else {
            $builder->process(
                $jasperFile,
                $outputFile,
                ['pdf'],
                $report->args,
                [
                    'driver' => 'postgres',
                    'username' => $this->settings['db']->username,
                    'host' => $this->settings['db']->hostname,
                    'database' => $this->settings['db']->dbname,
                    'port' => $this->settings['db']->port,
                    'password' => $this->settings['db']->password,
                ],
                false // Não executar em background garante que o erro será retornado
            );
            $this->jasperExecute($builder);
        }

        $outputFile .= '.pdf';

        $result = file_exists($outputFile)
            ? file_get_contents($outputFile)
            : null;

        $this->destroyPDF($outputFile);

        return $result;

        } finally {
            if ($tempCompiledJasper !== null && file_exists($tempCompiledJasper)) {
                @unlink($tempCompiledJasper);
            }
        }
    }

    /**
     * Replica JasperPHP::execute() mas, em falha, junta toda a saida (nao so a 1a linha)
     * e regista o comando com senha JDBC mascarada — a lib original esconde o motivo real.
     */
    private function jasperExecute(JasperPHP $builder): void
    {
        try {
            $ref = new \ReflectionClass($builder);
            $theCommand = $ref->getProperty('the_command');
            $theCommand->setAccessible(true);
            $background = $ref->getProperty('background');
            $background->setAccessible(true);
            $windows = $ref->getProperty('windows');
            $windows->setAccessible(true);

            $cmd = $theCommand->getValue($builder);
            // Sempre juntar stderr (Java/JasperStarter escrevem la). O codigo legado usava
            // compile(..., redirect_output=false), o que deixava $output vazio com exit != 0.
            if (! $windows->getValue($builder)) {
                $cmd .= ' 2>&1';
            }
            if ($background->getValue($builder) && ! $windows->getValue($builder)) {
                $cmd .= ' &';
            }

            $output = [];
            $returnVar = 0;
            exec($cmd, $output, $returnVar);

            if ($returnVar !== 0) {
                $detail = trim(implode("\n", $output));
                if ($detail === '') {
                    $detail = '(nenhuma saida capturada pelo PHP; ver php-fpm pool ou open_basedir)';
                }

                $safeDetail = $this->redactJasperCliPasswords($detail);
                $safeCmd = $this->redactJasperCliPasswords($cmd);

                try {
                    Log::error('JasperStarter falhou', [
                        'return' => $returnVar,
                        'detail' => $safeDetail,
                        'cmd' => $safeCmd,
                    ]);
                } catch (\Throwable) {
                    // LOG_CHANNEL/stack indisponivel em alguns contextos
                }
                error_log(
                    'JasperStarter falhou return=' . $returnVar
                    . ' cmd=' . $safeCmd
                    . ' detail=' . mb_substr($safeDetail, 0, 3000)
                );

                throw new Exception(
                    'JasperStarter falhou (código ' . $returnVar . '): ' . mb_substr($safeDetail, 0, 4000),
                    1
                );
            }
        } catch (\ReflectionException) {
            $builder->execute();
        }
    }

    private function redactJasperCliPasswords(string $text): string
    {
        $out = preg_replace('/(\s-p\s+)(\S+)/', '$1***', $text);

        return is_string($out) ? $out : $text;
    }

    protected function renderHtmlFallback($report)
    {
        $htmlData = $report->getHtmlData();
        
        $data = [];

        // padrão antigo dos relatórios
        if (isset($htmlData['main'])) {
            $data = $htmlData['main'];
        }

        // // mantém compatibilidade
        // $data = array_merge($htmlData, $data);

        return view(
            $report->templateName(),
            $data
        )->render();
    }


    /**
     * Deleta o PDF gerado.
     *
     * @param string $file
     * @return void
     */
    public function destroyPDF($file)
    {
        if (file_exists($file)) {
            unlink($file);
        }
    }
}
