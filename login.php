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
<html lang="<?= e(lang_attr()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071524">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(t('login.title')) ?> · <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    <?= pwa_head_tags() ?>
</head>
<body class="auth-body">
<main class="auth-page">
    <section class="auth-card panel">
        <div class="toasts" id="toasts" aria-live="polite">
            <?php foreach ($flashes as $flash): ?>
                <div class="toast toast-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="toast-close" aria-label="<?= e(t('common.close')) ?>">✕</button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="auth-lang">
            <?php render_lang_switch(); ?>
        </div>

        <div class="auth-brand">
            <span class="brand-mark" aria-hidden="true">◈</span>
            <span><?= e(app_name()) ?></span>
        </div>

        <div class="title-row">
            <h1><?= e(t('login.heading')) ?></h1>
            <?= help_tip(t('login.intro')) ?>
        </div>

        <?php if ($configured): ?>
            <!-- Caixa lida por initInstallCheckbox() (assets/js/app.js): marcada, guarda o
                 pedido para o convite de instalação do atalho aparecer depois do login. -->
            <label class="auth-home-icon" for="login-home-icon">
                <input type="checkbox" id="login-home-icon">
                <span class="auth-home-icon-text">
                    <span class="auth-home-icon-title"><?= e(t('login.home_icon')) ?></span>
                    <span class="muted small"><?= e(t('login.home_icon_hint')) ?></span>
                </span>
            </label>

            <a class="btn btn-primary auth-google"
               href="auth-google.php?start=1&amp;next=<?= e(rawurlencode($next)) ?>">
                <svg class="auth-google-icon" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                    <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/>
                    <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
                    <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.3 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
                    <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.1-4.1 5.6l6.2 5.2C40.9 35.6 44 30.3 44 24c0-1.3-.1-2.4-.4-3.5z"/>
                </svg>
                <?= e(t('login.google_button')) ?>
            </a>
            <p class="muted small"><?= e(t('login.google_hint')) ?></p>
        <?php else: ?>
            <div class="auth-setup">
                <p><strong><?= e(t('login.setup_title')) ?></strong></p>
                <p class="muted small">
                    <?= e(t('login.setup_lead')) ?> <em><?= e(t('login.setup_console')) ?></em>
                    <?= e(t('login.setup_mid')) ?>
                    <span class="auth-code">inc/google-oauth.local.php</span> <?= e(t('login.setup_tail')) ?>
                </p>
                <p class="muted small"><?= e(t('login.setup_redirect')) ?></p>
                <code class="auth-code auth-code-block"><?= e(google_redirect_uri()) ?></code>
            </div>
        <?php endif; ?>
    </section>
</main>
<?= i18n_script_tag() ?>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
