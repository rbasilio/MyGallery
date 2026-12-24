<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';

/* Quem já está logado (e autorizado) vai direto para a galeria. */
$next = safe_next_url(isset($_GET['next']) && is_string($_GET['next']) ? $_GET['next'] : null);
if (is_logged_in() && email_is_authorized((string) current_user()['email'])) {
    redirect($next);
}

$configured = auth_configured();
$flashes    = take_flashes();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071524">
    <meta name="robots" content="noindex, nofollow">
    <title>Entrar · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
<main class="auth-page">
    <section class="auth-card panel">
        <div class="toasts" id="toasts" aria-live="polite">
            <?php foreach ($flashes as $flash): ?>
                <div class="toast toast-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="toast-close" aria-label="Fechar">✕</button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="auth-brand">
            <span class="brand-mark" aria-hidden="true">◈</span>
            <span><?= e(APP_NAME) ?></span>
        </div>

        <h1>Entre com sua conta Google</h1>
        <p class="muted">
            A galeria é privada: somente contas Google cujos e-mails estão
            autorizados podem ver, enviar e gerenciar imagens.
        </p>

        <?php if ($configured): ?>
            <a class="btn btn-primary auth-google"
               href="auth-google.php?start=1&amp;next=<?= e(rawurlencode($next)) ?>">
                <svg class="auth-google-icon" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                    <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/>
                    <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
                    <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.3 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
                    <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.1-4.1 5.6l6.2 5.2C40.9 35.6 44 30.3 44 24c0-1.3-.1-2.4-.4-3.5z"/>
                </svg>
                Entrar com Google
            </a>
            <p class="muted small">
                Você será redirecionado para o Google e voltará automaticamente depois de escolher a conta.
            </p>
        <?php else: ?>
            <div class="auth-setup">
                <p><strong>Login com Google ainda não configurado.</strong></p>
                <p class="muted small">
                    Crie um cliente OAuth em <em>Google Cloud Console → APIs e serviços → Credenciais</em>
                    (tipo "Aplicativo da Web"), cadastre a URL de redirecionamento abaixo e preencha
                    <span class="auth-code">inc/google-oauth.local.php</span> com o ID e o segredo do cliente.
                </p>
                <p class="muted small">URL de redirecionamento autorizada:</p>
                <code class="auth-code auth-code-block"><?= e(google_redirect_uri()) ?></code>
            </div>
        <?php endif; ?>
    </section>
</main>
<script src="assets/js/app.js"></script>
</body>
</html>
