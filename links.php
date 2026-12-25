<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/links.php';

require_login();

/* --------------------------------------------------------------------------
 * Ações (POST) — sempre redirecionam de volta para links.php (padrão PRG)
 * ----------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['csrf'] ?? null;

    if (!csrf_verify(is_string($token) ? $token : null)) {
        flash('error', t('flash.session_expired'));
        redirect('links.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'add_link':
            $rawUrl = trim((string) ($_POST['url'] ?? ''));
            if ($rawUrl === '') {
                flash('error', t('flash.link_url_required'));
                break;
            }

            $url = normalize_link_url($rawUrl);
            if ($url === null) {
                flash('error', t('flash.link_url_invalid', ['url' => $rawUrl]));
                break;
            }

            if (find_link_by_url($url) !== null) {
                flash('info', t('flash.link_exists', ['url' => $url]));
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

            // Busca título, miniatura e ícone no site de origem.
            $metadata = link_fetch_metadata($url);

            if ($metadata['error'] === 'blocked') {
                flash('error', t('flash.link_blocked'));
                break;
            }

            $linkId = create_link([
                'url'        => $url,
                'title'      => $metadata['title'],
                'host'       => $metadata['host'],
                'thumbnail'  => $metadata['thumbnail'],
                'icon'       => $metadata['icon'],
                'provider'   => link_provider_from_url($url),
                'video_id'   => link_youtube_id($url),
                'author'     => $metadata['author'],
                'categories' => $categoryIds,
            ]);

            if ($linkId <= 0) {
                flash('error', t('flash.link_create_failed'));
                break;
            }

            if ($metadata['ok']) {
                flash('success', t('flash.link_added', ['title' => $metadata['title']]));
            } else {
                flash('info', t('flash.link_saved_basic', ['reason' => t('links.reason_fetch')]));
            }
            break;

        case 'update_link_categories':
            $linkId = (int) ($_POST['link_id'] ?? 0);
            if ($linkId <= 0 || find_link($linkId) === null) {
                flash('error', t('flash.link_not_found'));
                break;
            }
            $requested = array_values(array_filter(
                array_map('intval', (array) ($_POST['categories'] ?? [])),
                static fn (int $id): bool => $id > 0
            ));
            set_link_categories($linkId, $requested);
            flash(
                'success',
                $requested === [] ? t('flash.link_uncategorized') : t('flash.link_category_updated')
            );
            break;

        case 'delete_link':
            $linkId = (int) ($_POST['link_id'] ?? 0);
            if ($linkId > 0 && delete_link($linkId)) {
                flash('success', t('flash.link_deleted'));
            } else {
                flash('error', t('flash.link_not_found'));
            }
            break;

        default:
            flash('error', t('flash.unknown_action'));
    }

    $target         = 'links.php';
    $returnCategory = (int) ($_POST['return_category'] ?? 0);
    if ($returnCategory > 0) {
        $target .= '?category=' . $returnCategory;
    }

    redirect($target);
}

/* --------------------------------------------------------------------------
 * Página
 * ----------------------------------------------------------------------- */
// Links antigos que ficaram só com o nome do serviço no título ("Instagram")
// buscam o título de novo no site de origem, uma única vez.
link_refresh_generic_titles();

$categories = all_categories();

$activeCategory = isset($_GET['category']) ? (int) $_GET['category'] : 0;
if ($activeCategory > 0 && find_category($activeCategory) === null) {
    $activeCategory = 0;
}

$links      = list_links($activeCategory > 0 ? $activeCategory : null);
$totalLinks = count_links();
$csrf       = csrf_token();

render_header(t('links.title'), 'links');
?>

<header class="panel-head links-head">
    <div class="title-row">
        <h1><?= e(t('links.title')) ?></h1>
        <?= help_tip(t('links.intro')) ?>
    </div>
</header>

<div class="toolbar links-toolbar">
    <div class="filters" role="navigation" aria-label="<?= e(t('links.filter_aria')) ?>">
        <a class="chip<?= $activeCategory === 0 ? ' is-active' : '' ?>" href="links.php">
            <?= e(t('nav.all')) ?>
            <span class="count"><?= $totalLinks ?></span>
        </a>
        <?php foreach ($categories as $category): ?>
            <a class="chip<?= $activeCategory === (int) $category['id'] ? ' is-active' : '' ?>"
               href="links.php?category=<?= $category['id'] ?>">
                <?= e($category['name']) ?>
                <span class="count"><?= $category['links'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="toolbar-actions">
        <a class="btn btn-primary" href="#links-add">
            <span aria-hidden="true">⇩</span> <?= e(t('links.new_link')) ?>
        </a>
    </div>
</div>

<?php if (!$links): ?>
    <div class="empty-state">
        <div class="empty-icon" aria-hidden="true">🔗</div>
        <h2><?= e(t('links.empty_title')) ?></h2>
        <p><?= e($activeCategory > 0 ? t('links.empty_category') : t('links.empty_all')) ?></p>
    </div>
<?php else: ?>
    <?php
    // Organização da lista: vídeos do YouTube em um grupo e os links de sites
    // em outro. Quando só há um tipo, a grade aparece sem títulos de seção.
    $videoLinks = array_values(array_filter($links, static fn (array $link): bool => $link['type'] === 'video'));
    $siteLinks  = array_values(array_filter($links, static fn (array $link): bool => $link['type'] !== 'video'));

    $sections = ($videoLinks !== [] && $siteLinks !== [])
        ? [
            ['title' => t('links.section_youtube'), 'items' => $videoLinks],
            ['title' => t('links.section_sites'), 'items' => $siteLinks],
        ]
        : [['title' => '', 'items' => $links]];

    $renderLinkCard = static function (array $link) use ($categories, $csrf, $activeCategory): void {
        $selected = array_column($link['categories'], 'id');
        $isVideo  = $link['type'] === 'video';
        $brand    = (string) $link['brand'];
        $hostText = $link['author'] !== '' ? $link['author'] : $link['host'];
        $kind     = (string) ($link['kind'] ?? 'site');
        ?>
        <div class="link-item">
            <span class="link-kicker"><?= e(t('links.kicker_' . $kind)) ?></span>
            <article class="link-card<?= $isVideo ? ' is-video' : '' ?>">
                <a class="link-thumb" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"
                   aria-label="<?= e(t('links.open_aria', ['title' => $link['title']])) ?>">
                    <?php if ($link['thumbnail_url'] !== ''): ?>
                        <img src="<?= e($link['thumbnail_url']) ?>" alt="<?= e(t('links.thumbnail_alt', ['title' => $link['title']])) ?>"
                             loading="lazy" decoding="async">
                    <?php else: ?>
                        <span class="link-thumb-empty" aria-hidden="true"><?= e(link_initial($link['host'])) ?></span>
                    <?php endif; ?>
                    <?php if ($isVideo): ?>
                        <span class="link-play" aria-hidden="true"></span>
                    <?php endif; ?>
                </a>

                <div class="link-body">
                    <div class="link-head">
                        <?php if ($brand !== ''): ?>
                            <span class="link-icon link-icon-brand link-icon-<?= e($brand) ?>" aria-hidden="true"><?= link_brand_svg($brand) ?></span>
                        <?php elseif ($link['icon_url'] !== ''): ?>
                            <img class="link-icon" src="<?= e($link['icon_url']) ?>" alt="" width="28" height="28" loading="lazy">
                        <?php else: ?>
                            <span class="link-icon link-icon-fallback" aria-hidden="true"><?= e(link_initial($link['host'])) ?></span>
                        <?php endif; ?>
                        <div class="link-head-text">
                            <span class="link-host" title="<?= e($hostText) ?>"><?= e($hostText) ?></span>
                            <a class="link-title" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"
                               title="<?= e($link['title']) ?>"><?= e($link['title']) ?></a>
                        </div>
                    </div>

                    <div class="chips chips-sm">
                        <?php foreach ($link['categories'] as $category): ?>
                            <a class="chip chip-sm" href="links.php?category=<?= $category['id'] ?>"><?= e($category['name']) ?></a>
                        <?php endforeach; ?>
                        <?php if (!$link['categories']): ?>
                            <span class="muted small"><?= e(t('gallery.uncategorized')) ?></span>
                        <?php endif; ?>
                    </div>

                    <p class="link-meta muted small"><?= e(format_date($link['created_at'])) ?></p>

                    <div class="link-actions">
                        <?php if ($categories): ?>
                            <form method="post" action="links.php" class="link-cat-form">
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="update_link_categories">
                                <input type="hidden" name="link_id" value="<?= $link['id'] ?>">
                                <?php if ($activeCategory > 0): ?>
                                    <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
                                <?php endif; ?>
                                <select name="categories[]" aria-label="<?= e(t('gallery.category_label')) ?>">
                                    <option value=""><?= e(t('gallery.uncategorized')) ?></option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= $category['id'] ?>"<?= in_array($category['id'], $selected, true) ? ' selected' : '' ?>>
                                            <?= e($category['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn-icon" type="submit"
                                        title="<?= e(t('gallery.change_category')) ?>"
                                        aria-label="<?= e(t('gallery.change_category')) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>
                                    </svg>
                                </button>
                            </form>
                        <?php endif; ?>

                        <form method="post" action="links.php" class="link-delete-form"
                              data-confirm="<?= e(t('links.confirm_delete', ['title' => $link['title']])) ?>">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="delete_link">
                            <input type="hidden" name="link_id" value="<?= $link['id'] ?>">
                            <?php if ($activeCategory > 0): ?>
                                <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
                            <?php endif; ?>
                            <button class="btn-icon btn-icon-danger" type="submit"
                                    title="<?= e(t('common.delete')) ?>"
                                    aria-label="<?= e(t('links.delete_aria', ['title' => $link['title']])) ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                     stroke-linecap="round" aria-hidden="true" focusable="false">
                                    <path d="M18 6L6 18M6 6l12 12"/>
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
            </article>
        </div>
        <?php
    };
    ?>

    <?php foreach ($sections as $section): ?>
        <?php if ($section['title'] !== ''): ?>
            <section class="link-section">
                <h2 class="link-section-title">
                    <?= e($section['title']) ?>
                    <span class="count"><?= count($section['items']) ?></span>
                </h2>
        <?php endif; ?>
        <div class="link-grid">
            <?php foreach ($section['items'] as $link): ?>
                <?php $renderLinkCard($link); ?>
            <?php endforeach; ?>
        </div>
        <?php if ($section['title'] !== ''): ?>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<section class="panel links-panel" id="links-add">
    <div class="panel-head">
        <h2><?= e(t('links.add_title')) ?></h2>
    </div>

    <form id="links-form" class="links-form" method="post" action="links.php">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="add_link">
        <?php if ($activeCategory > 0): ?>
            <input type="hidden" name="return_category" value="<?= $activeCategory ?>">
        <?php endif; ?>

        <div class="links-url-row">
            <label class="links-url-label" for="link-url"><?= e(t('links.url_label')) ?></label>
            <input type="text" id="link-url" name="url" maxlength="2000" required autocomplete="off"
                   inputmode="url" spellcheck="false" placeholder="<?= e(t('links.url_placeholder')) ?>">
        </div>

        <fieldset class="category-picker">
            <legend><?= e(t('links.categories_label')) ?></legend>
            <div class="chips" id="links-categories">
                <?php foreach ($categories as $category): ?>
                    <label class="chip chip-toggle">
                        <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>"
                            <?= $activeCategory === $category['id'] ? 'checked' : '' ?>>
                        <span><?= e($category['name']) ?></span>
                    </label>
                <?php endforeach; ?>
                <span class="muted small" id="links-no-categories"<?= $categories ? ' hidden' : '' ?>>
                    <?= e(t('upload.no_categories')) ?>
                </span>
            </div>
            <div class="inline-form">
                <input type="text" id="links-new-category" maxlength="40" placeholder="<?= e(t('links.new_category_placeholder')) ?>" autocomplete="off">
                <button type="button" class="btn btn-ghost" id="links-create-category"><?= e(t('links.create_category')) ?></button>
            </div>
        </fieldset>

        <div class="links-actions">
            <button type="submit" class="btn btn-primary" id="links-submit"
                    data-fetching-label="<?= e(t('js.link_fetching')) ?>"><?= e(t('links.add')) ?></button>
        </div>
    </form>
</section>

<?php render_footer(); ?>

