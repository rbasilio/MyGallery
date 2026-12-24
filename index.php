<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';

require_login();

$categories = all_categories();

$activeCategory = isset($_GET['category']) ? (int) $_GET['category'] : null;
if ($activeCategory !== null && ($activeCategory <= 0 || find_category($activeCategory) === null)) {
    $activeCategory = null;
}

$images      = list_images($activeCategory);
$totalImages = count_images();
$uploadLimit = (int) round(MAX_UPLOAD_BYTES / 1048576);

render_header('Galeria', 'gallery');
?>

<div class="page-head panel-head">
    <h1>Galeria de imagens</h1>
    <p class="muted">
        Filtre por categoria, alterne entre grade e carrossel e clique em uma imagem para ampliá-la.
        Para adicionar novas imagens, use o painel de envio no fim da página.
    </p>
</div>

<section class="toolbar">
    <div class="filters" aria-label="Filtrar por categoria">
        <a class="chip<?= $activeCategory === null ? ' is-active' : '' ?>" href="index.php">
            Todas <span class="count"><?= $totalImages ?></span>
        </a>
        <?php foreach ($categories as $category): ?>
            <a class="chip<?= $activeCategory === $category['id'] ? ' is-active' : '' ?>"
               href="index.php?category=<?= $category['id'] ?>">
                <?= e($category['name']) ?> <span class="count"><?= $category['total'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($images): ?>
        <div class="view-toggle" role="group" aria-label="Modo de exibição">
            <button type="button" class="view-btn" data-view-btn="grid">▦ Lado a lado</button>
            <button type="button" class="view-btn" data-view-btn="carousel">▣ Carrossel</button>
        </div>
    <?php endif; ?>
</section>

<?php if (!$images): ?>
    <div class="empty-state">
        <div class="empty-icon" aria-hidden="true">🖼</div>
        <h2>Nenhuma imagem por aqui ainda</h2>
        <p class="muted">
            <?= $activeCategory !== null
                ? 'Esta categoria ainda não possui imagens. Envie novas imagens ou escolha outra categoria.'
                : 'Solte suas primeiras imagens na área de envio abaixo para começar.' ?>
        </p>
    </div>
<?php else: ?>
    <section class="gallery-view">
        <div class="gallery" id="gallery" data-count="<?= count($images) ?>">
            <div class="track" id="track">
                <?php foreach ($images as $index => $image): ?>
                    <article class="slide"
                             data-index="<?= $index ?>"
                             data-id="<?= $image['id'] ?>"
                             data-src="<?= e($image['url']) ?>"
                             data-title="<?= e($image['original_name']) ?>"
                             data-meta="<?= $image['width'] ?>×<?= $image['height'] ?> · <?= e(format_bytes($image['size'])) ?>"
                             data-categories="<?= e(implode(', ', array_column($image['categories'], 'name'))) ?>"
                             data-category-ids="<?= e(implode(',', array_column($image['categories'], 'id'))) ?>">
                        <button type="button" class="slide-media" aria-label="Ampliar <?= e($image['original_name']) ?>">
                            <img src="<?= e($image['url']) ?>" alt="<?= e($image['original_name']) ?>" loading="lazy" decoding="async">
                        </button>
                        <div class="slide-info">
                            <span class="slide-title" title="<?= e($image['original_name']) ?>"><?= e($image['original_name']) ?></span>
                            <div class="chips chips-sm">
                                <?php foreach ($image['categories'] as $category): ?>
                                    <a class="chip chip-sm" href="index.php?category=<?= $category['id'] ?>"><?= e($category['name']) ?></a>
                                <?php endforeach; ?>
                                <?php if (!$image['categories']): ?>
                                    <span class="muted small">Sem categoria</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="carousel-controls" id="carousel-controls">
            <button type="button" class="carousel-btn" id="carousel-prev" aria-label="Imagem anterior">‹</button>
            <div class="dots" id="carousel-dots" role="tablist" aria-label="Selecionar imagem"></div>
            <button type="button" class="carousel-btn" id="carousel-next" aria-label="Próxima imagem">›</button>
            <button type="button" class="carousel-btn carousel-play" id="carousel-play" aria-pressed="false" title="Reprodução automática">▶</button>
        </div>
    </section>
<?php endif; ?>

<section class="panel upload-panel" id="upload-panel">
    <div class="panel-head">
        <h2>Enviar imagens</h2>
        <p class="muted">
            Arraste e solte imagens para enviar (JPG, PNG, GIF, WEBP ou AVIF, até <?= $uploadLimit ?> MB cada)
            e classifique cada lote em uma ou mais categorias.
        </p>
    </div>

    <form id="upload-form" class="upload-form" method="post" action="upload.php" enctype="multipart/form-data"
          data-max-bytes="<?= MAX_UPLOAD_BYTES ?>" data-max-files="<?= MAX_FILES_PER_UPLOAD ?>">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Selecionar imagens para enviar">
            <input type="file" id="file-input" name="files[]" accept="image/*" multiple hidden>
            <div class="dropzone-icon" aria-hidden="true">⇩</div>
            <p><strong>Arraste imagens aqui</strong> ou <span class="link">clique para escolher</span></p>
            <p class="muted small">Você também pode soltar os arquivos em qualquer lugar da página.</p>
        </div>

        <div class="queue" id="queue" hidden></div>

        <fieldset class="category-picker">
            <legend>Categorias do lote</legend>
            <div class="chips" id="upload-categories">
                <?php foreach ($categories as $category): ?>
                    <label class="chip chip-toggle">
                        <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>">
                        <span><?= e($category['name']) ?></span>
                    </label>
                <?php endforeach; ?>
                <span class="muted small" id="no-categories-note"<?= $categories ? ' hidden' : '' ?>>
                    Nenhuma categoria criada ainda — crie a primeira abaixo.
                </span>
            </div>
            <div class="inline-form">
                <input type="text" id="new-category" maxlength="40" placeholder="Nova categoria (ex.: Viagens)" autocomplete="off">
                <button type="button" class="btn btn-ghost" id="create-category">+ Criar categoria</button>
            </div>
        </fieldset>

        <div class="upload-actions">
            <div class="progress" id="progress" hidden>
                <div class="progress-bar" id="progress-bar"></div>
            </div>
            <span class="muted small" id="upload-status"></span>
            <button type="submit" class="btn btn-primary" id="upload-submit" disabled>Enviar imagens</button>
        </div>
    </form>
</section>

<div class="lightbox" id="lightbox" hidden>
    <button type="button" class="lb-close" id="lb-close" aria-label="Fechar">✕</button>
    <button type="button" class="lb-nav lb-prev" id="lb-prev" aria-label="Anterior">‹</button>
    <figure class="lb-stage">
        <img id="lb-image" src="" alt="">
        <figcaption id="lb-caption"></figcaption>

        <?php if ($categories): ?>
            <form class="lb-form" id="lb-category-form" method="post" action="admin.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_image_categories">
                <input type="hidden" name="image_id" value="" id="lb-image-id">
                <input type="hidden" name="return" value="index.php">
                <?php if ($activeCategory !== null): ?>
                    <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
                <?php endif; ?>

                <label for="lb-category-select">Categoria</label>
                <select id="lb-category-select" name="categories[]">
                    <option value="">Sem categoria</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary btn-sm" type="submit">Trocar categoria</button>
                <p class="lb-form-note" id="lb-category-note" hidden></p>
            </form>
        <?php else: ?>
            <p class="lb-form-note muted small">
                Nenhuma categoria criada. <a class="link" href="admin.php">Crie uma em Gerenciar</a> para classificar as imagens.
            </p>
        <?php endif; ?>
    </figure>
    <button type="button" class="lb-nav lb-next" id="lb-next" aria-label="Próxima">›</button>
</div>

<?php render_footer(); ?>
