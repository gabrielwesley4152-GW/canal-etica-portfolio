<?php
require __DIR__ . '/inc_sessao_segura.php';

if (!isset($_SESSION['admin_logado'])) {
    header("Location: login.php");
    exit();
}

require 'conexao.php';

// FUNÇÃO INTELIGENTE: Garante a gravação segura adaptando-se às colunas da tabela logs
if (!function_exists('registrarLog')) {
    function registrarLog($pdo, $acao, $descricao) {
        $usuario_id = $_SESSION['usuario_id'] ?? null;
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
                elseif (in_array('mensagem', $colunas)) $dados['mensagem'] = $descricao;
                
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
            error_log("Erro ao salvar log na impressao: " . $e->getMessage());
        }
    }
}

if (!isset($_GET['id'])) {
    die("Registro ausente.");
}

$id = (int)$_GET['id'];

try {
    $sql = "SELECT * FROM denuncias WHERE id = :id LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $d = $stmt->fetch();

    if (!$d) {
        die("Relato não encontrado.");
    }

    if ($_SESSION['unidade_permitida'] !== 'Todas' && $_SESSION['unidade_permitida'] !== $d['unidade']) {
        die("Sem permissão para imprimir este relato.");
    }

    // Texto limpo de visualização
    $nome_atual = $_SESSION['usuario_nome'] ?? 'Administrador';
    registrarLog($pdo, 'Relatório Visualizado', "O usuário {$nome_atual} abriu o painel de impressão da denúncia ID #{$id}.");
    
} catch (PDOException $e) {
    error_log("Falha ao carregar denúncia para impressão: " . $e->getMessage());
    die("Falha interna. Tente novamente mais tarde.");
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>RQ 1142 - DENÚNCIA DE ASSÉDIO NO TRABALHO - SUA EMPRESA #<?= $d['id'] ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; color: #111827; margin: 0; padding: 40px; background-color: #fff; line-height: 1.6; }
        .botoes-topo { display: flex; gap: 15px; margin-bottom: 40px; }
        .btn { padding: 12px 24px; border-radius: 8px; font-weight: 600; cursor: pointer; text-decoration: none; border: none; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; }
        .btn-print { background-color: #166534; color: white; }
        .btn-fechar { background-color: #e5e7eb; color: #374151; }
        .folha-relatorio { border: 2.5px solid #1e293b; padding: 50px; border-radius: 12px; max-width: 800px; margin: 0 auto; box-shadow: 0 4px 12px rgba(0,0,0,0.01); }
        .timbre { display: flex; justify-content: space-between; align-items: center; border-bottom: 4px solid #166534; padding-bottom: 25px; margin-bottom: 40px; }
        .timbre img { height: 95px; width: auto; display: block; }
        .timbre-titulo { text-align: right; }
        .timbre-titulo h1 { font-size: 18px; color: #166534; margin: 0; font-weight: 700; text-transform: uppercase; }
        .timbre-titulo p { font-size: 12px; color: #4b5563; margin: 5px 0 0 0; font-weight: 600; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 40px; padding: 20px; border-radius: 8px; border: 2px solid #1e293b; }
        .meta-item { border-bottom: 1.5px solid #cbd5e1; padding-bottom: 8px; }
        .meta-item:nth-child(3), .meta-item:nth-child(4) { border-bottom: none; padding-bottom: 0; }
        .meta-item label { display: block; font-size: 10px; font-weight: bold; color: #374151; text-transform: uppercase; margin-bottom: 4px; }
        .meta-item span { font-size: 14px; font-weight: 600; color: #000; }
        .relato-titulo { font-size: 14px; color: #166534; font-weight: bold; text-transform: uppercase; margin-bottom: 15px; border-bottom: 2px solid #1e293b; padding-bottom: 8px; }
        .relato-conteudo { font-size: 14px; color: #1f2937; text-align: justify; white-space: pre-wrap; margin-bottom: 40px; border: 1.5px solid #cbd5e1; padding: 15px; border-radius: 6px; }

        @media print {
            @page { size: auto; margin: 0; }
            body { padding: 0; margin: 2cm !important; background: #ffffff !important; color: #000000 !important; }
            .botoes-topo { display: none !important; }
            .folha-relatorio { border: none !important; padding: 0 !important; box-shadow: none !important; max-width: 100% !important; }
            .timbre { border-bottom: 4px solid #166534 !important; }
            .meta-grid { border: 2.5px solid #000000 !important; }
            .meta-item { border-bottom: 1.5px solid #000000 !important; }
            .meta-item:nth-child(3), .meta-item:nth-child(4) { border-bottom: none !important; }
            .relato-titulo { border-bottom: 2.5px solid #000000 !important; }
            .relato-conteudo { border: 2px solid #000000 !important; color: #000000 !important; }
            .timbre img { height: 100px !important; }
        }
    </style>
</head>
<body>
    <div class="botoes-topo">
        <button class="btn btn-print" onclick="window.print()">🖨️ Imprimir / Salvar PDF</button>
        <button class="btn btn-fechar" onclick="window.close()">❌ Fechar Visualização</button>
    </div>

    <div class="folha-relatorio">
        <div class="timbre">
            <img src="assets/logo-placeholder.svg" alt="Logo">
            <div class="timbre-titulo">
                <h1>RQ 1142 - DENÚNCIA DE ASSÉDIO NO TRABALHO - SUA EMPRESA</h1>
                <p>Canal de Ética e Denúncias - Sua Empresa</p>
            </div>
        </div>

        <div class="meta-grid">
            <div class="meta-item">
                <label>Nº do Protocolo:</label>
                <span>#<?= $d['id'] ?></span>
            </div>
            <div class="meta-item">
                <label>Recebido em:</label>
                <span><?= date('d/m/Y \à\s H:i', strtotime($d['data_envio'])) ?></span>
            </div>
            <div class="meta-item">
                <label>Unidade Relatada:</label>
                <span style="color: #166534;"><?= htmlspecialchars($d['unidade']) ?></span>
            </div>
            <div class="meta-item">
                <label>Data/Hora do Ocorrido:</label>
                <span><?= date('d/m/Y', strtotime($d['data_ocorrido'])) ?> às <?= date('H:i', strtotime($d['horario_ocorrido'])) ?></span>
            </div>
        </div>

        <div class="relato-titulo">Teor Descritivo do Relato</div>
        <div class="relato-conteudo"><?= htmlspecialchars($d['descricao']) ?></div>
    </div>
</body>
</html>