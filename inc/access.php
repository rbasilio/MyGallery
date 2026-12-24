<?php
declare(strict_types=1);

/**
 * Contas autorizadas: lista de e-mails que podem entrar na galeria.
 *
 * Os dados ficam em "authorized_emails" no arquivo global data/gallery.json e
 * são gerenciados pela tela "Acessos" (emails.php). Categorias, imagens e links
 * salvos de cada conta ficam em arquivos separados (data/users/), tratados pelo
 * store como dados do usuário da sessão.
 */

/**
 * Normaliza um e-mail para comparação (sem espaços nas pontas e em minúsculas).
 */
function normalize_email(string $email): string
{
    $email = trim($email);

    return function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email);
}

function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Todas as contas autorizadas, em ordem alfabética.
 *
 * @return array<int, array{id:int, email:string, created_at:string}>
 */
function all_authorized_emails(): array
{
    $emails = store_global_read()['authorized_emails'];

    usort($emails, static fn (array $a, array $b): int => strcmp((string) $a['email'], (string) $b['email']));

    return $emails;
}

function find_authorized_email(int $id): ?array
{
    foreach (store_global_read()['authorized_emails'] as $row) {
        if ($row['id'] === $id) {
            return $row;
        }
    }

    return null;
}

/**
 * Verifica se o e-mail já está autorizado (opcionalmente ignorando um ID).
 */
function authorized_email_exists(string $email, ?int $exceptId = null): bool
{
    $key = normalize_email($email);

    foreach (store_global_read()['authorized_emails'] as $row) {
        if ($row['email'] === $key && $row['id'] !== $exceptId) {
            return true;
        }
    }

    return false;
}

/**
 * A conta informada pode entrar na galeria?
 */
function email_is_authorized(string $email): bool
{
    return authorized_email_exists($email);
}

/**
 * Autoriza um novo e-mail. Devolve o ID gerado ou null quando o e-mail é
 * inválido ou já estava autorizado.
 */
function create_authorized_email(string $email): ?int
{
    $email = normalize_email($email);
    if (!is_valid_email($email)) {
        return null;
    }

    return store_global_update(static function (array &$data) use ($email): ?int {
        foreach ($data['authorized_emails'] as $row) {
            if ($row['email'] === $email) {
                return null;
            }
        }

        $id = $data['next_email_id']++;
        $data['authorized_emails'][] = [
            'id'         => $id,
            'email'      => $email,
            'created_at' => date('c'),
        ];

        return $id;
    });
}

/**
 * Troca o e-mail de uma conta autorizada. Devolve false se o registro não
 * existir, se o e-mail for inválido ou se já estiver em uso.
 */
function update_authorized_email(int $id, string $email): bool
{
    $email = normalize_email($email);
    if ($id <= 0 || !is_valid_email($email)) {
        return false;
    }

    return (bool) store_global_update(static function (array &$data) use ($id, $email): bool {
        $index = null;

        foreach ($data['authorized_emails'] as $i => $row) {
            if ($row['id'] === $id) {
                $index = $i;
            } elseif ($row['email'] === $email) {
                return false;
            }
        }

        if ($index === null) {
            return false;
        }

        $data['authorized_emails'][$index]['email'] = $email;

        return true;
    });
}

/**
 * Remove um e-mail da lista (o acesso dessa conta deixa de ser permitido).
 */
function delete_authorized_email(int $id): bool
{
    return (bool) store_global_update(static function (array &$data) use ($id): bool {
        $before = count($data['authorized_emails']);

        $data['authorized_emails'] = array_values(array_filter(
            $data['authorized_emails'],
            static fn (array $row): bool => $row['id'] !== $id
        ));

        return count($data['authorized_emails']) < $before;
    });
}
