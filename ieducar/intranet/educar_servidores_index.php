<?php

use App\Facades\Asset;
use App\Models\LegacyUser;
use App\Models\LegacyUserSchool;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

return new class
{
    public function RenderHTML()
    {
        $user = $this->getCurrentUser();
        $isAdmin = $this->isAdminUser($user);
        $schoolIds = $isAdmin ? null : $this->getSchoolsIdByUser($user);

        $anoSelecionado = isset($_GET['ano']) ? (int) $_GET['ano'] : (int) date('Y');
        $anoAtual = (int) date('Y');
        $anosDisponiveis = range($anoAtual + 1, $anoAtual - 4);

        $opcoesAno = '';
        foreach ($anosDisponiveis as $ano) {
            $sel = $ano === $anoSelecionado ? ' selected' : '';
            $opcoesAno .= '<option value="' . $ano . '"' . $sel . '>' . $ano . '</option>';
        }

        $resumo = $this->getResumo($schoolIds, $anoSelecionado);
        $podeCadastrar = $this->podeCadastrarServidor();

        $itemCadastrar = '';
        if ($podeCadastrar) {
            $itemCadastrar = '<li><a href="/intranet/educar_servidor_cad.php"><span class="item-bullet">•</span> Cadastrar servidor</a></li>';
        }

        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;

        return '
                <link rel="stylesheet" href="' . Asset::get('/intranet/styles/educar_index.css') . '">
                <style>
                    .icon-relatorios { background-color: #e0f7e9; }
                    .icon-relatorios .card-icon { color: #28a745; }
                    .icon-acompanhamento { background-color: #fff3e6; }
                    .icon-acompanhamento .card-icon { color: #fd7e14; }

                    .quick-summary-header {
                        display: flex; align-items: center;
                        justify-content: space-between; flex-wrap: wrap;
                        gap: 10px; margin-bottom: 18px;
                    }
                    .quick-summary-header h2 {
                        margin: 0; font-size: 20px; color: #333;
                    }
                    .ano-filtro-global {
                        display: flex; align-items: center; gap: 8px;
                    }
                    .ano-filtro-global label {
                        font-size: 13px; font-weight: 600; color: #555; white-space: nowrap;
                    }
                    .ano-filtro-select {
                        padding: 5px 10px; border: 1px solid #ced4da; border-radius: 6px;
                        font-size: 13px; color: #333; background: #fff; cursor: pointer;
                    }
                    .resumo-geral-card {
                        background: linear-gradient(135deg, #f0f4ff 0%, #fafbff 100%);
                        border: 1px solid #d0d9f0; border-radius: 12px;
                        padding: 20px 24px; margin-bottom: 24px;
                        box-shadow: 0 2px 8px rgba(0,0,0,0.06);
                    }
                    .resumo-geral-title {
                        font-size: 12px; font-weight: 700; color: #666;
                        text-transform: uppercase; letter-spacing: 0.8px;
                        margin-bottom: 14px;
                    }
                    .resumo-geral-grid {
                        display: grid;
                        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
                        gap: 16px;
                    }
                    .resumo-geral-item {
                        text-align: center; padding: 12px 8px;
                        background: #fff; border-radius: 10px;
                        border: 1px solid #e8edf8;
                        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
                    }
                    .resumo-geral-item .rg-label {
                        font-size: 11px; color: #888; font-weight: 600;
                        text-transform: uppercase; letter-spacing: 0.5px;
                        margin-bottom: 8px; line-height: 1.3;
                    }
                    .resumo-geral-item .rg-number {
                        font-size: 28px; font-weight: 700; line-height: 1;
                    }
                    .rg-number.rg-alunos { color: #007bff; }
                    .rg-number.rg-docs { color: #dc3545; }
                    .rg-number.rg-afastados { color: #28a745; }
                    .resumo-geral-item.rg-click { cursor: pointer; }
                    .resumo-geral-item.rg-click:hover { background: #f7f9ff; }
                    .resumo-geral-item .alert-pending {
                        margin: 8px auto 0; display: inline-flex;
                    }
                    #modalServidores {
                        display: none; position: fixed; top: 0; left: 0;
                        width: 100%; height: 100%;
                        background: rgba(0,0,0,0.5); z-index: 1000;
                        justify-content: center; align-items: center;
                    }
                    .modal-inner {
                        background: white; border-radius: 12px; width: 90%;
                        max-width: 800px; max-height: 80vh; overflow: hidden;
                        display: flex; flex-direction: column;
                    }
                    .modal-header {
                        padding: 20px; border-bottom: 1px solid #f0f0f0;
                        display: flex; justify-content: space-between; align-items: center;
                    }
                    .modal-header h3 { margin: 0; color: #333; }
                    .modal-body { padding: 20px; overflow-y: auto; flex: 1; }
                    .modal-footer {
                        padding: 15px 20px; border-top: 1px solid #f0f0f0; text-align: right;
                    }
                    .btn-fechar-modal {
                        background: #6c757d; color: white; border: none;
                        padding: 8px 16px; border-radius: 4px; cursor: pointer;
                    }
                    .modal-tabs {
                        display: flex; gap: 6px; margin-bottom: 16px;
                        border-bottom: 2px solid #f0f0f0;
                    }
                    .modal-tab-btn {
                        background: none; border: none; cursor: pointer;
                        padding: 10px 16px; font-size: 13px; font-weight: 600;
                        color: #777; border-bottom: 3px solid transparent;
                        margin-bottom: -2px;
                    }
                    .modal-tab-btn.active { color: #007bff; border-bottom-color: #007bff; }
                    .alunos-table { width: 100%; border-collapse: collapse; }
                    .alunos-table th {
                        padding: 12px; text-align: left;
                        border-bottom: 2px solid #dee2e6; background: #f8f9fa;
                    }
                    .alunos-table td { padding: 12px; border-bottom: 1px solid #f0f0f0; }
                    .btn-editar-cpf {
                        background: #007bff; color: white; text-decoration: none;
                        padding: 8px 16px; border-radius: 4px; display: inline-block;
                        font-size: 12px; border: none; cursor: pointer;
                    }
                    .pendencia-badge {
                        display: inline-block; font-size: 11px; font-weight: 600;
                        padding: 3px 8px; border-radius: 10px;
                        background: #fde2e1; color: #c0392b;
                    }
                    .modal-pagination {
                        display: flex; align-items: center; justify-content: center;
                        gap: 6px; margin-top: 16px; flex-wrap: wrap;
                    }
                    .pg-btn {
                        min-width: 30px; height: 30px; padding: 0 8px;
                        border: 1px solid #dee2e6; background: #fff; color: #333;
                        border-radius: 6px; cursor: pointer; font-size: 12px;
                    }
                    .pg-btn.active { background: #007bff; border-color: #007bff; color: #fff; }
                    .pg-btn:disabled { opacity: 0.4; cursor: not-allowed; }
                    .empty-state { text-align: center; padding: 40px; color: #666; }
                </style>

                <div class="dashboard-container">
                    <div class="welcome-section">
                        <h1>Servidores</h1>
                        <p>Atalhos das rotinas de servidores vinculadas ao seu perfil</p>
                    </div>

                    <div class="cards-grid">
                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon-wrapper icon-matriculas">
                                    <div class="card-icon">👥</div>
                                </div>
                                <h2>Servidores</h2>
                            </div>
                            <div class="card-content">
                                <ul>
                                    <li><a href="/intranet/educar_servidor_lst.php"><span class="item-bullet">•</span> Consultar servidores</a></li>
                                    ' . $itemCadastrar . '
                                </ul>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon-wrapper icon-relatorios">
                                    <div class="card-icon">📑</div>
                                </div>
                                <h2>Relatórios</h2>
                            </div>
                            <div class="card-content">
                                <ul>
                                    <li><a href="/module/Reports/Servants"><span class="item-bullet">•</span> Lista de servidores</a></li>
                                    <li><a href="/module/Reports/TeachersAndCoursesTaughtByClass"><span class="item-bullet">•</span> Docentes e disciplinas lecionadas por turma</a></li>
                                    <li><a href="/module/Reports/TeachersPerSchoolClass"><span class="item-bullet">•</span> Quantitativo de docentes por turma</a></li>
                                    <li><a href="/module/Reports/TeachersPerDiscipline"><span class="item-bullet">•</span> Quantitativo de docentes por disciplina</a></li>
                                    <li><a href="/module/Reports/ServantsSchooling"><span class="item-bullet">•</span> Escolaridade dos servidores</a></li>
                                    <li><a href="/module/Reports/ServantsCourses"><span class="item-bullet">•</span> Cursos dos servidores</a></li>
                                </ul>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon-wrapper icon-documentos">
                                    <div class="card-icon">📄</div>
                                </div>
                                <h2>Documentos</h2>
                            </div>
                            <div class="card-content">
                                <ul>
                                    <li><a href="/module/Reports/ServantSheet"><span class="item-bullet">•</span> Ficha do servidor</a></li>
                                </ul>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <div class="card-icon-wrapper icon-acompanhamento">
                                    <div class="card-icon">⏱️</div>
                                </div>
                                <h2>Acompanhamento</h2>
                            </div>
                            <div class="card-content">
                                <ul>
                                    <li><a href="#" onclick="abrirModalServidores(); return false;"><span class="item-bullet">•</span> Servidores sem CPF válido</a></li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="quick-summary-section">
                        <div class="quick-summary-header">
                            <h2>Resumo rápido</h2>
                            <div class="ano-filtro-global">
                                <label for="ano-select-global">Ano letivo:</label>
                                <select id="ano-select-global" class="ano-filtro-select" onchange="filtrarAnoGlobal(this)">
                                    ' . $opcoesAno . '
                                </select>
                            </div>
                        </div>

                        <div class="resumo-geral-card">
                            <div class="resumo-geral-title">Consolidado — ' . $anoSelecionado . '</div>
                            <div class="resumo-geral-grid">
                                <div class="resumo-geral-item">
                                    <div class="rg-label">Alocados</div>
                                    <div class="rg-number rg-alunos">' . number_format($resumo['alocados'], 0, '', '.') . '</div>
                                </div>
                                <div class="resumo-geral-item">
                                    <div class="rg-label">Afastados no ano</div>
                                    <div class="rg-number rg-afastados">' . number_format($resumo['afastados'], 0, '', '.') . '</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="modalServidores">
                    <div class="modal-inner">
                        <div class="modal-header">
                            <h3 id="modalTitulo">Servidores</h3>
                            <button type="button" onclick="fecharModalServidores()" style="background: none; border: none; font-size: 20px; cursor: pointer;">&times;</button>
                        </div>
                        <div class="modal-body" id="modalCorpo"></div>
                        <div class="modal-footer">
                            <button type="button" class="btn-fechar-modal" onclick="fecharModalServidores()">Fechar</button>
                        </div>
                    </div>
                </div>

                <script>
                var PAGE_SIZE = 8;
                var _semCpf = ' . json_encode($resumo['lista_cpf'], $jsonFlags) . ';
                var _pagina = 1;

                function filtrarAnoGlobal(selectEl) {
                    window.location.href = window.location.pathname + "?ano=" + selectEl.value;
                }

                function abrirModalServidores() {
                    _pagina = 1;
                    document.getElementById("modalTitulo").textContent = "Servidores sem CPF válido";
                    document.getElementById("modalServidores").style.display = "flex";
                    renderModal();
                }

                function fecharModalServidores() {
                    document.getElementById("modalServidores").style.display = "none";
                }

                function renderModal() {
                    var lista = _semCpf;
                    var html = "";

                    if (!lista.length) {
                        html += \'<div class="empty-state"><h4>Nenhum servidor alocado está com CPF ausente ou inválido.</h4></div>\';
                        document.getElementById("modalCorpo").innerHTML = html;
                        return;
                    }

                    var totalPaginas = Math.ceil(lista.length / PAGE_SIZE);
                    var inicio = (_pagina - 1) * PAGE_SIZE;
                    var pageItems = lista.slice(inicio, inicio + PAGE_SIZE);

                    html += \'<table class="alunos-table"><thead><tr><th>Nome</th><th>CPF</th><th style="text-align:center">Ação</th></tr></thead><tbody>\';

                    pageItems.forEach(function(item) {
                        html += "<tr><td>" + escapeHtml(item.nome) + "</td><td>" +
                            \'<span class="pendencia-badge">\' + escapeHtml(item.cpf) + "</span></td>" +
                            \'<td style="text-align:center"><button type="button" class="btn-editar-cpf" onclick="editarCpf(\' + item.cod_servidor + \')">Editar CPF</button></td></tr>\';
                    });

                    html += "</tbody></table>";
                    html += renderPaginacao(totalPaginas);
                    document.getElementById("modalCorpo").innerHTML = html;
                }

                function renderPaginacao(totalPaginas) {
                    if (totalPaginas <= 1) return "";
                    var html = \'<div class="modal-pagination">\';
                    html += \'<button type="button" class="pg-btn" \' + (_pagina === 1 ? "disabled" : "") + \' onclick="mudarPagina(\' + (_pagina - 1) + \')">‹</button>\';
                    var start = Math.max(1, _pagina - 1);
                    var end = Math.min(totalPaginas, start + 3);
                    start = Math.max(1, end - 3);
                    for (var i = start; i <= end; i++) {
                        html += \'<button type="button" class="pg-btn\' + (i === _pagina ? " active" : "") + \'" onclick="mudarPagina(\' + i + \')">\' + i + "</button>";
                    }
                    html += \'<button type="button" class="pg-btn" \' + (_pagina === totalPaginas ? "disabled" : "") + \' onclick="mudarPagina(\' + (_pagina + 1) + \')">›</button>\';
                    html += "</div>";
                    return html;
                }

                function mudarPagina(pagina) {
                    _pagina = pagina;
                    renderModal();
                }

                function editarCpf(codServidor) {
                    window.location.href = "/intranet/atendidos_cad.php?cod_pessoa_fj=" + codServidor;
                }

                function escapeHtml(str) {
                    if (!str) return "";
                    return String(str)
                        .replace(/&/g, "&amp;")
                        .replace(/</g, "&lt;")
                        .replace(/>/g, "&gt;")
                        .replace(/"/g, "&quot;");
                }

                document.getElementById("modalServidores").addEventListener("click", function(e) {
                    if (e.target === this) fecharModalServidores();
                });
                </script>
                ';
    }

    public function Formular()
    {
        $this->title = 'Servidores';
        $this->processoAp = 71;
    }

    private function getCurrentUser()
    {
        try {
            if (Auth::check()) {
                return Auth::user();
            }

            $userId = $_SESSION['cod_usuario'] ?? null;
            if ($userId) {
                return LegacyUser::find($userId);
            }

            return null;
        } catch (\Exception $e) {
            error_log('Erro ao obter usuário atual: ' . $e->getMessage());

            return null;
        }
    }

    private function isAdminUser($user): bool
    {
        if (!$user) {
            return false;
        }

        try {
            if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
                return true;
            }

            if (isset($user->nivel) && (int) $user->nivel === 1) {
                return true;
            }

            return LegacyUserSchool::where('ref_cod_usuario', $user->cod_usuario)->count() === 0;
        } catch (\Exception $e) {
            error_log('Erro ao verificar admin: ' . $e->getMessage());

            return false;
        }
    }

    private function getSchoolsIdByUser($user): ?array
    {
        if (!$user) {
            return [];
        }

        try {
            return LegacyUserSchool::where('ref_cod_usuario', $user->cod_usuario)
                ->pluck('ref_cod_escola')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Exception $e) {
            error_log('Erro ao obter escolas do usuário: ' . $e->getMessage());

            return [];
        }
    }

    private function podeCadastrarServidor(): bool
    {
        try {
            return Gate::allows('modify', 635);
        } catch (\Exception $e) {
            error_log('Erro ao verificar cadastro de servidor: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * @param  array<int>|null $schoolIds null = todas as escolas
     * @return array{alocados: int, sem_cpf: int, afastados: int, lista_cpf: array<int, array<string, mixed>>}
     */
    private function getResumo(?array $schoolIds, int $ano): array
    {
        $vazio = [
            'alocados' => 0,
            'sem_cpf' => 0,
            'afastados' => 0,
            'lista_cpf' => [],
        ];

        try {
            [$schoolSql, $schoolParams] = $this->sqlSchoolIdsInClause('sa.ref_cod_escola', $schoolIds);
            $inicio = $ano . '-01-01';
            $fim = $ano . '-12-31';

            $alocados = DB::selectOne(
                "SELECT COUNT(DISTINCT sa.ref_cod_servidor) AS total
                 FROM pmieducar.servidor_alocacao sa
                 INNER JOIN pmieducar.servidor s ON s.cod_servidor = sa.ref_cod_servidor AND s.ativo = 1
                 WHERE sa.ativo = 1 AND sa.ano = ? {$schoolSql}",
                array_merge([$ano], $schoolParams)
            );

            $pendenciaCpfSql = "(
                f.cpf IS NULL
                OR f.cpf = 0
                OR public.formata_cpf(f.cpf) !~ '^[0-9.-]{14}$'
                OR public.formata_cpf(f.cpf) IN (
                    '000.000.000-00','111.111.111-11','222.222.222-22','333.333.333-33',
                    '444.444.444-44','555.555.555-55','666.666.666-66','777.777.777-77',
                    '888.888.888-88','999.999.999-99'
                )
            )";

            $semCpfRows = DB::select(
                "SELECT DISTINCT s.cod_servidor, p.nome, public.formata_cpf(f.cpf) AS cpf_formatado
                 FROM pmieducar.servidor s
                 INNER JOIN pmieducar.servidor_alocacao sa ON sa.ref_cod_servidor = s.cod_servidor
                 INNER JOIN cadastro.pessoa p ON p.idpes = s.cod_servidor
                 LEFT JOIN cadastro.fisica f ON f.idpes = s.cod_servidor
                 WHERE s.ativo = 1
                   AND sa.ativo = 1
                   AND sa.ano = ?
                   AND {$pendenciaCpfSql}
                   {$schoolSql}
                 ORDER BY p.nome",
                array_merge([$ano], $schoolParams)
            );

            $afastados = DB::selectOne(
                "SELECT COUNT(DISTINCT af.ref_cod_servidor) AS total
                 FROM pmieducar.servidor_afastamento af
                 INNER JOIN pmieducar.servidor s ON s.cod_servidor = af.ref_cod_servidor AND s.ativo = 1
                 INNER JOIN pmieducar.servidor_alocacao sa
                    ON sa.ref_cod_servidor = af.ref_cod_servidor
                   AND sa.ativo = 1
                   AND sa.ano = ?
                 WHERE af.ativo = 1
                   AND af.data_saida::date <= ?::date
                   AND (af.data_retorno IS NULL OR af.data_retorno::date >= ?::date)
                   {$schoolSql}",
                array_merge([$ano, $fim, $inicio], $schoolParams)
            );

            return [
                'alocados' => (int) ($alocados->total ?? 0),
                'sem_cpf' => count($semCpfRows),
                'afastados' => (int) ($afastados->total ?? 0),
                'lista_cpf' => array_map(function ($row) {
                    return [
                        'cod_servidor' => (int) $row->cod_servidor,
                        'nome' => $row->nome,
                        'cpf' => $this->formatarCpf($row->cpf_formatado),
                    ];
                }, $semCpfRows),
            ];
        } catch (\Exception $e) {
            error_log('Erro ao montar resumo de servidores: ' . $e->getMessage());

            return $vazio;
        }
    }

    /**
     * @param  array<int>|null $schoolIds
     * @return array{0: string, 1: array<int>}
     */
    private function sqlSchoolIdsInClause(string $columnSql, ?array $schoolIds): array
    {
        if ($schoolIds === null) {
            return ['', []];
        }

        $ids = array_values(array_unique(array_map('intval', $schoolIds)));
        if ($ids === []) {
            return [' AND 1 = 0 ', []];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        return [" AND {$columnSql} IN ({$placeholders}) ", $ids];
    }

    private function formatarCpf($cpf): string
    {
        if ($cpf === null || $cpf === '' || $cpf === '0' || $cpf == 0) {
            return 'Não informado';
        }

        if (preg_match('/^\d{3}\.\d{3}\.\d{3}-\d{2}$/', (string) $cpf)) {
            return (string) $cpf;
        }

        $digitos = str_pad(preg_replace('/\D/', '', (string) $cpf), 11, '0', STR_PAD_LEFT);

        return substr($digitos, 0, 3) . '.' .
            substr($digitos, 3, 3) . '.' .
            substr($digitos, 6, 3) . '-' .
            substr($digitos, 9, 2);
    }
};
