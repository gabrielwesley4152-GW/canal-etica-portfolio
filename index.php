<?php
require __DIR__ . '/inc_sessao_segura.php';

// Define o fuso horário correto para a trava do backend funcionar perfeitamente
date_default_timezone_set('America/Maceio');

require 'conexao.php';

// Ativando os namespaces do PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Incluindo os arquivos da biblioteca localizados na sua pasta "src"
require 'src/Exception.php';
require 'src/PHPMailer.php';
require 'src/SMTP.php';

// ==============================================================
// 0. HEADERS DE SEGURANÇA (CORRIGIDO: liberado script-src inline)
// ==============================================================
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self' 'unsafe-inline';");

// ==============================================================
// FUNÇÕES AUXILIARES ANTI-BOT (IP + RATE LIMIT EM ARQUIVO)
// ==============================================================

function obterIpCliente(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function ipExcedeuLimite(string $ip, int $limite = 5, int $janelaSegundos = 3600): bool {
    $dir = sys_get_temp_dir() . '/canal_etica_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $arquivo = $dir . '/' . hash('sha256', $ip) . '.json';

    $agora = time();
    $envios = [];

    if (is_file($arquivo)) {
        $conteudo = @file_get_contents($arquivo);
        $envios = json_decode($conteudo, true) ?: [];
    }

    $envios = array_values(array_filter($envios, fn($t) => ($agora - $t) < $janelaSegundos));

    if (count($envios) >= $limite) {
        return true;
    }

    $envios[] = $agora;
    @file_put_contents($arquivo, json_encode($envios), LOCK_EX);
    return false;
}

// ==============================================================
// TOKEN CSRF + CARIMBO DE TEMPO DE CARREGAMENTO DO FORMULÁRIO
// ==============================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['form_carregado_em'] = time();
}

$mensagem = "";
$sucesso = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $token_valido = isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);

    $tempo_preenchimento = time() - ($_SESSION['form_carregado_em'] ?? time());
    $preenchimento_muito_rapido = $tempo_preenchimento < 3;

    if (!$token_valido) {
        $mensagem = "⚠️ Sua sessão expirou. Por favor, recarregue a página e tente novamente.";
        $sucesso = false;
    } elseif (!empty($_POST['website'])) {
        $mensagem = "✅ Sua denúncia foi enviada com sucesso e será analisada com total sigilo.";
        $sucesso = true;
    } elseif ($preenchimento_muito_rapido) {
        $mensagem = "✅ Sua denúncia foi enviada com sucesso e será analisada com total sigilo.";
        $sucesso = true;
    } else {
        $ip_cliente = obterIpCliente();

        if (ipExcedeuLimite($ip_cliente, 5, 3600)) {
            $mensagem = "⚠️ Limite de envios atingido para este endereço. Tente novamente mais tarde.";
            $sucesso = false;
        } else {
            $unidade          = trim($_POST['unidade'] ?? '');
            $data_ocorrido    = trim($_POST['data_ocorrido'] ?? '');
            $horario_ocorrido = trim($_POST['horario_ocorrido'] ?? '');
            $descricao        = trim($_POST['descricao'] ?? '');

            $unidades_validas = ['Unidade 1', 'Unidade 2', 'Unidade 3', 'Unidade 4'];
            $tamanho_descricao = mb_strlen($descricao);

            if (isset($_SESSION['ultimo_envio']) && (time() - $_SESSION['ultimo_envio']) < 60) {
                $mensagem = "⚠️ Por segurança, aguarde 1 minuto entre os envios de relatos.";
                $sucesso = false;
            }
            elseif (!in_array($unidade, $unidades_validas)) {
                $mensagem = "❌ Erro! A unidade selecionada é inválida.";
                $sucesso = false;
            }
            elseif ($tamanho_descricao < 20) {
                $mensagem = "❌ Erro! Por favor, descreva o ocorrido com mais detalhes (mínimo 20 caracteres).";
                $sucesso = false;
            } elseif ($tamanho_descricao > 5000) {
                $mensagem = "❌ Erro! O relato excede o limite de 5000 caracteres.";
                $sucesso = false;
            } else {
                $data_informada = strtotime("$data_ocorrido $horario_ocorrido");
                $data_minima    = strtotime('1948-01-01 00:00:00');
                $data_atual     = time();

                if ($data_informada === false) {
                    $mensagem = "❌ Erro! Data ou horário inválidos.";
                    $sucesso = false;
                } elseif ($data_informada < $data_minima) {
                    $mensagem = "❌ Erro! A data da ocorrência não pode ser anterior a 1948.";
                    $sucesso = false;
                } elseif ($data_informada > $data_atual) {
                    $mensagem = "❌ Erro! A data e hora da ocorrência não podem estar no futuro.";
                    $sucesso = false;
                } else {
                    try {
                        $sql = "INSERT INTO denuncias (unidade, data_ocorrido, horario_ocorrido, descricao) 
                                VALUES (:unidade, :data_ocorrido, :horario_ocorrido, :descricao)";

                        $stmt = $pdo->prepare($sql);
                        $stmt->bindParam(':unidade', $unidade);
                        $stmt->bindParam(':data_ocorrido', $data_ocorrido);
                        $stmt->bindParam(':horario_ocorrido', $horario_ocorrido);
                        $stmt->bindParam(':descricao', $descricao);

                        if ($stmt->execute()) {
                            $id_inserido = $pdo->lastInsertId();

                            $_SESSION['ultimo_envio'] = time();
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                            $mensagem = "✅ Sua denúncia foi enviada com sucesso e será analisada com total sigilo.";
                            $sucesso = true;

                            registrarLog($pdo, 'Novo Relato Recebido', "Protocolo: #{$id_inserido} | Unidade: {$unidade}");

                            $stmt_emails = $pdo->prepare("SELECT DISTINCT email_alerta FROM usuarios WHERE (unidade_permitida = :unidade OR unidade_permitida = 'Todas') AND email_alerta IS NOT NULL AND email_alerta != ''");
                            $stmt_emails->bindParam(':unidade', $unidade);
                            $stmt_emails->execute();
                            $destinatarios = $stmt_emails->fetchAll(PDO::FETCH_COLUMN);

                            if (!empty($destinatarios)) {
                                $mail = new PHPMailer(true);
                                try {
                                    $mail->isSMTP();
                                    $mail->Host       = getenv('SMTP_HOST');
                                    $mail->SMTPAuth   = true;
                                    $mail->Username   = getenv('SMTP_USER');
                                    $mail->Password   = getenv('SMTP_PASS');
                                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                                    $mail->Port       = 465;
                                    $mail->CharSet    = 'UTF-8';

                                    $mail->setFrom(getenv('SMTP_USER'), 'Canal de Ética');

                                    foreach ($destinatarios as $destino) {
                                        $mail->addAddress($destino);
                                    }

                                    $unidade_safe = htmlspecialchars($unidade, ENT_QUOTES, 'UTF-8');
                                    $data_safe    = date('d/m/Y', strtotime($data_ocorrido));
                                    $hora_safe    = date('H:i', strtotime($horario_ocorrido));

                                    $mail->isHTML(true);
                                    $mail->Subject = '⚠️ ALERTA: Nova Denúncia Registrada - Unidade ' . $unidade_safe;
                                    $mail->Body    = "
                                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                                            <h2 style='color: #006600;'>Nova Denúncia Recebida</h2>
                                            <p>Uma nova ocorrência foi registrada no Canal de Ética da empresa.</p>
                                            <hr style='border: 0; border-top: 1px solid #eee;'>
                                            <p><strong>Unidade afetada:</strong> {$unidade_safe}</p>
                                            <p><strong>Data aproximada do fato:</strong> {$data_safe} às {$hora_safe}</p>
                                            <hr style='border: 0; border-top: 1px solid #eee;'>
                                            <p style='color: #666; font-size: 13px;'>Acesse o painel administrativo para ler o relato detalhado com segurança.</p>
                                        </div>
                                    ";

                                    $mail->send();

                                    $emails_string = implode(", ", $destinatarios);
                                    $stmt_update_email = $pdo->prepare("UPDATE denuncias SET emails_alertados = :emails WHERE id = :id");
                                    $stmt_update_email->execute([':emails' => $emails_string, ':id' => $id_inserido]);

                                    registrarLog($pdo, 'Alerta de E-mail Enviado', "Disparo realizado para: {$emails_string} (Relato #{$id_inserido})");

                                } catch (Exception $e) {
                                    error_log("Falha ao enviar e-mail de alerta: " . $mail->ErrorInfo);
                                    registrarLog($pdo, 'Falha de E-mail (Alerta)', "Erro ao tentar notificar destinatários da unidade {$unidade} sobre o relato #{$id_inserido}. Detalhes técnicos: " . $mail->ErrorInfo);
                                }
                            }
                        } else {
                            $mensagem = "Erro ao enviar a denúncia. Tente novamente.";
                        }
                    } catch (PDOException $e) {
                        $mensagem = "Erro no sistema. Tente novamente mais tarde.";
                        error_log("Erro PDO ao salvar denúncia: " . $e->getMessage());
                    }
                }
            }
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Canal de Ética & Denúncias</title>
    
    <link rel="icon" type="image/svg+xml" href="assets/logo-placeholder.svg">
    <link rel="apple-touch-icon" href="assets/logo-placeholder.svg">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <script>
        // EVITA O PISCAR DE TELA AO CARREGAR NO MODO ESCURO
        if (localStorage.getItem('tema_canal') === 'dark') {
            document.documentElement.classList.add('dark-mode-init');
        }
    </script>

    <style>
        * { box-sizing: border-box; font-family: 'Inter', sans-serif; }
        
        body { 
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); 
            margin: 0; 
            padding: 40px 20px; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            transition: background 0.3s ease, color 0.3s ease; 
        }
        
        .container { 
            background: white; 
            max-width: 600px; 
            width: 100%; 
            border-radius: 20px; 
            box-shadow: 0 15px 35px rgba(0, 102, 0, 0.12); 
            padding: 0;
            animation: slideUp 0.5s ease-out; 
            transition: background-color 0.3s ease, box-shadow 0.3s ease; 
            overflow: hidden;
        }
        
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        
        .logo-denuncia { 
            width: 100%; 
            height: auto; 
            display: block; 
            margin-bottom: 25px; 
        }
        
        .content-body {
            padding: 0 40px 40px 40px;
        }

        .header-denuncia { text-align: center; margin-bottom: 25px; }
        .header-denuncia h1 { color: #006600; font-size: 26px; font-weight: 700; margin: 0 0 10px 0; transition: color 0.3s ease; }
        .header-denuncia p { color: #6b7280; font-size: 14px; line-height: 1.5; margin: 0; transition: color 0.3s ease; }
        
        .nota-legal { 
            background-color: #f0f7f0; 
            border-left: 4px solid #006600; 
            padding: 15px 18px; 
            border-radius: 4px 12px 12px 4px; 
            margin-bottom: 30px; 
            font-size: 13px; 
            line-height: 1.6; 
            color: #004d00; 
            transition: all 0.3s ease; 
            text-align: justify; 
        }
        .nota-legal strong { color: #006600; }
        
        .alerta { padding: 16px; border-radius: 12px; font-size: 14px; font-weight: 500; margin-bottom: 25px; line-height: 1.5; display: flex; align-items: center; }
        .alerta-sucesso { background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
        .alerta-erro { background-color: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }
        
        .form-group { margin-bottom: 22px; }
        label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px; transition: color 0.3s ease; }
        input, select, textarea { width: 100%; padding: 14px 16px; border: 2px solid #e5e7eb; border-radius: 10px; font-size: 15px; color: #1f2937; background-color: #f9fafb; outline: none; transition: all 0.25s ease; }
        input:focus, select:focus, textarea:focus { border-color: #006600; background-color: #fff; box-shadow: 0 0 0 4px rgba(0, 102, 0, 0.15); }
        
        .row-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        
        @media (max-width: 767px) {
            body { padding: 24px 12px 90px; align-items: flex-start; }
        }

        @media (max-width: 480px) {
            .row-grid { grid-template-columns: 1fr; gap: 15px; }
            input[type="date"], input[type="time"] { min-width: 0; -webkit-appearance: none; }
            .content-body { padding: 0 20px 30px 20px; }
            .header-denuncia h1 { font-size: 21px; }
            .btn-toggle-tema { width: 46px; height: 46px; font-size: 19px; bottom: 16px; right: 16px; }
        }
        
        textarea { resize: vertical; min-height: 130px; line-height: 1.6; }
        
        .btn-enviar { 
            width: 100%; 
            padding: 16px; 
            background: linear-gradient(135deg, #006600 0%, #008000 100%); 
            color: white; 
            border: none; 
            border-radius: 12px; 
            font-size: 16px; 
            font-weight: 600; 
            cursor: pointer; 
            box-shadow: 0 4px 12px rgba(0, 102, 0, 0.25); 
            transition: all 0.3s ease; 
            margin-top: 10px; 
        }
        .btn-enviar:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0, 102, 0, 0.35); background: linear-gradient(135deg, #008000 0%, #006600 100%); }
        .btn-enviar:active { transform: translateY(0); }
        
        .footer-nota { text-align: center; font-size: 12px; color: #9ca3af; margin-top: 25px; transition: color 0.3s ease; }
        .btn-toggle-tema { position: fixed; bottom: 25px; right: 25px; width: 55px; height: 55px; border-radius: 50%; background-color: #006600; color: white; border: none; cursor: pointer; font-size: 24px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 15px rgba(0,0,0,0.15); z-index: 9999; transition: all 0.3s ease; }
        .btn-toggle-tema:hover { transform: scale(1.1); }
         
        /* MODO NOTURNO */
        html.dark-mode-init body, body.dark-mode { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #f8fafc; }
        body.dark-mode .container, html.dark-mode-init .container { background-color: #1e293b; box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3); }
        body.dark-mode .header-denuncia h1, html.dark-mode-init .header-denuncia h1 { color: #4ade80; }
        body.dark-mode .header-denuncia p, html.dark-mode-init .header-denuncia p { color: #94a3b8; }
        body.dark-mode label, html.dark-mode-init label { color: #cbd5e1; }
        body.dark-mode .nota-legal, html.dark-mode-init .nota-legal { background-color: #0f172a; border-left-color: #4ade80; color: #cbd5e1; }
        body.dark-mode .nota-legal strong, html.dark-mode-init .nota-legal strong { color: #4ade80; }
        body.dark-mode input, body.dark-mode select, body.dark-mode textarea,
        html.dark-mode-init input, html.dark-mode-init select, html.dark-mode-init textarea { background-color: #0f172a; border-color: #334155; color: #f8fafc; }
        body.dark-mode input:focus, body.dark-mode select:focus, body.dark-mode textarea:focus { border-color: #4ade80; background-color: #0f172a; box-shadow: 0 0 0 4px rgba(74, 222, 128, 0.15); }
        body.dark-mode select option, html.dark-mode-init select option { background-color: #1e293b; color: #f8fafc; }
        body.dark-mode .btn-enviar, html.dark-mode-init .btn-enviar { background: linear-gradient(135deg, #4ade80 0%, #22c55e 100%); color: #0f172a; box-shadow: 0 4px 12px rgba(74, 222, 128, 0.25); }
        body.dark-mode .btn-enviar:hover { background: linear-gradient(135deg, #22c55e 0%, #4ade80 100%); box-shadow: 0 6px 20px rgba(74, 222, 128, 0.35); }
        body.dark-mode .footer-nota, html.dark-mode-init .footer-nota { color: #64748b; }
        body.dark-mode .btn-toggle-tema, html.dark-mode-init .btn-toggle-tema { background-color: #4ade80; color: #0f172a; }
    </style>
</head>
<body>
    <button id="btnTema" class="btn-toggle-tema" title="Alternar Modo Claro/Noturno">🌙</button>

    <div class="container">
        <img src="assets/banner-placeholder.svg" alt="Cabeçalho" class="logo-denuncia">

        <div class="content-body">
            <div class="header-denuncia"></div>

            <div class="nota-legal">
                <strong>Conformidade Legal:</strong> Este canal está em estrito cumprimento com a <strong>Lei Federal nº 14.457/2022</strong>. Destina-se ao recebimento, acolhimento e apuração de relatos sobre assédio sexual, assédio moral e quaisquer outras formas de violência ou irregularidades no ambiente de trabalho, garantindo-se o <strong>anonimato definitivo</strong> e o <strong>sigilo absoluto</strong> de todas as informações.
            </div>

            <?php if (!empty($mensagem)): ?>
                <div class="alerta <?= $sucesso ? 'alerta-sucesso' : 'alerta-erro' ?>">
                    <?= htmlspecialchars($mensagem) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <div style="display:none !important; position: absolute; left: -9999px;" aria-hidden="true">
                    <label for="website">Se você for humano, deixe este campo em branco:</label>
                    <input type="text" name="website" id="website" tabindex="-1" autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="unidade">Em qual unidade ocorreu o fato?</label>
                    <select name="unidade" id="unidade" required>
                        <option value="" disabled selected hidden>Escolha a unidade...</option>
                        <option value="Unidade 1">Unidade 1</option>
                        <option value="Unidade 2">Unidade 2</option>
                        <option value="Unidade 3">Unidade 3</option>
                        <option value="Unidade 4">Unidade 4</option>
                    </select>
                </div>

                <div class="row-grid">
                    <div class="form-group">
                        <label for="data_ocorrido">Data aproximada:</label>
                        <input type="date" name="data_ocorrido" id="data_ocorrido" required>
                    </div>
                    <div class="form-group">
                        <label for="horario_ocorrido">Horário aproximado:</label>
                        <input type="time" name="horario_ocorrido" id="horario_ocorrido" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="descricao">Descreva o ocorrido com o máximo de detalhes possível:</label>
                    <textarea name="descricao" id="descricao" minlength="20" maxlength="5000" placeholder="Por favor, relate o que aconteceu, as pessoas envolvidas, datas ou qualquer outra informação relevante..." required></textarea>
                </div>

                <button type="submit" class="btn-enviar">Enviar Relato Anônimo</button>
            </form>
             
            <div class="footer-nota">Segurança garantida com criptografia ponta a ponta.</div>
        </div>
    </div>

    <script>
        // SCRIPT DO TEMA NOTURNO
        document.addEventListener('DOMContentLoaded', () => {
            const btnTema = document.getElementById('btnTema');
            
            function aplicarTema(isDark) {
                if (isDark) {
                    document.body.classList.add('dark-mode');
                    btnTema.innerText = '☀️';
                } else {
                    document.body.classList.remove('dark-mode');
                    document.documentElement.classList.remove('dark-mode-init');
                    btnTema.innerText = '🌙';
                }
            }

            // Inicialização
            const temaSalvo = localStorage.getItem('tema_canal');
            if (temaSalvo === 'dark') {
                aplicarTema(true);
            } else {
                aplicarTema(false);
            }

            // Clique do Botão
            btnTema.addEventListener('click', () => {
                const estaEscuro = document.body.classList.contains('dark-mode') || document.documentElement.classList.contains('dark-mode-init');
                const novoTema = !estaEscuro;
                
                localStorage.setItem('tema_canal', novoTema ? 'dark' : 'light');
                aplicarTema(novoTema);
            });
        });

        // TRAVAS VISUAIS DE DATA E HORA
        const campoData = document.getElementById('data_ocorrido');
        const campoHora = document.getElementById('horario_ocorrido');

        if (campoData && campoHora) {
            campoData.min = "1948-01-01";
            const agora = new Date();
            const ano = agora.getFullYear();
            const mes = String(agora.getMonth() + 1).padStart(2, '0');
            const dia = String(agora.getDate()).padStart(2, '0');
            const dataHoje = `${ano}-${mes}-${dia}`;
            campoData.max = dataHoje;

            campoData.addEventListener('change', function() {
                if (this.value === dataHoje) {
                    const horas = String(agora.getHours()).padStart(2, '0');
                    const minutos = String(agora.getMinutes()).padStart(2, '0');
                    campoHora.max = `${horas}:${minutos}`;
                } else {
                    campoHora.removeAttribute('max');
                }
            });
            campoData.dispatchEvent(new Event('change'));
        }
    </script>
</body>
</html>