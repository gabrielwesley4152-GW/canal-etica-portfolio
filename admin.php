<?php
require __DIR__ . '/inc_sessao_segura.php';

if (!isset($_SESSION['admin_logado'])) {
    header("Location: login.php");
    exit();
}

require 'conexao.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('registrarLog')) {
    function registrarLog($pdo, $acao, $descricao) {
        $usuario_id = $_SESSION['usuario_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        
        try {
            $q = $pdo->query("SHOW COLUMNS FROM logs");
            if ($q) {
                $colunas = $q->fetchAll(PDO::FETCH_COLUMN);
                $dados = [];
                
                if (in_array('usuario_id', $colunas)) $dados['usuario_id'] = $usuario_id;
                elseif (in_array('id_usuario', $colunas)) $dados['id_usuario'] = $usuario_id;
                elseif (in_array('user_id', $colunas)) $dados['user_id'] = $usuario_id;
                
                if (in_array('acao', $colunas)) $dados['acao'] = $acao;
                elseif (in_array('action', $colunas)) $dados['action'] = $acao;
                
                if (in_array('descricao', $colunas)) $dados['descricao'] = $descricao;
                elseif (in_array('detalhes', $colunas)) $dados['detalhes'] = $descricao;
                elseif (in_array('detalhe', $colunas)) $dados['detalhe'] = $descricao;
                elseif (in_array('mensagem', $colunas)) $dados['mensagem'] = $descricao;
                
                if (in_array('ip', $colunas)) $dados['ip'] = $ip;
                
                if (in_array('data_hora', $colunas)) $dados['data_hora'] = date('Y-m-d H:i:s');
                elseif (in_array('data', $colunas)) $dados['data'] = date('Y-m-d H:i:s');
                elseif (in_array('created_at', $colunas)) $dados['created_at'] = date('Y-m-d H:i:s');
                
                if (!empty($dados)) {
                    $camposSql = implode(', ', array_keys($dados));
                    $valoresSql = ':' . implode(', :', array_keys($dados));
                    
                    $sql = "INSERT INTO logs ($camposSql) VALUES ($valoresSql)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($dados);
                }
            }
        } catch (Exception $e) {
            error_log("Erro no log automático: " . $e->getMessage());
        }
    }
}

$tipo_usuario       = $_SESSION['usuario_tipo'];
$pode_excluir       = $_SESSION['pode_excluir'];
$unidade_permitida  = $_SESSION['unidade_permitida'];

$filtro_unidade = isset($_GET['unidade']) ? $_GET['unidade'] : '';
if ($unidade_permitida !== 'Todas') {
    $filtro_unidade = $unidade_permitida;
}

if ($unidade_permitida !== 'Todas') {
    $sql_counts = "SELECT unidade, COUNT(*) as total FROM denuncias WHERE unidade = :un_perm GROUP BY unidade";
    $stmt_counts = $pdo->prepare($sql_counts);
    $stmt_counts->bindParam(':un_perm', $unidade_permitida);
    $stmt_counts->execute();
} else {
    $sql_counts = "SELECT unidade, COUNT(*) as total FROM denuncias GROUP BY unidade";
    $stmt_counts = $pdo->query($sql_counts);
}
$counts = $stmt_counts->fetchAll(PDO::FETCH_KEY_PAIR);

$qtd_unidade1   = $counts['Unidade 1'] ?? 0;
$qtd_unidade2     = $counts['Unidade 2'] ?? 0;
$qtd_unidade3 = $counts['Unidade 3'] ?? 0;
$qtd_unidade4     = $counts['Unidade 4'] ?? 0;
$qtd_todas     = array_sum($counts);

if ($filtro_unidade != '') {
    $sql = "SELECT * FROM denuncias WHERE unidade = :unidade ORDER BY data_envio DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':unidade', $filtro_unidade);
    $stmt->execute();
    $titulo_tabela = "Filtrando Relatos da Unidade: " . htmlspecialchars($filtro_unidade);
} else {
    $sql = "SELECT * FROM denuncias ORDER BY data_envio DESC";
    $stmt = $pdo->query($sql);
    $titulo_tabela = "Visualizando Todos os Registros Ativos";
}

$denuncias = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Administrativo - Canal de Ética & Denúncias</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --bg: #f0fdf4; --card-bg: #fff; --txt-p: #111827; --txt-s: #6b7280; --border: #f3f4f6; }
        .dark-theme { --bg: #0b110c; --card-bg: #121913; --txt-p: #f3f4f6; --txt-s: #9ca3af; --border: #1e291f; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg); margin: 0; padding: 30px; color: var(--txt-p); transition: 0.3s; }
        .header { display: flex; justify-content: space-between; align-items: center; background: var(--card-bg); padding: 20px 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); margin-bottom: 30px; border: 1px solid var(--border); }
        .logo-container { display: flex; align-items: center; gap: 20px; }
        .logo-app { height: 70px; }
        .header h2 { margin: 0; font-size: 22px; color: #166534; }
        .header-direita { display: flex; align-items: center; gap: 15px; }
        .badge-user { background: #e2e8f0; color: #475569; padding: 6px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-user.adm { background: #dcfce7; color: #166534; }
        .badge-user.coordenador { background-color: #e2e8f0; color: #475569; border: 1px solid #cbd5e1; }
        .logout-btn { color: white; text-decoration: none; background: #dc2626; padding: 10px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; }
        .btn-gerenciar { background-color: #166534; color: white; padding: 10px 20px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; }
        .dashboard { display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; margin-bottom: 30px; }
        .card { background: var(--card-bg); padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); text-decoration: none; color: var(--txt-p); border-left: 6px solid #22c55e; border: 1px solid var(--border); border-left-width: 6px; }
        .card:hover { transform: translateY(-3px); }
        .card.active { background-color: #dcfce7; border-left-color: #15803d; color: #111827; }
        .card.disabled-card { pointer-events: none; opacity: 0.35; filter: grayscale(1); }
        .card h4 { margin: 0 0 5px 0; font-size: 11px; color: var(--txt-s); text-transform: uppercase; }
        .card .numero { font-size: 30px; font-weight: 700; color: #166534; margin: 0; }
        .tabela-container { background: var(--card-bg); border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); border: 1px solid var(--border); overflow: hidden; }
        .tabela-header { padding: 20px 30px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .tabela-titulo { margin: 0; font-size: 16px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 14px 25px; text-align: left; }
        th { background-color: #166534; color: white; font-size: 12px; text-transform: uppercase; }
        td { border-bottom: 1px solid var(--border); font-size: 14px; }
        tr.linha-clicavel { cursor: pointer; }
        tr.linha-clicavel:hover { background-color: rgba(22, 101, 52, 0.05); }
        .badge-data { background: #dcfce7; padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; color: #166534; }
        .text-limit { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; color: var(--txt-s); }
        
        /* BOTÃO DE INICIAR TRATATIVA NA TABELA */
        .btn-iniciar-tratativa { background-color: #166534; color: white; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; text-decoration: none; display: inline-block; transition: 0.2s; border: none; cursor: pointer; }
        .btn-iniciar-tratativa:hover { background-color: #15803d; }

        /* MODAL E ESTEIRA DE DOCUMENTOS */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .modal-content { background-color: var(--card-bg); padding: 30px; border-radius: 16px; width: 90%; max-width: 750px; position: relative; border-top: 8px solid #166534; border: 1px solid var(--border); max-height: 90vh; overflow-y: auto; }
        .close-btn { position: absolute; top: 20px; right: 25px; color: var(--txt-s); font-size: 28px; cursor: pointer; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        .info-item label { display: block; font-size: 10px; color: var(--txt-s); font-weight: 700; text-transform: uppercase; margin-bottom: 4px; }
        .info-item span { font-size: 13px; font-weight: 600; }
        .relato-box { background: rgba(0, 0, 0, 0.02); padding: 12px 15px; border-radius: 8px; border: 1px solid var(--border); font-size: 13px; line-height: 1.5; white-space: pre-wrap; max-height: 120px; overflow-y: auto; margin-bottom: 20px; }
        
        .secao-documentos-titulo { font-size: 13px; font-weight: 700; color: #166534; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #166534; padding-bottom: 6px; margin-bottom: 15px; }
        .esteira-docs { display: flex; flex-direction: column; gap: 12px; }
        .doc-item { display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.02); padding: 12px 16px; border-radius: 8px; border: 1px solid var(--border); transition: 0.2s; }
        .doc-item:hover { background: rgba(22, 101, 52, 0.04); }
        .doc-item-complex { display: flex; flex-direction: column; background: rgba(0,0,0,0.02); padding: 14px 16px; border-radius: 8px; border: 1px solid var(--border); gap: 12px; }
        .doc-info { display: flex; align-items: center; gap: 12px; }
        .doc-num { background: #166534; color: white; width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; flex-shrink: 0; }
        .doc-nome { font-size: 13px; font-weight: 600; color: var(--txt-p); }
        .doc-tag { font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; background: #e2e8f0; color: #475569; margin-left: 6px; text-transform: uppercase; }
        .btn-gerar-doc { background-color: #0284c7; color: white; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; transition: 0.2s; white-space: nowrap; text-align: center; }
        .btn-gerar-doc:hover { background-color: #0369a1; }
        
        .btn-toggle-tema { position: fixed; bottom: 20px; right: 20px; width: 45px; height: 45px; border-radius: 50%; background-color: #166534; color: white; border: none; cursor: pointer; font-size: 20px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(0,0,0,0.15); }

        .tabela-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }

        /* ---------- RESPONSIVO / MOBILE ---------- */
        @media (max-width: 900px) {
            body { padding: 16px; padding-bottom: 90px; }
            .header { flex-direction: column; align-items: flex-start; gap: 14px; padding: 16px 18px; }
            .header-direita { flex-wrap: wrap; width: 100%; gap: 10px; }
            .header-direita a, .header-direita .logout-btn { flex: 1 1 auto; text-align: center; }
            .logo-app { height: 50px; }
            .header h2 { font-size: 18px; }
            .dashboard { grid-template-columns: repeat(2, 1fr); gap: 12px; }
            .tabela-header { padding: 16px 18px; flex-direction: column; align-items: flex-start; gap: 10px; }
            table { min-width: 640px; }
            .modal-content { width: 94%; padding: 20px; max-height: 92vh; }
            .info-grid { grid-template-columns: 1fr; gap: 10px; }
            .doc-item, .doc-item-complex { flex-wrap: wrap; }
            .doc-item-complex > div[style*="grid-template-columns"] { grid-template-columns: 1fr !important; }
        }
        @media (max-width: 480px) {
            .dashboard { grid-template-columns: repeat(2, 1fr); }
            .card .numero { font-size: 24px; }
            .btn-iniciar-tratativa { padding: 8px 10px; font-size: 11px; }
        }
    </style>
</head>
<body>
    <button id="btnTema" class="btn-toggle-tema">🌙</button>

    <div class="header">
        <div class="logo-container">
            <img src="assets/logo-placeholder.svg" alt="Logo" class="logo-app">
            <h2>Gestão de Relatórios de Ética</h2>
        </div>
        <div class="header-direita">
            <span class="badge-user <?= ($tipo_usuario === 'admin') ? 'adm' : 'coordenador' ?>">
                👤 <?= htmlspecialchars($_SESSION['usuario_nome']) ?> (<?= ($tipo_usuario === 'admin') ? 'Admin' : 'Coordenador' ?>)
            </span>
            <?php if ($tipo_usuario === 'admin'): ?>
                <a href="logs.php" class="btn-gerenciar" style="background-color: #0369a1; border-color: #0284c7;">📜 Logs do Sistema</a>
                <a href="usuarios.php" class="btn-gerenciar">⚙️ Contas & Permissões</a>
            <?php endif; ?>
            <a href="logout.php" class="logout-btn">Sair</a>
        </div>
    </div>

    <!-- DASHBOARD -->
    <div class="dashboard">
        <a href="admin.php" class="card todas-card <?= ($filtro_unidade == '') ? 'active' : '' ?> <?= ($unidade_permitida !== 'Todas') ? 'disabled-card' : '' ?>">
            <h4>Geral</h4>
            <p class="numero"><?= $qtd_todas ?></p>
        </a>
        <a href="admin.php?unidade=Unidade 1" class="card <?= ($filtro_unidade == 'Unidade 1') ? 'active' : '' ?> <?= ($unidade_permitida !== 'Todas' && $unidade_permitida !== 'Unidade 1') ? 'disabled-card' : '' ?>">
            <h4>Unidade 1</h4>
            <p class="numero"><?= $qtd_unidade1 ?></p>
        </a>
        <a href="admin.php?unidade=Unidade 2" class="card <?= ($filtro_unidade == 'Unidade 2') ? 'active' : '' ?> <?= ($unidade_permitida !== 'Todas' && $unidade_permitida !== 'Unidade 2') ? 'disabled-card' : '' ?>">
            <h4>Unidade 2</h4>
            <p class="numero"><?= $qtd_unidade2 ?></p>
        </a>
        <a href="admin.php?unidade=Unidade 3" class="card <?= ($filtro_unidade == 'Unidade 3') ? 'active' : '' ?> <?= ($unidade_permitida !== 'Todas' && $unidade_permitida !== 'Unidade 3') ? 'disabled-card' : '' ?>">
            <h4>Unidade 3</h4>
            <p class="numero"><?= $qtd_unidade3 ?></p>
        </a>
        <a href="admin.php?unidade=Unidade 4" class="card <?= ($filtro_unidade == 'Unidade 4') ? 'active' : '' ?> <?= ($unidade_permitida !== 'Todas' && $unidade_permitida !== 'Unidade 4') ? 'disabled-card' : '' ?>">
            <h4>Unidade 4</h4>
            <p class="numero"><?= $qtd_unidade4 ?></p>
        </a>
    </div>

    <!-- TABELA -->
    <div class="tabela-container">
        <div class="tabela-header">
            <h3 class="tabela-titulo"><?= $titulo_tabela ?></h3>
        </div>
        <?php if (count($denuncias) == 0): ?>
            <div style="text-align: center; color: var(--txt-s); padding: 50px 0;">Nenhum relato encontrado nesta visão.</div>
        <?php else: ?>
            <div class="tabela-scroll">
            <table>
                <thead>
                    <tr>
                        <th style="width: 12%;">Enviado em</th>
                        <th style="width: 13%;">Unidade</th>
                        <th style="width: 18%;">Ocorrência</th>
                        <th>Relato</th>
                        <th style="text-align: center; width: 18%;">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($denuncias as $d): 
                        $dataEnvio = date('d/m/Y H:i', strtotime($d['data_envio']));
                        $dataOcorrido = date('d/m/Y', strtotime($d['data_ocorrido'])) . ' às ' . date('H:i', strtotime($d['horario_ocorrido']));
                    ?>
                    <tr class="linha-clicavel" 
                        data-id="<?= $d['id'] ?>"
                        data-unidade="<?= htmlspecialchars($d['unidade'], ENT_QUOTES, 'UTF-8') ?>"
                        data-envio="<?= $dataEnvio ?>"
                        data-ocorrido="<?= $dataOcorrido ?>"
                        data-descricao="<?= htmlspecialchars($d['descricao'], ENT_QUOTES, 'UTF-8') ?>"
                        onclick="abrirModalPorElemento(this)">
                        <td><span class="badge-data"><?= date('d/m/Y', strtotime($d['data_envio'])) ?></span></td>
                        <td><strong><?= htmlspecialchars($d['unidade']) ?></strong></td>
                        <td><?= $dataOcorrido ?></td>
                        <td><div class="text-limit"><?= htmlspecialchars($d['descricao']) ?></div></td>
                        <td style="text-align: center; white-space: nowrap;">
                            <button type="button" class="btn-iniciar-tratativa" onclick="event.stopPropagation(); abrirModalPorElemento(this.closest('tr'));">
                                📋 INICIAR TRATATIVA
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- MODAL DE TRATATIVAS -->
    <div id="meuModal" class="modal">
        <div class="modal-content">
            <span class="close-btn" onclick="fecharModal()">&times;</span>
            <div style="border-bottom: 1px solid var(--border); padding-bottom: 10px; margin-bottom: 15px;">
                <h3 style="margin: 0; color: #166534;">Processo de Tratativa #<span id="m-id"></span></h3>
            </div>
            
            <div class="info-grid">
                <div class="info-item">
                    <label>Unidade:</label>
                    <span id="m-unidade" style="color:#166534;"></span>
                </div>
                <div class="info-item">
                    <label>Recebida em:</label>
                    <span id="m-envio"></span>
                </div>
                <div class="info-item">
                    <label>Data/Hora do fato:</label>
                    <span id="m-ocorrido"></span>
                </div>
            </div>
            
            <div class="info-item">
                <label>Descrição Resumida:</label>
                <div id="m-descricao" class="relato-box"></div>
            </div>
            
            <div class="secao-documentos-titulo">Documentos do Processo de Apuração Interna</div>
            
            <div class="esteira-docs">
                <!-- DOC 1 -->
                <div class="doc-item">
                    <div class="doc-info">
                        <div class="doc-num">1</div>
                        <div>
                            <span class="doc-nome">Formulário de Denúncia</span>
                            <span class="doc-tag">RQ 1142</span>
                        </div>
                    </div>
                    <a id="btnDoc1" href="#" target="_blank" class="btn-gerar-doc">📄 Gerar RQ 1142</a>
                </div>

                <!-- DOC 2 -->
                <div class="doc-item">
                    <div class="doc-info">
                        <div class="doc-num">2</div>
                        <div>
                            <span class="doc-nome">Abertura de Averiguação & Checklist</span>
                            <span class="doc-tag">RQ 1144</span>
                        </div>
                    </div>
                    <a id="btnDoc2" href="#" target="_blank" class="btn-gerar-doc">🔍 Gerar RQ 1144</a>
                </div>

                <!-- DOC 3: DIVIDIDO EM 3 BOTÕES -->
                <div class="doc-item-complex">
                    <div class="doc-info">
                        <div class="doc-num">3</div>
                        <div>
                            <span class="doc-nome">Termo de Acolhimento e Oitiva</span>
                            <span class="doc-tag">DQ 1145</span>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;">
                        <a id="btnDoc3Vitima" href="#" target="_blank" class="btn-gerar-doc" style="background-color: #15803d;">👤 Oitiva Vítima</a>
                        <a id="btnDoc3Test1" href="#" target="_blank" class="btn-gerar-doc" style="background-color: #0284c7;">👥 Testemunha 1</a>
                        <a id="btnDoc3Test2" href="#" target="_blank" class="btn-gerar-doc" style="background-color: #0284c7;">👥 Testemunha 2</a>
                    </div>
                </div>

                <!-- DOC 4 -->
                <div class="doc-item">
                    <div class="doc-info">
                        <div class="doc-num">4</div>
                        <div>
                            <span class="doc-nome">Termo de Esclarecimento - Colaborador Denunciado</span>
                            <span class="doc-tag">DQ 1149</span>
                        </div>
                    </div>
                    <a id="btnDoc4" href="#" target="_blank" class="btn-gerar-doc">⚖️ Gerar DQ 1149</a>
                </div>

                <!-- DOC 5 -->
                <div class="doc-item">
                    <div class="doc-info">
                        <div class="doc-num">5</div>
                        <div>
                            <span class="doc-nome">Parecer Final e Relatório Conclusivo</span>
                            <span class="doc-tag">RQ 1145</span>
                        </div>
                    </div>
                    <a id="btnDoc5" href="#" target="_blank" class="btn-gerar-doc">📊 Gerar RQ 1145</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        const modal = document.getElementById("meuModal");
        const btnTema = document.getElementById("btnTema");
        
        function abrirModalPorElemento(elemento) {
            const id = elemento.getAttribute('data-id');
            const unidade = elemento.getAttribute('data-unidade');
            const envio = elemento.getAttribute('data-envio');
            const ocorrido = elemento.getAttribute('data-ocorrido');
            const descricao = elemento.getAttribute('data-descricao');

            document.getElementById('m-id').innerText = id;
            document.getElementById('m-unidade').innerText = unidade;
            document.getElementById('m-envio').innerText = envio;
            document.getElementById('m-ocorrido').innerText = ocorrido;
            document.getElementById('m-descricao').innerText = descricao;
            
            // Atualiza os links dos documentos na esteira
            document.getElementById('btnDoc1').href = 'imprimir.php?id=' + id;
            document.getElementById('btnDoc2').href = 'tratativa.php?id=' + id + '&doc=rq1144';
            
            // Links do Item 3 divididos (Vítima, Testemunha 1 e Testemunha 2)
            document.getElementById('btnDoc3Vitima').href = 'tratativa.php?id=' + id + '&doc=dq1145_vitima';
            document.getElementById('btnDoc3Test1').href  = 'tratativa.php?id=' + id + '&doc=dq1145_test1';
            document.getElementById('btnDoc3Test2').href  = 'tratativa.php?id=' + id + '&doc=dq1145_test2';
            
            document.getElementById('btnDoc4').href = 'tratativa.php?id=' + id + '&doc=dq1149';
            document.getElementById('btnDoc5').href = 'tratativa.php?id=' + id + '&doc=rq1145';
            
            modal.style.display = "flex";
        }
        
        function fecharModal() { modal.style.display = "none"; }
        window.onclick = function(e) { if (e.target == modal) { fecharModal(); } }

        const preferido = localStorage.getItem("tema_admin") || "light";
        if(preferido === "dark") { document.body.classList.add("dark-theme"); btnTema.innerText = "☀️"; }
        btnTema.addEventListener("click", () => {
            document.body.classList.toggle("dark-theme");
            if(document.body.classList.contains("dark-theme")) {
                localStorage.setItem("tema_admin", "dark"); btnTema.innerText = "☀️";
            } else {
                localStorage.setItem("tema_admin", "light"); btnTema.innerText = "🌙";
            }
        });
    </script>
</body>
</html>