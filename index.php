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

render_header(t('nav.gallery'), 'gallery');
?>

<div class="page-head panel-head">
    <div class="title-row">
        <h1><?= e(t('gallery.heading')) ?></h1>
        <?= help_tip(t('gallery.intro')) ?>
    </div>
</div>

<section class="toolbar">
    <div class="filters" role="navigation" aria-label="<?= e(t('gallery.filter_aria')) ?>">
        <a class="chip<?= $activeCategory === null ? ' is-active' : '' ?>" href="index.php">
            <?= e(t('nav.all')) ?> <span class="count"><?= $totalImages ?></span>
        </a>
        <?php foreach ($categories as $category): ?>
            <a class="chip<?= $activeCategory === $category['id'] ? ' is-active' : '' ?>"
               href="index.php?category=<?= $category['id'] ?>">
                <?= e($category['name']) ?> <span class="count"><?= $category['total'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="toolbar-actions">
        <a class="btn btn-primary" href="#upload-panel">
            <span aria-hidden="true">⇧</span> <?= e(t('nav.upload')) ?>
        </a>

        <?php if ($images): ?>
            <div class="view-toggle" role="group" aria-label="<?= e(t('gallery.view_aria')) ?>">
                <button type="button" class="view-btn" data-view-btn="grid">▦ <?= e(t('gallery.view_grid')) ?></button>
                <button type="button" class="view-btn" data-view-btn="carousel">▣ <?= e(t('gallery.view_carousel')) ?></button>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if (!$images): ?>
    <div class="empty-state">
        <div class="empty-icon" aria-hidden="true">🖼</div>
        <h2><?= e(t('gallery.empty_title')) ?></h2>
        <p class="muted">
            <?= e($activeCategory !== null ? t('gallery.empty_category') : t('gallery.empty_all')) ?>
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
                        <button type="button" class="slide-media" aria-label="<?= e(t('gallery.zoom_aria', ['name' => $image['original_name']])) ?>">
                            <img src="<?= e($image['url']) ?>" alt="<?= e($image['original_name']) ?>" loading="lazy" decoding="async">
                        </button>
                        <div class="slide-info">
                            <span class="slide-title" title="<?= e($image['original_name']) ?>"><?= e($image['original_name']) ?></span>
                            <div class="chips chips-sm">
                                <?php foreach ($image['categories'] as $category): ?>
                                    <a class="chip chip-sm" href="index.php?category=<?= $category['id'] ?>"><?= e($category['name']) ?></a>
                                <?php endforeach; ?>
                                <?php if (!$image['categories']): ?>
                                    <span class="muted small"><?= e(t('gallery.uncategorized')) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="carousel-controls" id="carousel-controls">
            <button type="button" class="carousel-btn" id="carousel-prev" aria-label="<?= e(t('gallery.prev_image')) ?>">‹</button>
            <div class="dots" id="carousel-dots" role="tablist" aria-label="<?= e(t('gallery.select_image')) ?>"></div>
            <button type="button" class="carousel-btn" id="carousel-next" aria-label="<?= e(t('gallery.next_image')) ?>">›</button>
            <button type="button" class="carousel-btn carousel-play" id="carousel-play" aria-pressed="false" title="<?= e(t('gallery.autoplay')) ?>">▶</button>
        </div>
    </section>
<?php endif; ?>

<section class="panel upload-panel" id="upload-panel">
    <div class="panel-head">
        <div class="title-row">
            <h2><?= e(t('upload.heading')) ?></h2>
            <?= help_tip(t('upload.intro', ['mb' => $uploadLimit])) ?>
        </div>
    </div>

    <form id="upload-form" class="upload-form" method="post" action="upload.php" enctype="multipart/form-data"
          data-max-bytes="<?= MAX_UPLOAD_BYTES ?>" data-max-files="<?= MAX_FILES_PER_UPLOAD ?>">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="<?= e(t('upload.dropzone_aria')) ?>">
            <input type="file" id="file-input" name="files[]" accept="image/*" multiple hidden>
            <div class="dropzone-icon" aria-hidden="true">⇩</div>
            <p><strong><?= e(t('upload.drop_here')) ?></strong> <?= e(t('upload.drag_or')) ?> <span class="link"><?= e(t('upload.click_choose')) ?></span></p>
            <p class="muted small"><?= e(t('upload.drop_anywhere')) ?></p>
        </div>

        <div class="queue" id="queue" hidden></div>

        <fieldset class="category-picker">
            <legend><?= e(t('upload.batch_categories')) ?></legend>
            <div class="chips" id="upload-categories">
                <?php foreach ($categories as $category): ?>
                    <label class="chip chip-toggle">
                        <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>">
                        <span><?= e($category['name']) ?></span>
                    </label>
                <?php endforeach; ?>
                <span class="muted small" id="no-categories-note"<?= $categories ? ' hidden' : '' ?>>
                    <?= e(t('upload.no_categories')) ?>
                </span>
            </div>
            <div class="inline-form">
                <input type="text" id="new-category" maxlength="40" placeholder="<?= e(t('upload.new_category_placeholder')) ?>" autocomplete="off">
                <button type="button" class="btn btn-ghost" id="create-category"><?= e(t('upload.create_category')) ?></button>
            </div>
        </fieldset>

        <div class="upload-actions">
            <div class="progress" id="progress" hidden>
                <div class="progress-bar" id="progress-bar"></div>
            </div>
            <span class="muted small" id="upload-status"></span>
            <button type="submit" class="btn btn-primary" id="upload-submit" disabled><?= e(t('upload.submit')) ?></button>
        </div>
    </form>
</section>

<div class="lightbox" id="lightbox" hidden>
    <button type="button" class="lb-close" id="lb-close" aria-label="<?= e(t('common.close')) ?>">✕</button>
    <button type="button" class="lb-nav lb-prev" id="lb-prev" aria-label="<?= e(t('common.prev')) ?>">‹</button>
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

                <label for="lb-category-select"><?= e(t('gallery.category_label')) ?></label>
                <select id="lb-category-select" name="categories[]">
                    <option value=""><?= e(t('gallery.uncategorized')) ?></option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary btn-sm" type="submit"><?= e(t('gallery.change_category')) ?></button>
                <p class="lb-form-note" id="lb-category-note" hidden></p>
            </form>
        <?php else: ?>
            <p class="lb-form-note muted small">
                <?= e(t('gallery.no_categories_lightbox')) ?> <a class="link" href="admin.php"><?= e(t('gallery.create_in_manage')) ?></a> <?= e(t('gallery.to_classify')) ?>
            </p>
        <?php endif; ?>
    </figure>
    <button type="button" class="lb-nav lb-next" id="lb-next" aria-label="<?= e(t('common.next')) ?>">›</button>
</div>

<?php render_footer(); ?>
