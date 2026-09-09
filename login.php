<?php
require __DIR__ . '/inc_sessao_segura.php';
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
            error_log("Erro ao salvar log no login: " . $e->getMessage());
        }
    }
}

if (isset($_GET['logout'])) {
    if (isset($_SESSION['usuario_nome'])) {
        // Mensagem limpa e padronizada com o nome do usuário
        registrarLog($pdo, 'Logout efetuado', "O usuário {$_SESSION['usuario_nome']} encerrou a sessão de forma ativa e voluntária.");
    }
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

if (isset($_SESSION['admin_logado'])) {
    header("Location: admin.php");
    exit();
}

$erro = "";

// ==========================================
// PROTEÇÃO CONTRA FORÇA BRUTA (limite por IP)
// ==========================================
function loginIpExcedeuLimite(string $ip, int $limite = 8, int $janelaSegundos = 900): bool {
    $dir = sys_get_temp_dir() . '/canal_etica_login_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $arquivo = $dir . '/' . hash('sha256', $ip) . '.json';

    $agora = time();
    $tentativas = [];

    if (is_file($arquivo)) {
        $conteudo = @file_get_contents($arquivo);
        $tentativas = json_decode($conteudo, true) ?: [];
    }

    $tentativas = array_values(array_filter($tentativas, fn($t) => ($agora - $t) < $janelaSegundos));

    if (count($tentativas) >= $limite) {
        return true;
    }

    $tentativas[] = $agora;
    @file_put_contents($arquivo, json_encode($tentativas), LOCK_EX);
    return false;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $usuario_input = trim($_POST['usuario'] ?? '');
    $senha_input   = $_POST['senha'] ?? '';
    $ip_cliente    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (loginIpExcedeuLimite($ip_cliente)) {
        $erro = "Muitas tentativas de acesso. Aguarde alguns minutos e tente novamente.";
    } else {
        try {
            $sql = "SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':usuario', $usuario_input);
            $stmt->execute();
            $user = $stmt->fetch();

            if ($user && password_verify($senha_input, $user['senha'])) {
                // Regenera o ID de sessão para prevenir fixação de sessão (session fixation)
                session_regenerate_id(true);

                $_SESSION['admin_logado']       = true;
                $_SESSION['usuario_id']         = $user['id'];
                $_SESSION['usuario_nome']       = $user['nome'];
                $_SESSION['usuario_login']      = $user['usuario'];
                $_SESSION['usuario_tipo']       = $user['nivel'];
                $_SESSION['pode_excluir']       = (int)$user['pode_excluir'];
                $_SESSION['unidade_permitida']  = isset($user['unidade_permitida']) ? $user['unidade_permitida'] : 'Todas';

                // Mensagem limpa de login
                registrarLog($pdo, 'Login efetuado', "O usuário {$_SESSION['usuario_nome']} logou-se no painel administrativo.");

                header("Location: admin.php");
                exit();
            } else {
                registrarLog($pdo, 'Tentativa de Login Falhou', "Tentativa inválida de acesso usando o termo: '{$usuario_input}'");
                $erro = "Usuário ou senha incorretos!";
            }
        } catch (PDOException $e) {
            error_log("Erro de login: " . $e->getMessage());
            $erro = "Erro interno. Tente novamente mais tarde.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Painel de Controle - Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            --card-bg: white;
            --txt-p: #111827;
            --txt-s: #6b7280;
            --border: #e5e7eb;
            --input-bg: #f9fafb;
        }
        .dark-theme {
            --bg: linear-gradient(135deg, #0b110c 0%, #121913 100%);
            --card-bg: #121913;
            --txt-p: #f3f4f6;
            --txt-s: #9ca3af;
            --border: #1e291f;
            --input-bg: #0b110c;
        }
        * { box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg); display: flex; height: 100vh; align-items: center; justify-content: center; margin: 0; color: var(--txt-p); transition: 0.3s; }
        .login-card { background: var(--card-bg); padding: 40px; border-radius: 20px; box-shadow: 0 15px 35px rgba(22, 101, 52, 0.08); width: 100%; max-width: 420px; text-align: center; border-top: 10px solid #166534; border-left: 1px solid var(--border); border-right: 1px solid var(--border); border-bottom: 1px solid var(--border); }
        .logo-login { height: 120px; margin-bottom: 20px; }
        h2 { color: #166534; margin: 0 0 5px 0; font-size: 24px; font-weight: 700; }
        .dark-theme h2 { color: #22c55e; }
        p.subtitulo { color: var(--txt-s); font-size: 14px; margin: 0 0 25px 0; }
        .form-group { margin-bottom: 20px; text-align: left; }
        label { display: block; font-size: 12px; font-weight: 600; color: var(--txt-p); margin-bottom: 8px; text-transform: uppercase; }
        input { width: 100%; padding: 14px 16px; border: 2px solid var(--border); border-radius: 10px; font-size: 15px; color: var(--txt-p); background-color: var(--input-bg); outline: none; transition: all 0.25s; }
        input:focus { border-color: #22c55e; background-color: var(--card-bg); box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.12); }
        .campo-senha { position: relative; }
        .campo-senha input { padding-right: 46px; }
        .btn-toggle-senha {
            position: absolute; top: 50%; right: 6px; transform: translateY(-50%);
            width: 34px; height: 34px; padding: 0; margin: 0;
            display: flex; align-items: center; justify-content: center;
            background: transparent; border: none; border-radius: 8px;
            color: var(--txt-s); cursor: pointer; box-shadow: none;
        }
        .btn-toggle-senha:hover { background: rgba(34, 197, 94, 0.12); color: #22c55e; transform: translateY(-50%); }
        .btn-toggle-senha svg { width: 20px; height: 20px; }
        .btn-toggle-senha .icone-fechado { display: none; }
        .btn-toggle-senha.ativo .icone-aberto { display: none; }
        .btn-toggle-senha.ativo .icone-fechado { display: block; }
        button { width: 100%; padding: 16px; background: linear-gradient(135deg, #166534 0%, #15803d 100%); color: white; border: none; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; box-shadow: 0 4px 12px rgba(22, 101, 52, 0.25); transition: all 0.3s ease; margin-top: 10px; }
        button:hover { transform: translateY(-2px); }
        .alerta-erro { background-color: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; padding: 12px; border-radius: 10px; font-size: 14px; font-weight: 500; margin-bottom: 20px; }
        .btn-toggle-tema { position: fixed; bottom: 20px; right: 20px; width: 45px; height: 45px; border-radius: 50%; background-color: #166534; color: white; border: none; cursor: pointer; font-size: 20px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 10px rgba(0,0,0,0.15); z-index: 1000; }
    </style>
</head>
<body>
    <button id="btnTema" class="btn-toggle-tema">🌙</button>

    <div class="login-card">
        <img src="assets/logo-placeholder.svg" alt="Logo" class="logo-login">
        <h2>Painel de Controle</h2>
        <p class="subtitulo">Acesso restrito à gestão de compliance</p>

        <?php if(!empty($erro)): ?>
            <div class="alerta-erro">⚠️ <?= $erro ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Usuário</label>
                <input type="text" name="usuario" placeholder="Digite seu usuário" required autocomplete="off">
            </div>
            <div class="form-group">
                <label>Senha</label>
                <div class="campo-senha">
                    <input type="password" id="campoSenha" name="senha" placeholder="Digite sua senha" required>
                    <button type="button" id="btnToggleSenha" class="btn-toggle-senha" aria-label="Mostrar senha" aria-pressed="false">
                        <svg class="icone-aberto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="icone-fechado" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.6 18.6 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                            <line x1="1" y1="1" x2="23" y2="23"></line>
                        </svg>
                    </button>
                </div>
            </div>
            <button type="submit">Entrar no Sistema</button>
        </form>
    </div>

    <script>
        const btnTema = document.getElementById("btnTema");
        const preferido = localStorage.getItem("tema_login") || "light";
        if(preferido === "dark") { document.body.classList.add("dark-theme"); btnTema.innerText = "☀️"; }
        btnTema.addEventListener("click", () => {
            document.body.classList.toggle("dark-theme");
            if(document.body.classList.contains("dark-theme")) {
                localStorage.setItem("tema_login", "dark"); btnTema.innerText = "☀️";
            } else {
                localStorage.setItem("tema_login", "light"); btnTema.innerText = "🌙";
            }
        });

        // Mostrar/ocultar senha
        const campoSenha = document.getElementById("campoSenha");
        const btnToggleSenha = document.getElementById("btnToggleSenha");
        btnToggleSenha.addEventListener("click", () => {
            const visivel = campoSenha.type === "text";
            campoSenha.type = visivel ? "password" : "text";
            btnToggleSenha.classList.toggle("ativo", !visivel);
            btnToggleSenha.setAttribute("aria-pressed", String(!visivel));
            btnToggleSenha.setAttribute("aria-label", visivel ? "Mostrar senha" : "Ocultar senha");
        });
    </script>
</body>
</html>