<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/layout.php';

require_login();

$currentUser  = current_user();
$currentEmail = (string) $currentUser['email'];

/* --------------------------------------------------------------------------
 * Ações (POST) — sempre redirecionam de volta para emails.php (padrão PRG)
 * ----------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['csrf'] ?? null;

    if (!csrf_verify(is_string($token) ? $token : null)) {
        flash('error', t('flash.session_expired'));
        redirect('emails.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'create_email':
            $email = normalize_email((string) ($_POST['email'] ?? ''));

            if ($email === '') {
                flash('error', t('flash.email_required'));
                break;
            }
            if (!is_valid_email($email)) {
                flash('error', t('flash.email_invalid', ['email' => $email]));
                break;
            }
            if (authorized_email_exists($email)) {
                flash('info', t('flash.email_exists', ['email' => $email]));
                break;
            }
            if (create_authorized_email($email) === null) {
                flash('error', t('flash.email_create_failed', ['email' => $email]));
                break;
            }
            flash('success', t('flash.email_created', ['email' => $email]));
            break;

        case 'update_email':
            $id    = (int) ($_POST['id'] ?? 0);
            $email = normalize_email((string) ($_POST['email'] ?? ''));
            $row   = find_authorized_email($id);

            if ($row === null) {
                flash('error', t('flash.email_not_found'));
                break;
            }
            if ($row['email'] === $currentEmail) {
                flash('error', t('flash.email_self_update'));
                break;
            }
            if ($email === '') {
                flash('error', t('flash.email_new_required'));
                break;
            }
            if (!is_valid_email($email)) {
                flash('error', t('flash.email_invalid', ['email' => $email]));
                break;
            }
            if (update_authorized_email($id, $email)) {
                flash('success', t('flash.email_updated', ['old' => $row['email'], 'new' => $email]));
            } elseif (authorized_email_exists($email, $id)) {
                flash('error', t('flash.email_exists', ['email' => $email]));
            } else {
                flash('error', t('flash.email_update_failed'));
            }
            break;

        case 'delete_email':
            $id  = (int) ($_POST['id'] ?? 0);
            $row = find_authorized_email($id);

            if ($row === null) {
                flash('error', t('flash.email_not_found'));
                break;
            }
            if ($row['email'] === $currentEmail) {
                flash('error', t('flash.email_self_delete'));
                break;
            }
            if (!delete_authorized_email($id)) {
                flash('error', t('flash.email_delete_failed', ['email' => $row['email']]));
                break;
            }
            flash('success', t('flash.email_deleted', ['email' => $row['email']]));
            break;

        default:
            flash('error', t('flash.unknown_action'));
    }

    redirect('emails.php');
}

$emails = all_authorized_emails();
$csrf   = csrf_token();

render_header(t('nav.access'), 'emails');
?>

<section class="panel">
    <div class="panel-head">
        <div class="title-row">
            <h1><?= e(t('emails.title')) ?></h1>
            <?= help_tip(t('emails.intro')) ?>
        </div>
    </div>

    <form method="post" action="emails.php" class="inline-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create_email">
        <input type="email" name="email" maxlength="254" placeholder="<?= e(t('emails.placeholder')) ?>" required
               autocomplete="off" spellcheck="false" aria-label="<?= e(t('emails.new_aria')) ?>">
        <button class="btn btn-primary" type="submit"><?= e(t('emails.add_button')) ?></button>
    </form>

    <div class="email-list">
        <?php if (!$emails): ?>
            <p class="muted"><?= e(t('emails.empty')) ?></p>
        <?php endif; ?>

        <?php foreach ($emails as $row): ?>
            <?php $isSelf = $row['email'] === $currentEmail; ?>
            <div class="email-row">
                <form method="post" action="emails.php" class="inline-form email-row-form">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update_email">
                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                    <input type="email" name="email" value="<?= e($row['email']) ?>" maxlength="254" required
                           autocomplete="off" spellcheck="false" aria-label="<?= e(t('emails.row_aria')) ?>"
                           <?= $isSelf ? 'disabled' : '' ?>>
                    <span class="count">
                        <?= e($isSelf ? t('emails.you') : format_day($row['created_at'])) ?>
                    </span>
                    <?php if (!$isSelf): ?>
                        <button class="btn btn-ghost btn-sm" type="submit"><?= e(t('common.save')) ?></button>
                    <?php endif; ?>
                </form>
                <?php if (!$isSelf): ?>
                    <form method="post" action="emails.php"
                          data-confirm="<?= e(t('emails.confirm_delete', ['email' => $row['email']])) ?>">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_email">
                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                        <button class="btn btn-danger btn-sm" type="submit"><?= e(t('common.delete')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php render_footer(); ?>
