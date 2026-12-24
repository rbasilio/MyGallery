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
    flash('error', t('flash.google_not_configured'));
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
        ? t('flash.google_cancelled')
        : t('flash.google_denied', ['error' => $error]));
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
    flash('error', t('flash.google_state'));
    redirect(LOGIN_PAGE);
}

$next = safe_next_url(isset($pending['next']) && is_string($pending['next']) ? $pending['next'] : null);
unset($_SESSION['google_oauth']);

if ($code === '') {
    flash('error', t('flash.google_no_code'));
    redirect(LOGIN_PAGE);
}

$token = google_exchange_code($code);
if ($token === null) {
    flash('error', t('flash.google_token_failed'));
    redirect(LOGIN_PAGE);
}

$profile = google_userinfo((string) $token['access_token']);
if ($profile === null || empty($profile['email'])) {
    flash('error', t('flash.google_no_email'));
    redirect(LOGIN_PAGE);
}

$verified = $profile['email_verified'] ?? false;
if ($verified !== true && $verified !== 1 && $verified !== '1' && strtolower((string) $verified) !== 'true') {
    flash('error', t('flash.google_unverified'));
    redirect(LOGIN_PAGE);
}

$email = normalize_email((string) $profile['email']);
if (!email_is_authorized($email)) {
    flash('error', t('flash.account_not_authorized', ['email' => $email]));
    redirect(LOGIN_PAGE);
}

login_user([
    'email' => $email,
    'name'  => (string) ($profile['name'] ?? ''),
]);

flash('success', t('flash.welcome', ['email' => $email]));
redirect($next);
