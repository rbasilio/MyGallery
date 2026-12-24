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
<html lang="pt-BR" data-view="grid">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071524">
    <title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <script>
        try {
            document.documentElement.dataset.view = localStorage.getItem('gallery.view') || 'grid';
        } catch (e) {}
    </script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="index.php">
        <span class="brand-mark" aria-hidden="true">◈</span>
        <span><?= e(APP_NAME) ?></span>
    </a>
    <nav class="nav" aria-label="Navegação principal">
        <a class="nav-link<?= $active === 'gallery' ? ' is-active' : '' ?>" href="index.php">Galeria</a>

        <details class="nav-menu" id="nav-categories">
            <summary class="nav-link nav-summary">
                Categorias
                <span class="nav-caret" aria-hidden="true">▾</span>
            </summary>
            <div class="nav-menu-panel">
                <a class="nav-menu-item<?= $navActiveCategory === 0 ? ' is-active' : '' ?>" href="index.php">
                    <span>Todas</span>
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
                        Nenhuma categoria criada. <a class="link" href="admin.php">Criar agora</a>
                    </p>
                <?php endif; ?>
            </div>
        </details>

        <a class="nav-link<?= $active === 'admin' ? ' is-active' : '' ?>" href="admin.php">Gerenciar</a>
        <a class="nav-link<?= $active === 'emails' ? ' is-active' : '' ?>" href="emails.php">Acessos</a>
        <a class="nav-link nav-link-cta" href="index.php#upload-panel">
            <span aria-hidden="true">⇧</span> Enviar imagens
        </a>
    </nav>

    <?php if ($navUser !== null): ?>
        <div class="nav-account" aria-label="Conta conectada">
            <span class="nav-account-email" title="<?= e($navUser['email']) ?>">
                <span class="nav-account-dot" aria-hidden="true"></span>
                <span class="nav-account-name"><?= e($navUser['email']) ?></span>
            </span>
            <form method="post" action="logout.php" class="nav-logout">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button class="btn btn-ghost btn-sm" type="submit">Sair</button>
            </form>
        </div>
    <?php endif; ?>
</header>

<main class="container">
    <div class="toasts" id="toasts" aria-live="polite">
        <?php foreach ($flashes as $flash): ?>
            <div class="toast toast-<?= e($flash['type']) ?>">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="toast-close" aria-label="Fechar">✕</button>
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
    <p><?= e(APP_NAME) ?> · galeria em PHP com armazenamento em JSON</p>
</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
    <?php
}
