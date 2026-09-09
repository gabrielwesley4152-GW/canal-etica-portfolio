<?php
// =========================================================================
// CABEÇALHOS GLOBAIS DE SEGURANÇA HTTP
// =========================================================================
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");

// =========================================================================
// CARREGAMENTO DE VARIÁVEIS DE AMBIENTE (.env)
// As credenciais NUNCA devem ficar em texto puro no código-fonte.
// =========================================================================
if (!function_exists('carregarEnv')) {
    function carregarEnv(string $caminho): void {
        if (!is_file($caminho)) {
            return;
        }
        foreach (file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
            $linha = trim($linha);
            if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
                continue;
            }
            [$chave, $valor] = explode('=', $linha, 2);
            $chave = trim($chave);
            $valor = trim($valor);
            if ($chave !== '' && getenv($chave) === false) {
                putenv("$chave=$valor");
            }
        }
    }
}
// Em produção, recomenda-se manter o .env FORA da pasta pública do site
// (ex: um nível acima do document root) para que nunca seja servido via
// HTTP, mesmo que a configuração do servidor não bloqueie dotfiles.
// Ajuste o caminho abaixo conforme o seu ambiente de implantação.
carregarEnv(__DIR__ . '/.env');

// =========================================================================
// CONFIGURAÇÕES DO BANCO DE DADOS
// =========================================================================
$host    = getenv('DB_HOST') ?: 'localhost';
$dbname  = getenv('DB_NAME') ?: 'canal_etica';
$usuario = getenv('DB_USER') ?: '';
$senha   = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $usuario, $senha);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    error_log("Erro de conexão com o banco de dados: " . $e->getMessage());
    http_response_code(500);
    die("Erro interno. Tente novamente mais tarde.");
}

// =========================================================================
// FUNÇÕES GLOBAIS DO SISTEMA
// =========================================================================
function registrarLog($pdo, $acao, $descricao) {
    try {
        $sql = "INSERT INTO logs (acao, descricao) VALUES (:acao, :descricao)";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':acao', $acao);
        $stmt->bindParam(':descricao', $descricao);
        $stmt->execute();
    } catch (PDOException $e) {
        error_log("Erro no Canal de Ética & Denúncias (Logs): " . $e->getMessage());
    }
}
?>