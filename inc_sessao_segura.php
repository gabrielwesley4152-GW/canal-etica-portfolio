<?php
// =========================================================================
// BOOTSTRAP DE SESSÃO SEGURA — deve ser incluído ANTES de qualquer
// session_start() para que as diretivas de cookie tenham efeito.
// =========================================================================
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    if ($https) {
        ini_set('session.cookie_secure', '1');
    }

    session_start();

    // Regenera periodicamente o ID de sessão para reduzir a janela de
    // sequestro de sessão (session hijacking), sem derrubar a sessão do usuário.
    if (empty($_SESSION['_criada_em'])) {
        $_SESSION['_criada_em'] = time();
    } elseif (time() - $_SESSION['_criada_em'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_criada_em'] = time();
    }
}
