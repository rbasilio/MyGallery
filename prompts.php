<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/prompts.php';

require_login();

/* --------------------------------------------------------------------------
 * Ações (POST) — sempre redirecionam de volta para prompts.php (padrão PRG)
 * ----------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['csrf'] ?? null;

    if (!csrf_verify(is_string($token) ? $token : null)) {
        flash('error', t('flash.session_expired'));
        redirect('prompts.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'add_prompt':
            $text = prompt_normalize_text((string) ($_POST['text'] ?? ''));
            if ($text === '') {
                flash('error', t('flash.prompt_text_required'));
                break;
            }

            $categoryIds     = array_map('intval', (array) ($_POST['categories'] ?? []));
            $categoryIds     = array_values(array_filter($categoryIds, static fn (int $id): bool => $id > 0));
            $newCategoryName = normalize_category_name((string) ($_POST['new_category'] ?? ''));
            if ($newCategoryName !== '') {
                $newId = find_or_create_category($newCategoryName);
                if ($newId !== null) {
                    $categoryIds[] = $newId;
                }
            }
            $categoryIds = array_values(array_unique($categoryIds));

            $title    = prompt_normalize_title((string) ($_POST['title'] ?? ''));
            $promptId = create_prompt([
                'title'      => $title,
                'text'       => $text,
                'categories' => $categoryIds,
            ]);

            if ($promptId <= 0) {
                flash('error', t('flash.prompt_create_failed'));
                break;
            }

            flash('success', t('flash.prompt_added', [
                'title' => prompt_display_title(['id' => $promptId, 'title' => $title, 'text' => $text]),
            ]));
            break;

        case 'update_prompt':
            $promptId = (int) ($_POST['prompt_id'] ?? 0);
            if ($promptId <= 0 || find_prompt($promptId) === null) {
                flash('error', t('flash.prompt_not_found'));
                break;
            }

            $text = prompt_normalize_text((string) ($_POST['text'] ?? ''));
            if ($text === '') {
                flash('error', t('flash.prompt_text_required'));
                break;
            }

            $requested = array_values(array_filter(
                array_map('intval', (array) ($_POST['categories'] ?? [])),
                static fn (int $id): bool => $id > 0
            ));

            $updated = update_prompt($promptId, [
                'title'      => prompt_normalize_title((string) ($_POST['title'] ?? '')),
                'text'       => $text,
                'categories' => $requested,
            ]);

            flash(
                $updated ? 'success' : 'error',
                $updated ? t('flash.prompt_updated') : t('flash.prompt_update_failed')
            );
            break;

        case 'delete_prompt':
            $promptId = (int) ($_POST['prompt_id'] ?? 0);
            if ($promptId > 0 && delete_prompt($promptId)) {
                flash('success', t('flash.prompt_deleted'));
            } else {
                flash('error', t('flash.prompt_not_found'));
            }
            break;

        default:
            flash('error', t('flash.unknown_action'));
    }

    $target         = 'prompts.php';
    $returnCategory = (int) ($_POST['return_category'] ?? 0);
    if ($returnCategory > 0) {
        $target .= '?category=' . $returnCategory;
    }

    redirect($target);
}

/* --------------------------------------------------------------------------
 * Página
 * ----------------------------------------------------------------------- */
$categories = all_categories();

$activeCategory = isset($_GET['category']) ? (int) $_GET['category'] : 0;
if ($activeCategory > 0 && find_category($activeCategory) === null) {
    $activeCategory = 0;
}

$prompts      = list_prompts($activeCategory > 0 ? $activeCategory : null);
$totalPrompts = count_prompts();
$csrf         = csrf_token();

render_header(t('prompts.title'), 'prompts');
?>

<header class="panel-head prompts-head">
    <div class="title-row">
        <h1><?= e(t('prompts.title')) ?></h1>
        <?= help_tip(t('prompts.intro')) ?>
    </div>
</header>

<div class="toolbar prompts-toolbar">
    <div class="filters" role="navigation" aria-label="<?= e(t('prompts.filter_aria')) ?>">
        <a class="chip<?= $activeCategory === 0 ? ' is-active' : '' ?>" href="prompts.php">
            <?= e(t('nav.all')) ?>
            <span class="count"><?= $totalPrompts ?></span>
        </a>
        <?php foreach ($categories as $category): ?>
            <a class="chip<?= $activeCategory === (int) $category['id'] ? ' is-active' : '' ?>"
               href="prompts.php?category=<?= $category['id'] ?>">
                <?= e($category['name']) ?>
                <span class="count"><?= $category['prompts'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="toolbar-actions">
        <a class="btn btn-primary" href="#prompts-add">
            <span aria-hidden="true">＋</span> <?= e(t('prompts.new_prompt')) ?>
        </a>
    </div>
</div>

<?php if (!$prompts): ?>
    <div class="empty-state">
        <div class="empty-icon" aria-hidden="true">📝</div>
        <h2><?= e(t('prompts.empty_title')) ?></h2>
        <p><?= e($activeCategory > 0 ? t('prompts.empty_category') : t('prompts.empty_all')) ?></p>
    </div>
<?php else: ?>
    <div class="prompt-list">
        <?php foreach ($prompts as $prompt): ?>
            <?php $selected = array_column($prompt['categories'], 'id'); ?>
            <article class="prompt-card">
                <header class="prompt-head">
                    <h2 class="prompt-title" title="<?= e($prompt['title']) ?>"><?= e($prompt['title']) ?></h2>
                    <div class="chips chips-sm">
                        <?php foreach ($prompt['categories'] as $category): ?>
                            <a class="chip chip-sm" href="prompts.php?category=<?= $category['id'] ?>"><?= e($category['name']) ?></a>
                        <?php endforeach; ?>
                        <?php if (!$prompt['categories']): ?>
                            <span class="muted small"><?= e(t('gallery.uncategorized')) ?></span>
                        <?php endif; ?>
                    </div>
                </header>

                <textarea class="prompt-text" id="prompt-text-<?= $prompt['id'] ?>" rows="<?= $prompt['rows'] ?>"
                          readonly spellcheck="false"
                          aria-label="<?= e(t('prompts.text_aria', ['title' => $prompt['title']])) ?>"><?= e($prompt['text']) ?></textarea>

                <div class="prompt-actions">
                    <p class="prompt-meta muted small">
                        <?= e(format_date($prompt['created_at'])) ?> ·
                        <?= e(t('prompts.chars', ['n' => $prompt['chars']])) ?>
                    </p>
                    <button type="button" class="btn btn-ghost btn-sm" data-copy-prompt="prompt-text-<?= $prompt['id'] ?>"
                            aria-label="<?= e(t('prompts.copy_aria', ['title' => $prompt['title']])) ?>">
                        <span aria-hidden="true">⧉</span> <?= e(t('prompts.copy')) ?>
                    </button>
                    <form method="post" action="prompts.php" class="prompt-delete-form"
                          data-confirm="<?= e(t('prompts.confirm_delete', ['title' => $prompt['title']])) ?>">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_prompt">
                        <input type="hidden" name="prompt_id" value="<?= $prompt['id'] ?>">
                        <?php if ($activeCategory > 0): ?>
                            <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
                        <?php endif; ?>
                        <button class="btn-icon btn-icon-danger" type="submit"
                                title="<?= e(t('common.delete')) ?>"
                                aria-label="<?= e(t('prompts.delete_aria', ['title' => $prompt['title']])) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                 stroke-linecap="round" aria-hidden="true" focusable="false">
                                <path d="M18 6L6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </form>
                </div>

                <details class="prompt-edit">
                    <summary class="btn btn-ghost btn-sm"><?= e(t('prompts.edit')) ?></summary>
                    <form method="post" action="prompts.php" class="prompts-form prompt-edit-form">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="update_prompt">
                        <input type="hidden" name="prompt_id" value="<?= $prompt['id'] ?>">
                        <?php if ($activeCategory > 0): ?>
                            <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
                        <?php endif; ?>

                        <label class="prompt-field">
                            <span><?= e(t('prompts.title_label')) ?></span>
                            <input type="text" name="title" maxlength="<?= MAX_PROMPT_TITLE_CHARS ?>"
                                   value="<?= e($prompt['own_title']) ?>"
                                   placeholder="<?= e(t('prompts.title_placeholder')) ?>" autocomplete="off">
                        </label>

                        <label class="prompt-field">
                            <span><?= e(t('prompts.text_label')) ?></span>
                            <textarea name="text" rows="<?= prompt_textarea_rows($prompt['text'], 4, 12) ?>"
                                      maxlength="<?= MAX_PROMPT_TEXT_CHARS ?>" required><?= e($prompt['text']) ?></textarea>
                        </label>

                        <?php if ($categories): ?>
                            <fieldset class="category-picker">
                                <legend><?= e(t('prompts.categories_label')) ?></legend>
                                <div class="chips">
                                    <?php foreach ($categories as $category): ?>
                                        <label class="chip chip-toggle">
                                            <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>"
                                                <?= in_array($category['id'], $selected, true) ? 'checked' : '' ?>>
                                            <span><?= e($category['name']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        <?php endif; ?>

                        <div class="prompt-form-actions">
                            <button class="btn btn-primary btn-sm" type="submit"><?= e(t('prompts.save')) ?></button>
                        </div>
                    </form>
                </details>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="panel prompts-panel" id="prompts-add">
    <div class="panel-head">
        <h2><?= e(t('prompts.add_title')) ?></h2>
    </div>

    <form id="prompts-form" class="prompts-form" method="post" action="prompts.php">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="add_prompt">
        <?php if ($activeCategory > 0): ?>
            <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
        <?php endif; ?>

        <label class="prompt-field" for="prompt-title">
            <span><?= e(t('prompts.title_label')) ?></span>
            <input type="text" id="prompt-title" name="title" maxlength="<?= MAX_PROMPT_TITLE_CHARS ?>"
                   placeholder="<?= e(t('prompts.title_placeholder')) ?>" autocomplete="off">
        </label>

        <label class="prompt-field" for="prompt-text">
            <span><?= e(t('prompts.text_label')) ?></span>
            <textarea id="prompt-text" name="text" rows="6" maxlength="<?= MAX_PROMPT_TEXT_CHARS ?>" required
                      placeholder="<?= e(t('prompts.text_placeholder')) ?>"></textarea>
        </label>

        <fieldset class="category-picker">
            <legend><?= e(t('prompts.categories_label')) ?></legend>
            <div class="chips" id="prompts-categories">
                <?php foreach ($categories as $category): ?>
                    <label class="chip chip-toggle">
                        <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>"
                            <?= $activeCategory === (int) $category['id'] ? 'checked' : '' ?>>
                        <span><?= e($category['name']) ?></span>
                    </label>
                <?php endforeach; ?>
                <span class="muted small" id="prompts-no-categories"<?= $categories ? ' hidden' : '' ?>>
                    <?= e(t('upload.no_categories')) ?>
                </span>
            </div>
            <div class="inline-form">
                <input type="text" id="prompts-new-category" maxlength="40" placeholder="<?= e(t('prompts.new_category_placeholder')) ?>" autocomplete="off">
                <button type="button" class="btn btn-ghost" id="prompts-create-category"><?= e(t('prompts.create_category')) ?></button>
            </div>
        </fieldset>

        <div class="prompt-form-actions">
            <button type="submit" class="btn btn-primary"><?= e(t('prompts.add')) ?></button>
        </div>
    </form>
</section>

<?php render_footer(); ?>
