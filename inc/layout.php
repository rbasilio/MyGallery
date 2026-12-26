<?php
declare(strict_types=1);

/**
 * Cabeçalho comum das páginas.
 */
function render_header(string $title, string $active = ''): void
{
    $flashes = take_flashes();

    /* Menu da topbar: lista de categorias e contagem total da galeria. */
    $navCategories     = all_categories();
    $navTotalImages    = count_images();
    $navActiveCategory = isset($_GET['category']) ? (int) $_GET['category'] : 0;
    $navUser           = current_user();
    ?>
<!DOCTYPE html>
<html lang="<?= e(lang_attr()) ?>" data-view="grid">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071524">
    <title><?= e($title) ?> · <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
    <?= pwa_head_tags() ?>
    <script>
        /* Marca que há JavaScript: sem ele o CSS mantém o menu mobile aberto. */
        document.documentElement.classList.add('has-js');
        try {
            document.documentElement.dataset.view = localStorage.getItem('gallery.view') || 'grid';
        } catch (e) {}
    </script>
</head>
<body>
<header class="topbar" id="topbar">
    <a class="brand" href="index.php">
        <span class="brand-mark" aria-hidden="true">◈</span>
        <span><?= e(app_name()) ?></span>
    </a>

    <!-- Botão hambúrguer do menu mobile (ver "Responsivo" no CSS). -->
    <button type="button" class="nav-toggle" id="nav-toggle"
            aria-controls="nav-collapse" aria-expanded="false"
            aria-label="<?= e(t('nav.menu_toggle')) ?>">
        <span class="nav-toggle-bar" aria-hidden="true"></span>
        <span class="nav-toggle-bar" aria-hidden="true"></span>
        <span class="nav-toggle-bar" aria-hidden="true"></span>
    </button>

    <div class="nav-collapse" id="nav-collapse">
        <nav class="nav" aria-label="<?= e(t('nav.aria_main')) ?>">
            <a class="nav-link<?= $active === 'gallery' ? ' is-active' : '' ?>" href="index.php"><?= e(t('nav.gallery')) ?></a>
            <a class="nav-link<?= $active === 'links' ? ' is-active' : '' ?>" href="links.php"><?= e(t('nav.links')) ?></a>
            <a class="nav-link<?= $active === 'prompts' ? ' is-active' : '' ?>" href="prompts.php"><?= e(t('nav.prompts')) ?></a>

            <details class="nav-menu" id="nav-categories">
                <summary class="nav-link nav-summary">
                    <?= e(t('nav.categories')) ?>
                    <span class="nav-caret" aria-hidden="true">▾</span>
                </summary>
                <div class="nav-menu-panel">
                    <a class="nav-menu-item<?= $navActiveCategory === 0 ? ' is-active' : '' ?>" href="index.php">
                        <span><?= e(t('nav.all')) ?></span>
                        <span class="count"><?= $navTotalImages ?></span>
                    </a>
                    <?php foreach ($navCategories as $navCategory): ?>
                        <a class="nav-menu-item<?= $navActiveCategory === (int) $navCategory['id'] ? ' is-active' : '' ?>"
                           href="index.php?category=<?= $navCategory['id'] ?>">
                            <span><?= e($navCategory['name']) ?></span>
                            <span class="count"><?= $navCategory['total'] ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$navCategories): ?>
                        <p class="nav-menu-empty muted small">
                            <?= e(t('nav.no_categories')) ?> <a class="link" href="admin.php"><?= e(t('nav.create_now')) ?></a>
                        </p>
                    <?php endif; ?>
                </div>
            </details>

            <a class="nav-link<?= $active === 'admin' ? ' is-active' : '' ?>" href="admin.php"><?= e(t('nav.manage')) ?></a>
            <a class="nav-link<?= $active === 'emails' ? ' is-active' : '' ?>" href="emails.php"><?= e(t('nav.access')) ?></a>

            <?php render_lang_switch(); ?>
        </nav>

        <?php if ($navUser !== null): ?>
            <div class="nav-account" aria-label="<?= e(t('nav.account_aria')) ?>">
                <span class="nav-account-email" title="<?= e($navUser['email']) ?>">
                    <span class="nav-account-dot" aria-hidden="true"></span>
                    <span class="nav-account-name"><?= e($navUser['email']) ?></span>
                </span>
                <form method="post" action="logout.php" class="nav-logout">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn-ghost btn-sm" type="submit"><?= e(t('nav.logout')) ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</header>

<main class="container">
    <div class="toasts" id="toasts" aria-live="polite">
        <?php foreach ($flashes as $flash): ?>
            <div class="toast toast-<?= e($flash['type']) ?>">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="toast-close" aria-label="<?= e(t('common.close')) ?>">✕</button>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Rodapé comum + scripts.
 */
function render_footer(): void
{
    ?>
</main>
<footer class="site-footer">
    <p><?= e(app_name()) ?> · <?= e(t('footer.tagline')) ?></p>
</footer>

<!-- Convite para instalar o atalho na tela inicial (aberto por initInstallPrompt()
     em assets/js/app.js depois do login, quando a caixa da tela de login foi marcada).
     O botão "Instalar" só aparece quando o navegador oferece o convite nativo; nos
     demais casos (iOS, por exemplo) fica a instrução de como adicionar à mão. -->
<dialog class="install-dialog" id="install-dialog" aria-labelledby="install-title">
    <div class="install-card">
        <h2 id="install-title"><?= e(t('install.title')) ?></h2>
        <p class="muted small"><?= e(t('install.question')) ?></p>
        <p class="install-tip small" data-install-tip="ios" hidden><?= e(t('install.tip_ios')) ?></p>
        <p class="install-tip small" data-install-tip="android" hidden><?= e(t('install.tip_android')) ?></p>
        <p class="install-tip small" data-install-tip="desktop" hidden><?= e(t('install.tip_desktop')) ?></p>
        <div class="install-actions">
            <button type="button" class="btn btn-ghost btn-sm" data-install-action="later"><?= e(t('install.later')) ?></button>
            <button type="button" class="btn btn-primary btn-sm" data-install-action="install" hidden><?= e(t('install.install')) ?></button>
        </div>
    </div>
</dialog>
<?= i18n_script_tag() ?>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
    <?php
}
