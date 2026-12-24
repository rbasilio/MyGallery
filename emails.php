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
        flash('error', 'Sessão expirada. Tente novamente.');
        redirect('emails.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'create_email':
            $email = normalize_email((string) ($_POST['email'] ?? ''));

            if ($email === '') {
                flash('error', 'Informe o e-mail que deseja autorizar.');
                break;
            }
            if (!is_valid_email($email)) {
                flash('error', 'E-mail inválido: "' . $email . '".');
                break;
            }
            if (authorized_email_exists($email)) {
                flash('info', 'O e-mail "' . $email . '" já está autorizado.');
                break;
            }
            if (create_authorized_email($email) === null) {
                flash('error', 'Não foi possível autorizar o e-mail "' . $email . '".');
                break;
            }
            flash('success', 'E-mail "' . $email . '" autorizado.');
            break;

        case 'update_email':
            $id    = (int) ($_POST['id'] ?? 0);
            $email = normalize_email((string) ($_POST['email'] ?? ''));
            $row   = find_authorized_email($id);

            if ($row === null) {
                flash('error', 'E-mail não encontrado.');
                break;
            }
            if ($row['email'] === $currentEmail) {
                flash('error', 'Você não pode alterar o e-mail da sua própria conta.');
                break;
            }
            if ($email === '') {
                flash('error', 'Informe o novo e-mail.');
                break;
            }
            if (!is_valid_email($email)) {
                flash('error', 'E-mail inválido: "' . $email . '".');
                break;
            }
            if (update_authorized_email($id, $email)) {
                flash('success', 'E-mail alterado de "' . $row['email'] . '" para "' . $email . '".');
            } elseif (authorized_email_exists($email, $id)) {
                flash('error', 'O e-mail "' . $email . '" já está autorizado.');
            } else {
                flash('error', 'Não foi possível alterar o e-mail.');
            }
            break;

        case 'delete_email':
            $id  = (int) ($_POST['id'] ?? 0);
            $row = find_authorized_email($id);

            if ($row === null) {
                flash('error', 'E-mail não encontrado.');
                break;
            }
            if ($row['email'] === $currentEmail) {
                flash('error', 'Você não pode remover o e-mail da sua própria conta.');
                break;
            }
            if (!delete_authorized_email($id)) {
                flash('error', 'Não foi possível remover o e-mail "' . $row['email'] . '".');
                break;
            }
            flash('success', 'E-mail "' . $row['email'] . '" removido. Essa conta não consegue mais entrar.');
            break;

        default:
            flash('error', 'Ação desconhecida.');
    }

    redirect('emails.php');
}

$emails = all_authorized_emails();
$csrf   = csrf_token();

render_header('Acessos', 'emails');
?>

<section class="panel">
    <div class="panel-head">
        <h1>E-mails autorizados</h1>
        <p class="muted">
            Somente contas Google com um dos e-mails abaixo conseguem entrar na galeria.
            Você não pode alterar nem remover o e-mail da sua própria conta.
        </p>
    </div>

    <form method="post" action="emails.php" class="inline-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create_email">
        <input type="email" name="email" maxlength="254" placeholder="nome@gmail.com" required
               autocomplete="off" spellcheck="false" aria-label="Novo e-mail autorizado">
        <button class="btn btn-primary" type="submit">Autorizar e-mail</button>
    </form>

    <div class="email-list">
        <?php if (!$emails): ?>
            <p class="muted">
                Nenhum e-mail autorizado — ninguém conseguirá entrar na galeria. Autorize um e-mail acima.
            </p>
        <?php endif; ?>

        <?php foreach ($emails as $row): ?>
            <?php $isSelf = $row['email'] === $currentEmail; ?>
            <div class="email-row">
                <form method="post" action="emails.php" class="inline-form email-row-form">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update_email">
                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                    <input type="email" name="email" value="<?= e($row['email']) ?>" maxlength="254" required
                           autocomplete="off" spellcheck="false" aria-label="E-mail autorizado"
                           <?= $isSelf ? 'disabled' : '' ?>>
                    <span class="count">
                        <?= $isSelf ? 'você' : date('d/m/Y', strtotime($row['created_at']) ?: time()) ?>
                    </span>
                    <?php if (!$isSelf): ?>
                        <button class="btn btn-ghost btn-sm" type="submit">Salvar</button>
                    <?php endif; ?>
                </form>
                <?php if (!$isSelf): ?>
                    <form method="post" action="emails.php"
                          data-confirm="Remover o acesso de <?= e($row['email']) ?>? Essa conta não conseguirá mais entrar na galeria.">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="delete_email">
                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                        <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php render_footer(); ?>
