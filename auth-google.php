<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';

/**
 * Fluxo OAuth 2.0 do Google.
 *
 * - auth-google.php?start=1   inicia o login (state + redirecionamento)
 * - auth-google.php?code=...  retorno do Google (troca do código e checagem
 *                             da lista de e-mails autorizados)
 */

if (!auth_configured()) {
    flash('error', 'O login com Google ainda não foi configurado.');
    redirect(LOGIN_PAGE);
}

/* --- 1. Início do fluxo -------------------------------------------------- */
if (isset($_GET['start'])) {
    $state = bin2hex(random_bytes(24));
    $next  = safe_next_url(isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null);

    $_SESSION['google_oauth'] = [
        'state' => $state,
        'next'  => $next,
    ];

    redirect(google_auth_url($state));
}

/* --- 2. Retorno do Google ------------------------------------------------ */
$error = (string) ($_GET['error'] ?? '');
if ($error !== '') {
    unset($_SESSION['google_oauth']);
    flash('error', $error === 'access_denied'
        ? 'Login com o Google cancelado.'
        : 'O Google recusou a autorização (' . $error . ').');
    redirect(LOGIN_PAGE);
}

$code    = (string) ($_GET['code'] ?? '');
$state   = (string) ($_GET['state'] ?? '');
$pending = $_SESSION['google_oauth'] ?? null;

if (
    !is_array($pending)
    || empty($pending['state'])
    || $state === ''
    || !hash_equals((string) $pending['state'], $state)
) {
    unset($_SESSION['google_oauth']);
    flash('error', 'Sessão de login expirada ou inválida. Tente novamente.');
    redirect(LOGIN_PAGE);
}

$next = safe_next_url(isset($pending['next']) && is_string($pending['next']) ? $pending['next'] : null);
unset($_SESSION['google_oauth']);

if ($code === '') {
    flash('error', 'O Google não devolveu o código de autorização.');
    redirect(LOGIN_PAGE);
}

$token = google_exchange_code($code);
if ($token === null) {
    flash('error', 'Não foi possível validar o login com o Google. Tente novamente.');
    redirect(LOGIN_PAGE);
}

$profile = google_userinfo((string) $token['access_token']);
if ($profile === null || empty($profile['email'])) {
    flash('error', 'Não foi possível obter o e-mail da conta Google.');
    redirect(LOGIN_PAGE);
}

$verified = $profile['email_verified'] ?? false;
if ($verified !== true && $verified !== 1 && $verified !== '1' && strtolower((string) $verified) !== 'true') {
    flash('error', 'O e-mail da conta Google não está verificado.');
    redirect(LOGIN_PAGE);
}

$email = normalize_email((string) $profile['email']);
if (!email_is_authorized($email)) {
    flash('error', 'A conta ' . $email . ' não está autorizada a acessar esta galeria.');
    redirect(LOGIN_PAGE);
}

login_user([
    'email' => $email,
    'name'  => (string) ($profile['name'] ?? ''),
]);

flash('success', 'Você entrou como ' . $email . '.');
redirect($next);
