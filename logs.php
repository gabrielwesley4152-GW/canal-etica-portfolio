<?php
require __DIR__ . '/inc_sessao_segura.php';

require_once 'conexao.php';

// Segurança: Apenas administradores entram aqui
if (!isset($_SESSION['admin_logado']) || $_SESSION['usuario_tipo'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Geração do Token CSRF para validar ações do formulário
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensagem_sucesso = "";
$erro_db = "";

// PROCESSAMENTO DOS PEDIDOS DE LIMPEZA TOTAL (TRUNCATE) COM VALIDAÇÃO CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Validação estrita do Token CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        die("Erro de Segurança: Requisição CSRF inválida ou expirada.");
    }

    // Opção 1: Zerar a trilha de auditoria (Logs)
    if (isset($_POST['zerar_logs'])) {
        try {
            $pdo->query("TRUNCATE TABLE logs");
            header('Location: logs.php?sucesso=logs');
            exit();
        } catch (PDOException $e) {
            error_log("Erro ao zerar logs: " . $e->getMessage());
            $erro_db = "Erro ao zerar logs. Tente novamente mais tarde.";
        }
    }
    
    // Opção 2: Zerar todas as denúncias recebidas
    if (isset($_POST['zerar_denuncias'])) {
        try {
            $pdo->query("TRUNCATE TABLE denuncias");
            
            // Registra quem fez a limpeza para manter o compliance ativo
            $usuario_id = $_SESSION['usuario_id'] ?? null;
            $q = $pdo->query("SHOW COLUMNS FROM logs");
            if ($q) {
                $colunas = $q->fetchAll(PDO::FETCH_COLUMN);
                $dados = [];
                if (in_array('usuario_id', $colunas)) $dados['usuario_id'] = $usuario_id;
                if (in_array('acao', $colunas)) $dados['acao'] = 'Limpeza de Sistema';
                if (in_array('descricao', $colunas)) $dados['descricao'] = 'Todas as denúncias foram apagadas e o contador reiniciado pelo painel de controle.';
                if (in_array('data_hora', $colunas)) $dados['data_hora'] = date('Y-m-d H:i:s');
                
                if (!empty($dados)) {
                    $campos = implode(', ', array_keys($dados));
                    $valores = ':' . implode(', :', array_keys($dados));
                    $stmt = $pdo->prepare("INSERT INTO logs ($campos) VALUES ($valores)");
                    $stmt->execute($dados);
                }
            }

            header('Location: logs.php?sucesso=denuncias');
            exit();
        } catch (PDOException $e) {
            error_log("Erro ao zerar denúncias: " . $e->getMessage());
            $erro_db = "Erro ao zerar denúncias. Tente novamente mais tarde.";
        }
    }
}

// Captura avisos de redirecionamento com sucesso
if (isset($_GET['sucesso'])) {
    if ($_GET['sucesso'] === 'logs') $mensagem_sucesso = "Trilha de auditoria completamente limpa! O contador recomeçou do #1.";
    if ($_GET['sucesso'] === 'denuncias') $mensagem_sucesso = "Todas as denúncias foram deletadas! O protocolo recomeçou do #1.";
}

$listaLogs = [];
$usuariosMapeados = [];

try {
    // MAPEADOR INTELIGENTE: Busca os usuários para converter IDs numéricos em Nomes reais
    $qUser = $pdo->query("SELECT * FROM usuarios");
    if ($qUser) {
        $todosUsuarios = $qUser->fetchAll(PDO::FETCH_ASSOC);
        foreach ($todosUsuarios as $u) {
            $idUser = $u['id'] ?? $u['id_usuario'] ?? null;
            $nomeUser = $u['nome'] ?? $u['usuario'] ?? $u['nome_usuario'] ?? null;
            
            if ($idUser && $nomeUser) {
                $usuariosMapeados[$idUser] = $nomeUser;
            }
        }
    }

    // Busca a lista completa de logs organizados pelos mais recentes
    $query = "SELECT * FROM logs ORDER BY id DESC";
    $stmt = $pdo->query($query);
    $listaLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Erro ao carregar logs: " . $e->getMessage());
    $listaLogs = [];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trilha de Auditoria - Canal de Ética & Denúncias</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { 
            --bg: #f0fdf4; 
            --card-bg: #fff; 
            --txt-p: #111827; 
            --txt-s: #6b7280; 
            --border: #f3f4f6; 
        }
        .dark-theme { 
            --bg: #0b110c; 
            --card-bg: #121913; 
            --txt-p: #f3f4f6; 
            --txt-s: #9ca3af; 
            --border: #1e291f; 
        }
        
        body { 
            font-family: 'Inter', sans-serif; 
            background-color: var(--bg); 
            margin: 0; 
            padding: 30px; 
            color: var(--txt-p); 
            transition: 0.3s; 
        }
        
        .header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            background: var(--card-bg); 
            padding: 20px 30px; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.02); 
            margin-bottom: 30px; 
            border: 1px solid var(--border); 
        }
        
        .logo-container { 
            display: flex; 
            align-items: center; 
            gap: 20px; 
        }
        
        .logo-app { 
            height: 70px; 
        }
        
        .header h2 { 
            margin: 0; 
            font-size: 22px; 
            color: #166534; 
        }
        
        .header p { 
            margin: 5px 0 0 0; 
            font-size: 14px; 
            color: var(--txt-s); 
        }
        
        .btn-voltar { 
            color: white; 
            text-decoration: none; 
            background: #4b5563; 
            padding: 10px 20px; 
            border-radius: 8px; 
            font-size: 13px; 
            font-weight: 600; 
            transition: 0.2s;
        }
        
        .btn-voltar:hover { 
            background: #374151; 
        }

        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-size: 14px;
            font-weight: 500;
        }
        .alert-success { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background-color: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }

        .tabela-container { 
            background: var(--card-bg); 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.02); 
            border: 1px solid var(--border); 
            overflow: hidden; 
        }
        
        .tabela-header { 
            padding: 20px 30px; 
            border-bottom: 1px solid var(--border); 
        }
        
        .tabela-titulo { 
            margin: 0; 
            font-size: 16px; 
            font-weight: 600; 
        }
        
        table { 
            width: 100%; 
            border-collapse: collapse; 
        }
        
        th, td { 
            padding: 14px 25px; 
            text-align: left; 
        }
        
        th { 
            background-color: #166534; 
            color: white; 
            font-size: 12px; 
            text-transform: uppercase; 
            letter-spacing: 0.5px;
        }
        
        td { 
            border-bottom: 1px solid var(--border); 
            font-size: 14px; 
        }
        
        tr:hover { 
            background-color: rgba(22, 101, 52, 0.03); 
        }
        
        .badge-data { 
            background: #dcfce7; 
            padding: 4px 8px; 
            border-radius: 6px; 
            font-size: 11px; 
            font-weight: 700; 
            color: #166534; 
        }
        
        .badge-acao {
            background-color: #0284c7;
            color: white;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .text-muted-custom { 
            color: var(--txt-p); 
            font-size: 14px;
        }
        
        .btn-toggle-tema { 
            position: fixed; 
            bottom: 20px; 
            right: 20px; 
            width: 45px; 
            height: 45px; 
            border-radius: 50%; 
            background-color: #166534; 
            color: white; 
            border: none; 
            cursor: pointer; 
            font-size: 20px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            box-shadow: 0 4px 10px rgba(0,0,0,0.15); 
        }
    </style>
</head>
<body>
    <button id="btnTema" class="btn-toggle-tema">🌙</button>

    <div class="header">
        <div class="logo-container">
            <img src="assets/logo-placeholder.svg" alt="Logo" class="logo-app">
            <div>
                <h2>Trilha de Auditoria</h2>
                <p>Histórico completo de interações administrativas no ecossistema.</p>
            </div>
        </div>
        <div>
            <a href="admin.php" class="btn-voltar">Voltar ao Painel</a>
        </div>
    </div>

    <?php if(!empty($mensagem_sucesso)): ?>
        <div class="alert alert-success">✅ <?= htmlspecialchars($mensagem_sucesso) ?></div>
    <?php endif; ?>
    
    <?php if(!empty($erro_db)): ?>
        <div class="alert alert-danger">⚠️ <?= htmlspecialchars($erro_db) ?></div>
    <?php endif; ?>

    <div class="tabela-container">
        <div class="tabela-header">
            <h3 class="tabela-titulo">Registros de Segurança Ativos</h3>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th style="width: 8%;">ID</th>
                    <th style="width: 18%;">Data / Hora</th>
                    <th style="width: 20%;">Usuário Responsável</th>
                    <th style="width: 18%;">Ação</th>
                    <th>Descrição da Operação</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($listaLogs)): ?>
                    <?php foreach ($listaLogs as $log): ?>
                        <tr>
                            <td><strong>#<?= htmlspecialchars($log['id'] ?? '') ?></strong></td>
                            <td>
                                <span class="badge-data">
                                    <?php
                                    $dataExibicao = '---';
                                    foreach (['data_hora', 'data', 'created_at'] as $colunaData) {
                                        if (!empty($log[$colunaData])) {
                                            $dataExibicao = date('d/m/Y H:i:s', strtotime($log[$colunaData]));
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($dataExibicao);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <span style="color: #166534; font-weight: 600;">
                                    👤 <?php 
                                    $nomeExibicao = 'Admin / Sistema';
                                    foreach (['usuario_id', 'id_usuario', 'user_id'] as $colunaUser) {
                                        if (!empty($log[$colunaUser])) {
                                            $idLog = $log[$colunaUser];
                                            $nomeExibicao = $usuariosMapeados[$idLog] ?? "Usuário #$idLog";
                                            break;
                                        }
                                    }
                                    if ($nomeExibicao === 'Admin / Sistema' && !empty($log['usuario'])) {
                                        $nomeExibicao = $log['usuario'];
                                    }
                                    echo htmlspecialchars($nomeExibicao);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-acao">
                                    <?php
                                    $acaoExibicao = 'Ação';
                                    foreach (['acao', 'action'] as $colunaAcao) {
                                        if (!empty($log[$colunaAcao])) {
                                            $acaoExibicao = $log[$colunaAcao];
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($acaoExibicao);
                                    ?>
                                </span>
                            </td>
                            <td class="text-muted-custom">
                                <?php 
                                $textoExibicao = 'Sem descrição';
                                foreach (['descricao', 'detalhes', 'detalhe', 'mensagem', 'texto'] as $colunaTexto) {
                                    if (array_key_exists($colunaTexto, $log)) {
                                        $textoExibicao = $log[$colunaTexto];
                                        break;
                                    }
                                }
                                $textoLimpo = str_replace(['<strong>', '</strong>'], '', $textoExibicao);
                                echo htmlspecialchars($textoLimpo);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--txt-s); padding: 50px 0;">
                            Nenhuma atividade registrada na trilha de auditoria até o momento.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <script>
        const btnTema = document.getElementById("btnTema");
        const preferido = localStorage.getItem("tema_admin") || "light";
        
        if(preferido === "dark") { 
            document.body.classList.add("dark-theme"); 
            btnTema.innerText = "☀️"; 
        }
        
        btnTema.addEventListener("click", () => {
            document.body.classList.toggle("dark-theme");
            if(document.body.classList.contains("dark-theme")) {
                localStorage.setItem("tema_admin", "dark"); 
                btnTema.innerText = "☀️";
            } else {
                localStorage.setItem("tema_admin", "light"); 
                btnTema.innerText = "🌙";
            }
        });
    </script>
</body>
</html>