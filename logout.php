<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';

/**
 * Encerra a sessão autenticada (POST com token CSRF).
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('index.php');
}

$token = $_POST['csrf'] ?? null;
if (!csrf_verify(is_string($token) ? $token : null)) {
    flash('error', t('flash.session_expired'));
    redirect('index.php');
}

logout_user();
flash('success', t('flash.logged_out'));
redirect(LOGIN_PAGE);
