<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';

require_login();

/* --------------------------------------------------------------------------
 * Ações (POST) — sempre redirecionam de volta para admin.php (padrão PRG)
 * ----------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['csrf'] ?? null;

    if (!csrf_verify(is_string($token) ? $token : null)) {
        flash('error', t('flash.session_expired'));
        redirect('admin.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'create_category':
            $name = normalize_category_name((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                flash('error', t('flash.category_name_required'));
                break;
            }
            if (category_exists($name)) {
                flash('info', t('flash.category_exists', ['name' => $name]));
                break;
            }
            find_or_create_category($name);
            flash('success', t('flash.category_created', ['name' => $name]));
            break;

        case 'rename_category':
            $id   = (int) ($_POST['id'] ?? 0);
            $name = normalize_category_name((string) ($_POST['name'] ?? ''));
            if ($id <= 0 || $name === '') {
                flash('error', t('flash.category_rename_invalid'));
                break;
            }
            if (rename_category($id, $name)) {
                flash('success', t('flash.category_renamed', ['name' => $name]));
            } elseif (category_exists($name)) {
                flash('error', t('flash.category_name_taken', ['name' => $name]));
            } else {
                flash('error', t('flash.category_not_found'));
            }
            break;

        case 'delete_category':
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                flash('error', t('flash.category_invalid'));
                break;
            }
            $category = find_category($id);
            if (!delete_category($id)) {
                flash('error', t('flash.category_not_found'));
                break;
            }
            flash('success', t('flash.category_deleted', ['name' => (string) ($category['name'] ?? '')]));
            break;

        case 'update_image_categories':
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId <= 0 || find_image($imageId) === null) {
                flash('error', t('flash.image_not_found'));
                break;
            }
            $requested = array_filter(
                (array) ($_POST['categories'] ?? []),
                static fn ($value): bool => (string) $value !== ''
            );
            set_image_categories($imageId, (array) ($_POST['categories'] ?? []));
            $total = count($requested);
            flash(
                'success',
                $total === 0
                    ? t('flash.image_uncategorized')
                    : ($total === 1 ? t('flash.image_category_updated') : t('flash.image_categories_updated'))
            );
            break;

        case 'delete_image':
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId > 0 && delete_image($imageId)) {
                flash('success', t('flash.image_deleted'));
            } else {
                flash('error', t('flash.image_not_found'));
            }
            break;

        default:
            flash('error', t('flash.unknown_action'));
    }

    /* Volta para a página de origem quando a ação foi disparada na galeria. */
    $target = 'admin.php';
    if (($_POST['return'] ?? '') === 'index.php') {
        $target = 'index.php';
        $returnCategory = (int) ($_POST['return_category'] ?? 0);
        if ($returnCategory > 0) {
            $target .= '?category=' . $returnCategory;
        }
    }

    redirect($target);
}

$categories = all_categories();
$images     = list_images();
$csrf       = csrf_token();

render_header(t('nav.manage'), 'admin');
?>

<section class="panel">
    <div class="panel-head">
        <div class="title-row">
            <h1><?= e(t('admin.categories_title')) ?></h1>
            <?= help_tip(t('admin.categories_intro')) ?>
        </div>
    </div>

    <form method="post" action="admin.php" class="inline-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create_category">
        <input type="text" name="name" maxlength="40" placeholder="<?= e(t('admin.new_category_placeholder')) ?>" required autocomplete="off">
        <button class="btn btn-primary" type="submit"><?= e(t('admin.create_category')) ?></button>
    </form>

    <div class="category-admin-list">
        <?php if (!$categories): ?>
            <p class="muted"><?= e(t('admin.no_categories')) ?></p>
        <?php endif; ?>

        <?php foreach ($categories as $category): ?>
            <div class="category-admin-row">
                <form method="post" action="admin.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="rename_category">
                    <input type="hidden" name="id" value="<?= $category['id'] ?>">
                    <input type="text" name="name" value="<?= e($category['name']) ?>" maxlength="40" required autocomplete="off">
                    <span class="count"><?= e(t('admin.image_count', ['n' => $category['total']])) ?></span>
                    <span class="count"><?= e(t('admin.link_count', ['n' => $category['links'] ?? 0])) ?></span>
                    <span class="count"><?= e(t('admin.prompt_count', ['n' => $category['prompts'] ?? 0])) ?></span>
                    <button class="btn btn-ghost btn-sm" type="submit"><?= e(t('admin.rename')) ?></button>
                </form>
                <form method="post" action="admin.php"
                      data-confirm="<?= e(t('admin.confirm_delete_category', ['name' => $category['name']])) ?>">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="id" value="<?= $category['id'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit"><?= e(t('common.delete')) ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <div class="title-row">
            <h1><?= e(t('admin.images_title', ['n' => count($images)])) ?></h1>
            <?= help_tip(t('admin.images_intro')) ?>
        </div>
    </div>

    <?php if (!$images): ?>
        <p class="muted">
            <?= e(t('admin.no_images')) ?> <a class="link" href="index.php"><?= e(t('admin.upload_link')) ?></a>.
        </p>
    <?php else: ?>
        <div class="admin-images">
            <?php foreach ($images as $image): ?>
                <?php $selected = array_column($image['categories'], 'id'); ?>
                <article class="admin-card">
                    <div class="admin-thumb">
                        <img src="<?= e($image['url']) ?>" alt="<?= e($image['original_name']) ?>" loading="lazy" decoding="async">
                    </div>
                    <div class="admin-body">
                        <p class="admin-name" title="<?= e($image['original_name']) ?>"><?= e($image['original_name']) ?></p>
                        <p class="muted small">
                            <?= $image['width'] ?>×<?= $image['height'] ?> ·
                            <?= e(format_bytes($image['size'])) ?> ·
                            <?= e(format_date($image['created_at'])) ?>
                        </p>

                        <form method="post" action="admin.php" class="admin-form">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="update_image_categories">
                            <input type="hidden" name="image_id" value="<?= $image['id'] ?>">

                            <?php if ($categories): ?>
                                <div class="chips">
                                    <?php foreach ($categories as $category): ?>
                                        <label class="chip chip-toggle">
                                            <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>"
                                                <?= in_array($category['id'], $selected, true) ? 'checked' : '' ?>>
                                            <span><?= e($category['name']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="muted small"><?= e(t('admin.create_categories_first')) ?></p>
                            <?php endif; ?>

                            <div class="admin-actions">
                                <button class="btn btn-primary btn-sm" type="submit"<?= $categories ? '' : ' disabled' ?>><?= e(t('admin.save_categories')) ?></button>
                                <a class="btn btn-ghost btn-sm" href="<?= e($image['url']) ?>" target="_blank" rel="noopener"><?= e(t('admin.open_original')) ?></a>
                            </div>
                        </form>

                        <form method="post" action="admin.php" class="admin-form"
                              data-confirm="<?= e(t('admin.confirm_delete_image', ['name' => $image['original_name']])) ?>">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="delete_image">
                            <input type="hidden" name="image_id" value="<?= $image['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit"><?= e(t('admin.delete_image')) ?></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
