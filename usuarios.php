<?php
require __DIR__ . '/inc_sessao_segura.php';

// TRAVA DE SEGURANÇA: Apenas administradores entram
if (!isset($_SESSION['admin_logado']) || $_SESSION['usuario_tipo'] !== 'admin') {
    header("Location: login.php");
    exit();
}

require 'conexao.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_ok = isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);

$niveis_validos    = ['admin', 'auditor'];
$unidades_permitidas_validas = ['Todas', 'Unidade 1', 'Unidade 2', 'Unidade 3', 'Unidade 4'];

$msg = '';

// ==========================================
// PROCESSAMENTO: CADASTRAR NOVO USUÁRIO UNIFICADO
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cadastrar_usuario'])) {
  if (!$csrf_ok) {
    $msg = "<div class='alert error'>❌ <strong>Erro de Segurança!</strong> Requisição inválida ou expirada. Recarregue a página.</div>";
  } else {
    $nome = trim($_POST['nome']);
    $usuario = trim($_POST['usuario']);
    $senha_plana = (string)($_POST['senha'] ?? '');
    $email_alerta = trim($_POST['email_alerta']);
    $unidade_permitida = in_array($_POST['unidade_permitida'] ?? '', $unidades_permitidas_validas, true) ? $_POST['unidade_permitida'] : 'Todas';
    $nivel = in_array($_POST['nivel'] ?? '', $niveis_validos, true) ? $_POST['nivel'] : 'auditor';
    $pode_excluir = isset($_POST['pode_excluir']) ? 1 : 0;

    if (strlen($senha_plana) < 8) {
        $msg = "<div class='alert error'>❌ <strong>Erro!</strong> A senha deve ter no mínimo 8 caracteres.</div>";
    } else {
    $senha = password_hash($senha_plana, PASSWORD_DEFAULT);

    $stmtCheck = $pdo->prepare("SELECT nome, usuario, email_alerta FROM usuarios WHERE nome = :nome OR usuario = :usuario OR email_alerta = :email_alerta");
    $stmtCheck->execute([':nome' => $nome, ':usuario' => $usuario, ':email_alerta' => $email_alerta]);
    $duplicado = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($duplicado) {
        if (strcasecmp($duplicado['usuario'], $usuario) == 0) {
            $msg = "<div class='alert error'>❌ <strong>Erro!</strong> O login <b>" . htmlspecialchars($usuario) . "</b> já está em uso por outro usuário.</div>";
        } elseif (strcasecmp($duplicado['email_alerta'], $email_alerta) == 0) {
            $msg = "<div class='alert error'>❌ <strong>Erro!</strong> O e-mail <b>" . htmlspecialchars($email_alerta) . "</b> já está cadastrado no sistema.</div>";
        } else {
            $msg = "<div class='alert error'>❌ <strong>Erro!</strong> O nome <b>" . htmlspecialchars($nome) . "</b> já está cadastrado.</div>";
        }
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO usuarios (nome, usuario, senha, email_alerta, unidade_permitida, nivel, pode_excluir) VALUES (:nome, :usuario, :senha, :email_alerta, :unidade_permitida, :nivel, :pode_excluir)");
            $stmt->execute([
                ':nome' => $nome, ':usuario' => $usuario, ':senha' => $senha,
                ':email_alerta' => $email_alerta, ':unidade_permitida' => $unidade_permitida,
                ':nivel' => $nivel, ':pode_excluir' => $pode_excluir
            ]);

            // Gravação do Log
            registrarLog($pdo, 'Usuário Cadastrado', "Criado usuário: '{$nome}' (Login: '{$usuario}', Permissão: '{$unidade_permitida}', Tipo: '{$nivel}')");

            $msg = "<div class='alert success'>✅ <strong>Sucesso!</strong> Usuário e configurações de alerta cadastrados com sucesso.</div>";
        } catch (PDOException $e) {
            error_log("Erro ao cadastrar usuário: " . $e->getMessage());
            $msg = "<div class='alert error'>❌ <strong>Erro!</strong> Não foi possível cadastrar o usuário.</div>";
        }
    }
    }
  }
}

// ==========================================
// PROCESSAMENTO: EDITAR USUÁRIO VIA MODAL
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['editar_usuario'])) {
  if (!$csrf_ok) {
    $msg = "<div class='alert error'>❌ <strong>Erro de Segurança!</strong> Requisição inválida ou expirada. Recarregue a página.</div>";
  } else {
    $id = (int)$_POST['id_usuario'];
    $nome = trim($_POST['nome']);
    $usuario = trim($_POST['usuario']);
    $email_alerta = trim($_POST['email_alerta']);
    $unidade_permitida = in_array($_POST['unidade_permitida'] ?? '', $unidades_permitidas_validas, true) ? $_POST['unidade_permitida'] : 'Todas';
    $nivel = in_array($_POST['nivel'] ?? '', $niveis_validos, true) ? $_POST['nivel'] : 'auditor';
    $pode_excluir = isset($_POST['pode_excluir']) ? 1 : 0;
    $nova_senha = (string)($_POST['nova_senha'] ?? '');

    if ($nova_senha !== '' && strlen($nova_senha) < 8) {
        $msg = "<div class='alert error'>❌ <strong>Erro!</strong> A nova senha deve ter no mínimo 8 caracteres.</div>";
    } else {

    $stmtCheck = $pdo->prepare("SELECT nome, usuario, email_alerta FROM usuarios WHERE (nome = :nome OR usuario = :usuario OR email_alerta = :email_alerta) AND id != :id");
    $stmtCheck->execute([':nome' => $nome, ':usuario' => $usuario, ':email_alerta' => $email_alerta, ':id' => $id]);
    $duplicado = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($duplicado) {
        if (strcasecmp($duplicado['usuario'], $usuario) == 0) {
            $msg = "<div class='alert error'>❌ <strong>Erro na Edição!</strong> O login <b>" . htmlspecialchars($usuario) . "</b> já pertence a outra pessoa.</div>";
        } elseif (strcasecmp($duplicado['email_alerta'], $email_alerta) == 0) {
            $msg = "<div class='alert error'>❌ <strong>Erro na Edição!</strong> O e-mail <b>" . htmlspecialchars($email_alerta) . "</b> já pertence a outra pessoa.</div>";
        } else {
            $msg = "<div class='alert error'>❌ <strong>Erro na Edição!</strong> O nome <b>" . htmlspecialchars($nome) . "</b> já pertence a outra pessoa.</div>";
        }
    } else {
        try {
            if ($nova_senha !== '') {
                $senha = password_hash($nova_senha, PASSWORD_DEFAULT);
                $sql = "UPDATE usuarios SET nome = :nome, usuario = :usuario, senha = :senha, email_alerta = :email_alerta, unidade_permitida = :unidade_permitida, nivel = :nivel, pode_excluir = :pode_excluir WHERE id = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->bindParam(':senha', $senha);
            } else {
                $sql = "UPDATE usuarios SET nome = :nome, usuario = :usuario, email_alerta = :email_alerta, unidade_permitida = :unidade_permitida, nivel = :nivel, pode_excluir = :pode_excluir WHERE id = :id";
                $stmt = $pdo->prepare($sql);
            }

            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':usuario', $usuario);
            $stmt->bindParam(':email_alerta', $email_alerta);
            $stmt->bindParam(':unidade_permitida', $unidade_permitida);
            $stmt->bindParam(':nivel', $nivel);
            $stmt->bindParam(':pode_excluir', $pode_excluir, PDO::PARAM_INT);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);

            $stmt->execute();

            // Gravação do Log
            registrarLog($pdo, 'Usuário Editado', "Editado usuário ID {$id}: '{$nome}' (Login: '{$usuario}', Unidade: '{$unidade_permitida}')");

            $msg = "<div class='alert success'>✅ <strong>Sucesso!</strong> Informações do usuário atualizadas.</div>";
        } catch (PDOException $e) {
            error_log("Erro ao editar usuário: " . $e->getMessage());
            $msg = "<div class='alert error'>❌ <strong>Erro!</strong> Não foi possível atualizar o usuário.</div>";
        }
    }
    }
  }
}

// ==========================================
// PROCESSAMENTO: EXCLUIR USUÁRIO
// (POST + CSRF: exclusão é uma ação destrutiva e irreversível)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['excluir_usuario']) && $csrf_ok) {
    $id_del = (int)$_POST['excluir_usuario'];
    if ($id_del != $_SESSION['usuario_id']) {
        // Pega as informações antes de remover para gravar no log de forma clara
        $stmt_busca = $pdo->prepare("SELECT nome, usuario FROM usuarios WHERE id = :id LIMIT 1");
        $stmt_busca->execute([':id' => $id_del]);
        $usuario_excluido = $stmt_busca->fetch();

        $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id = :id");
        $stmt->bindParam(':id', $id_del, PDO::PARAM_INT);
        $stmt->execute();

        if ($usuario_excluido) {
            registrarLog($pdo, 'Usuário Excluído', "Removido usuário ID {$id_del}: '{$usuario_excluido['nome']}' (Login: '{$usuario_excluido['usuario']}')");
        }

        header("Location: usuarios.php?msg=user_del");
        exit();
    } else {
        $msg = "<div class='alert error'>❌ <strong>Atenção:</strong> Você não pode excluir a sua própria conta!</div>";
    }
}

if (isset($_GET['msg']) && $_GET['msg'] == 'user_del') {
    $msg = "<div class='alert success'>✅ Usuário removido com sucesso.</div>";
}

$usuarios_lista = $pdo->query("SELECT * FROM usuarios ORDER BY nome ASC")->fetchAll();
$unidades_disponiveis = ['Todas', 'Unidade 1', 'Unidade 2', 'Unidade 3', 'Unidade 4'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações do Sistema - Canal de Ética & Denúncias</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --bg: #f0fdf4; --card-bg: #ffffff; --txt-p: #111827; --txt-s: #6b7280; --border: #f3f4f6; --primary: #166534; --primary-hover: #15803d; --danger: #ef4444; --danger-hover: #dc2626; --input-bg: #f8fafc; --modal-overlay: rgba(0,0,0,0.5); }
        .dark-theme { --bg: #0b110c; --card-bg: #121913; --txt-p: #f3f4f6; --txt-s: #9ca3af; --border: #1e291f; --input-bg: #0b110c; --modal-overlay: rgba(0,0,0,0.8); }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg); margin: 0; padding: 40px; color: var(--txt-p); transition: 0.3s; }
        .header { display: flex; justify-content: space-between; align-items: center; background: var(--card-bg); padding: 25px 35px; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.03); margin-bottom: 30px; border: 1px solid var(--border); }
        .header-title { display: flex; align-items: center; gap: 15px; }
        .header-icon { background: #dcfce7; color: var(--primary); padding: 10px; border-radius: 10px; font-size: 24px; }
        .dark-theme .header-icon { background: #1e291f; color: #22c55e; }
        .header h2 { margin: 0; font-size: 24px; color: var(--primary); font-weight: 700; }
        .dark-theme .header h2 { color: #22c55e; }
        .header p { margin: 4px 0 0 0; color: var(--txt-s); font-size: 14px; }
        .btn-voltar { background-color: var(--primary); color: white; padding: 12px 24px; border-radius: 10px; text-decoration: none; font-size: 14px; font-weight: 600; transition: 0.2s; border: none; }
        .btn-voltar:hover { background-color: var(--primary-hover); transform: translateY(-1px); }
        .dashboard-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 30px; align-items: start; }
        @media (max-width: 1000px) { .dashboard-grid { grid-template-columns: 1fr; } }
        .card { background: var(--card-bg); border-radius: 16px; border: 1px solid var(--border); box-shadow: 0 10px 25px rgba(0,0,0,0.03); overflow: hidden; display: flex; flex-direction: column; }
        .card-header { background: var(--input-bg); padding: 20px 25px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .card-header h3 { margin: 0; color: var(--primary); font-size: 18px; display: flex; align-items: center; gap: 10px; }
        .dark-theme .card-header h3 { color: #22c55e; }
        .card-body { padding: 25px; flex: 1; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 8px; color: var(--txt-p); }
        .form-group input, .form-group select { width: 100%; padding: 12px 15px; border-radius: 10px; border: 1px solid var(--border); font-family: 'Inter'; font-size: 14px; box-sizing: border-box; transition: 0.2s; background: var(--input-bg); color: var(--txt-p); }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary); outline: none; background: var(--card-bg); box-shadow: 0 0 0 3px rgba(22, 101, 52, 0.1); }
        .checkbox-container { display: flex; align-items: center; gap: 12px; background: var(--input-bg); padding: 15px; border-radius: 10px; border: 1px dashed var(--border); margin-bottom: 20px; cursor: pointer; }
        .checkbox-container input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; accent-color: var(--primary); }
        .checkbox-container span { font-size: 13px; font-weight: 500; color: var(--txt-p); cursor: pointer; margin: 0; }
        .btn-submit { display: inline-flex; justify-content: center; align-items: center; gap: 8px; width: 100%; background-color: var(--primary); color: white; padding: 14px; border-radius: 10px; border: none; font-size: 15px; font-weight: 600; cursor: pointer; transition: 0.2s; }
        .btn-submit:hover { background-color: var(--primary-hover); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(22, 101, 52, 0.2); }
        .btn-excluir { background-color: #fef2f2; color: var(--danger); padding: 8px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; text-decoration: none; transition: 0.2s; border: 1px solid #fecaca; }
        .btn-excluir:hover { background-color: var(--danger); color: white; }
        .btn-editar { background-color: #e0f2fe; color: #0369a1; padding: 8px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer; border: 1px solid #bae6fd; display: inline-block; transition: 0.2s; }
        .btn-editar:hover { background-color: #0369a1; color: white; }
        .dark-theme .btn-editar { background-color: #082f49; color: #38bdf8; border-color: #0c4a6e; }
        .table-wrapper { overflow-x: auto; border-radius: 10px; border: 1px solid var(--border); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 14px 20px; text-align: left; font-size: 14px; }
        th { background-color: var(--input-bg); color: var(--txt-s); font-size: 12px; text-transform: uppercase; border-bottom: 1px solid var(--border); font-weight: 600; letter-spacing: 0.5px; }
        td { border-bottom: 1px solid var(--border); vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background-color: var(--input-bg); }
        .acoes-flex { display: flex; gap: 8px; justify-content: flex-end; }
        .badge { padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-block; }
        .badge-admin { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-auditor { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .badge-unidade { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; margin-top: 4px;}
        .dark-theme .badge-auditor { background: #1e293b; color: #94a3b8; border-color: #334155; }
        .dark-theme .badge-unidade { background: #082f49; color: #38bdf8; border-color: #0c4a6e; }
        .alert { padding: 16px 20px; border-radius: 12px; margin-bottom: 25px; font-size: 15px; display: flex; align-items: center; gap: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.02); }
        .alert.success { background-color: #dcfce7; color: #14532d; border: 1px solid #bbf7d0; }
        .alert.error { background-color: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
        .btn-toggle-tema { position: fixed; bottom: 20px; right: 20px; width: 45px; height: 45px; border-radius: 50%; background-color: #166534; color: white; border: none; cursor: pointer; font-size: 20px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(0,0,0,0.15); z-index: 1000; }
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: var(--modal-overlay); align-items: center; justify-content: center; backdrop-filter: blur(3px); }
        .modal-content { background: var(--card-bg); width: 100%; max-width: 600px; border-radius: 16px; border: 1px solid var(--border); box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); overflow: hidden; animation: slideIn 0.2s ease-out; }
        .modal-header { background: var(--input-bg); padding: 20px 25px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .modal-header h3 { margin: 0; font-size: 18px; color: var(--primary); }
        .dark-theme .modal-header h3 { color: #22c55e; }
        .close-modal { background: none; border: none; font-size: 24px; color: var(--txt-s); cursor: pointer; display: flex; align-items: center; padding: 0; }
        .close-modal:hover { color: var(--danger); }
        .modal-body { padding: 25px; max-height: 75vh; overflow-y: auto; }
        @keyframes slideIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

        /* ---------- RESPONSIVO / MOBILE ---------- */
        @media (max-width: 700px) {
            body { padding: 16px; padding-bottom: 90px; }
            .header { flex-direction: column; align-items: flex-start; gap: 16px; padding: 20px; }
            .btn-voltar { align-self: stretch; text-align: center; }
            .form-row { grid-template-columns: 1fr; gap: 0; }
            .card-body { padding: 18px; }
            .card-header { padding: 16px 18px; }
            .acoes-flex { justify-content: flex-start; flex-wrap: wrap; }
            .modal { padding: 16px; box-sizing: border-box; }
            .modal-content { max-width: 100%; }
            .modal-body { padding: 18px; }
        }
    </style>
</head>
<body>
    <button id="btnTema" class="btn-toggle-tema">🌙</button>

    <div class="header">
        <div class="header-title">
            <div class="header-icon">⚙️</div>
            <div>
                <h2>Gestão de Acessos e Notificações</h2>
                <p>Gerencie o cadastro de usuários, senhas, e-mails de alerta e unidades responsáveis.</p>
            </div>
        </div>
        <a href="admin.php" class="btn-voltar">⬅ Voltar ao Painel</a>
    </div>

    <?= $msg ?>

    <div class="dashboard-grid">
        <!-- FORMULÁRIO DE CADASTRO -->
        <div class="card">
            <div class="card-header">
                <h3>👤 Adicionar Novo Usuário</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="usuarios.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="cadastrar_usuario" value="1">
                    <div class="form-group">
                        <label>Nome Completo</label>
                        <input type="text" name="nome" required placeholder="Ex: João da Silva">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome de Login</label>
                            <input type="text" name="usuario" required placeholder="Ex: joao.silva">
                        </div>
                        <div class="form-group">
                            <label>Senha de Acesso</label>
                            <input type="password" name="senha" required minlength="8" placeholder="Mínimo 8 caracteres">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>E-mail para Alertas (Notificações)</label>
                        <input type="email" name="email_alerta" required placeholder="exemplo@suaempresa.com.br">
                    </div>
                    <div class="form-group">
                        <label>Unidade Permitida / Monitorada</label>
                        <select name="unidade_permitida" required>
                            <?php foreach($unidades_disponiveis as $un): ?>
                                <option value="<?= $un ?>"><?= $un ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Nível de Acesso no Sistema</label>
                        <select name="nivel" required>
                            <option value="auditor">Auditor / Coordenador (Visão restrita)</option>
                            <option value="admin">Administrador (Acesso e edições totais)</option>
                        </select>
                    </div>
                    </label>
                    <button type="submit" class="btn-submit">➕ Criar Conta e Alerta</button>
                </form>
            </div>
        </div>

        <!-- TABELA DE USUÁRIOS -->
        <div class="card">
            <div class="card-header">
                <h3>👥 Cadastros Ativos e Integrações</h3>
            </div>
            <div class="card-body" style="padding: 15px;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Identificação</th>
                                <th>Alerta e Unidade</th>
                                <th>Permissões</th>
                                <th style="text-align: right;">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($usuarios_lista as $u): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: 600; color: var(--txt-p); margin-bottom: 4px;"><?= htmlspecialchars($u['nome']) ?></div>
                                    <div style="font-size: 12px; color: var(--txt-s);">Login: <?= htmlspecialchars($u['usuario']) ?></div>
                                </td>
                                <td>
                                    <div style="font-size: 13px; font-weight: 500;"><?= htmlspecialchars(isset($u['email_alerta']) ? $u['email_alerta'] : 'Não definido') ?></div>
                                    <div class="badge badge-unidade"><?= htmlspecialchars(isset($u['unidade_permitida']) ? $u['unidade_permitida'] : 'Todas') ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $u['nivel'] == 'admin' ? 'badge-admin' : 'badge-auditor' ?>">
                                        <?= $u['nivel'] == 'admin' ? '🛡️ Admin' : '👁️ Auditor' ?>
                                    </span>
                                    <?php if($u['pode_excluir'] == 1): ?>
                                        <div style="font-size: 11px; color: #dc2626; margin-top: 5px; font-weight: 600;">⚠️ Pode Excluir</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <!-- CORREÇÃO: Blindagem de dados do usuário via Data Attributes no HTML5 -->
                                    <div class="acoes-flex">
                                        <button type="button" class="btn-editar" 
                                                data-id="<?= $u['id'] ?>"
                                                data-nome="<?= htmlspecialchars($u['nome'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-usuario="<?= htmlspecialchars($u['usuario'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-email="<?= htmlspecialchars($u['email_alerta'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-unidade="<?= htmlspecialchars($u['unidade_permitida'] ?? 'Todas', ENT_QUOTES, 'UTF-8') ?>"
                                                data-nivel="<?= htmlspecialchars($u['nivel'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-excluir="<?= $u['pode_excluir'] ?>"
                                                onclick="abrirModalPorElemento(this)">🔍 Especificar</button>
                                        
                                        <?php if ($u['id'] != $_SESSION['usuario_id']): ?>
                                            <form method="POST" action="usuarios.php" style="display:inline;margin:0;" onsubmit="return confirm('Excluir este usuário permanentemente?')">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="excluir_usuario" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn-excluir" style="border:1px solid #fecaca;">Remover</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL DE ESPECIFICAÇÃO -->
    <div id="modalUser" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>🔍 Especificações do Usuário</h3>
                <button type="button" class="close-modal" onclick="fecharModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" action="usuarios.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="editar_usuario" value="1">
                    <input type="hidden" id="edit_id" name="id_usuario">
                    
                    <div class="form-group">
                        <label>Nome Completo</label>
                        <input type="text" id="edit_nome" name="nome" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome de Login</label>
                            <input type="text" id="edit_usuario" name="usuario" required>
                        </div>
                        <div class="form-group">
                            <label>Nova Senha (deixe em branco para manter)</label>
                            <input type="password" name="nova_senha" minlength="8" placeholder="Mínimo 8 caracteres">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>E-mail para Alertas</label>
                            <input type="email" id="edit_email" name="email_alerta" required>
                        </div>
                        <div class="form-group">
                            <label>Unidade</label>
                            <select id="edit_unidade" name="unidade_permitida" required>
                                <?php foreach($unidades_disponiveis as $un): ?>
                                    <option value="<?= $un ?>"><?= $un ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Nível de Acesso</label>
                        <select id="edit_nivel" name="nivel" required>
                            <option value="auditor">Auditor / Coordenador</option>
                            <option value="admin">Administrador</option>
                        </select>
                    </div>
                    <label class="checkbox-container">
                        <input type="checkbox" id="edit_pode_excluir" name="pode_excluir" value="1">
                        <span>Permitir exclusão permanente de relatos?</span>
                    </label>
                    <button type="submit" class="btn-submit" style="background-color: #0369a1;">💾 Salvar Alterações</button>
                </form>
            </div>
        </div>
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

        const modal = document.getElementById("modalUser");

        // CORREÇÃO: Função unificada e livre de erros de aspas/quebras de JS
        function abrirModalPorElemento(elemento) {
            const id = elemento.getAttribute('data-id');
            const nome = elemento.getAttribute('data-nome');
            const usuario = elemento.getAttribute('data-usuario');
            const email = elemento.getAttribute('data-email');
            const unidade = elemento.getAttribute('data-unidade');
            const nivel = elemento.getAttribute('data-nivel');
            const pode_excluir = elemento.getAttribute('data-excluir');

            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nome').value = nome;
            document.getElementById('edit_usuario').value = usuario;
            document.getElementById('edit_email').value = email;
            document.getElementById('edit_unidade').value = unidade;
            document.getElementById('edit_nivel').value = nivel;
            document.getElementById('edit_pode_excluir').checked = (pode_excluir == 1);
            
            modal.style.display = "flex";
        }

        function fecharModal() { modal.style.display = "none"; }
        window.onclick = function(event) { if (event.target == modal) { fecharModal(); } }
    </script>
</body>
</html>