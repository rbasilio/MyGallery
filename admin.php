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
        flash('error', 'Sessão expirada. Tente novamente.');
        redirect('admin.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'create_category':
            $name = normalize_category_name((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                flash('error', 'Informe o nome da categoria.');
                break;
            }
            if (category_exists($name)) {
                flash('info', 'A categoria "' . $name . '" já existe.');
                break;
            }
            find_or_create_category($name);
            flash('success', 'Categoria "' . $name . '" criada.');
            break;

        case 'rename_category':
            $id   = (int) ($_POST['id'] ?? 0);
            $name = normalize_category_name((string) ($_POST['name'] ?? ''));
            if ($id <= 0 || $name === '') {
                flash('error', 'Dados inválidos para renomear a categoria.');
                break;
            }
            if (rename_category($id, $name)) {
                flash('success', 'Categoria renomeada para "' . $name . '".');
            } elseif (category_exists($name)) {
                flash('error', 'Já existe uma categoria com o nome "' . $name . '".');
            } else {
                flash('error', 'Categoria não encontrada.');
            }
            break;

        case 'delete_category':
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                flash('error', 'Categoria inválida.');
                break;
            }
            $category = find_category($id);
            if (!delete_category($id)) {
                flash('error', 'Categoria não encontrada.');
                break;
            }
            flash('success', 'Categoria "' . ($category['name'] ?? '') . '" excluída. As imagens foram mantidas.');
            break;

        case 'update_image_categories':
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId <= 0 || find_image($imageId) === null) {
                flash('error', 'Imagem não encontrada.');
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
                    ? 'Imagem ficou sem categoria.'
                    : ($total === 1 ? 'Categoria da imagem atualizada.' : 'Categorias da imagem atualizadas.')
            );
            break;

        case 'delete_image':
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId > 0 && delete_image($imageId)) {
                flash('success', 'Imagem excluída.');
            } else {
                flash('error', 'Imagem não encontrada.');
            }
            break;

        default:
            flash('error', 'Ação desconhecida.');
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

render_header('Gerenciar', 'admin');
?>

<section class="panel">
    <div class="panel-head">
        <h1>Gerenciar categorias</h1>
        <p class="muted">Crie, renomeie ou exclua categorias. Excluir uma categoria não remove as imagens da galeria.</p>
    </div>

    <form method="post" action="admin.php" class="inline-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create_category">
        <input type="text" name="name" maxlength="40" placeholder="Nome da nova categoria" required autocomplete="off">
        <button class="btn btn-primary" type="submit">Criar categoria</button>
    </form>

    <div class="category-admin-list">
        <?php if (!$categories): ?>
            <p class="muted">Nenhuma categoria criada ainda.</p>
        <?php endif; ?>

        <?php foreach ($categories as $category): ?>
            <div class="category-admin-row">
                <form method="post" action="admin.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="rename_category">
                    <input type="hidden" name="id" value="<?= $category['id'] ?>">
                    <input type="text" name="name" value="<?= e($category['name']) ?>" maxlength="40" required autocomplete="off">
                    <span class="count"><?= $category['total'] ?> imagem(ns)</span>
                    <button class="btn btn-ghost btn-sm" type="submit">Renomear</button>
                </form>
                <form method="post" action="admin.php"
                      data-confirm="Excluir a categoria &quot;<?= e($category['name']) ?>&quot;? As imagens continuarão na galeria.">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="id" value="<?= $category['id'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <h1>Imagens (<?= count($images) ?>)</h1>
        <p class="muted">Marque as categorias de cada imagem e clique em "Salvar".</p>
    </div>

    <?php if (!$images): ?>
        <p class="muted">
            Nenhuma imagem enviada. <a class="link" href="index.php">Enviar imagens na galeria</a>.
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
                                <p class="muted small">Crie categorias acima para classificar esta imagem.</p>
                            <?php endif; ?>

                            <div class="admin-actions">
                                <button class="btn btn-primary btn-sm" type="submit"<?= $categories ? '' : ' disabled' ?>>Salvar categorias</button>
                                <a class="btn btn-ghost btn-sm" href="<?= e($image['url']) ?>" target="_blank" rel="noopener">Abrir original</a>
                            </div>
                        </form>

                        <form method="post" action="admin.php" class="admin-form"
                              data-confirm="Excluir definitivamente a imagem &quot;<?= e($image['original_name']) ?>&quot;?">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="delete_image">
                            <input type="hidden" name="image_id" value="<?= $image['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Excluir imagem</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php render_footer(); ?>
