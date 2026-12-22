<?php
declare(strict_types=1);

/**
 * Cabeçalho comum das páginas.
 */
function render_header(string $title, string $active = ''): void
{
    $flashes = take_flashes();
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
        <a class="nav-link<?= $active === 'admin' ? ' is-active' : '' ?>" href="admin.php">Gerenciar</a>
    </nav>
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
