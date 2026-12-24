<?php
declare(strict_types=1);

/**
 * Persistência em arquivo JSON (substitui o banco SQLite).
 *
 * Todos os dados (categorias, imagens e contas autorizadas) ficam em um único
 * arquivo (STORE_FILE, por padrão "data/gallery.json"):
 *
 * {
 *     "version": 1,
 *     "next_category_id": 3,
 *     "next_image_id": 4,
 *     "next_link_id": 2,
 *     "next_email_id": 2,
 *     "categories": [ { "id": 1, "name": "Viagens", "created_at": "..." } ],
 *     "images":     [ { "id": 1, "filename": "...", "categories": [1, 2], ... } ],
 *     "links":      [ { "id": 1, "url": "https://...", "title": "...", "thumbnail": "...", "icon": "...", "categories": [1], ... } ],
 *     "authorized_emails": [ { "id": 1, "email": "...", "created_at": "..." } ]
 * }
 *
 * A leitura usa bloqueio compartilhado (LOCK_SH) e a escrita usa bloqueio
 * exclusivo (LOCK_EX) com reescrita do arquivo, evitando dados corrompidos
 * quando duas requisições alteram o arquivo ao mesmo tempo.
 */

const STORE_VERSION = 1;

/**
 * Lista inicial de contas autorizadas, usada apenas quando o arquivo de dados
 * ainda não possui a chave "authorized_emails" (primeira execução ou arquivo
 * removido). Depois disso a lista é gerenciada pela tela "Acessos".
 *
 * @return array<int, array{id:int, email:string, created_at:string}>
 */
function store_bootstrap_emails(): array
{
    $emails = [];
    $id     = 1;

    foreach ((array) BOOTSTRAP_AUTHORIZED_EMAILS as $email) {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            continue;
        }
        $emails[] = [
            'id'         => $id++,
            'email'      => $email,
            'created_at' => date('c'),
        ];
    }

    return $emails;
}

/**
 * Normaliza a lista de contas autorizadas: e-mails em minúsculas, sem
 * duplicatas e com IDs únicos positivos.
 *
 * @param array<int|string, mixed> $rows
 * @return array<int, array{id:int, email:string, created_at:string}>
 */
function store_normalize_emails(array $rows): array
{
    $emails     = [];
    $usedIds    = [];
    $usedEmails = [];

    foreach ($rows as $row) {
        if (!is_array($row) || !isset($row['email'])) {
            continue;
        }

        $email = strtolower(trim((string) $row['email']));
        if ($email === '' || isset($usedEmails[$email])) {
            continue;
        }
        $usedEmails[$email] = true;

        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0 || isset($usedIds[$id])) {
            $id = 0; // recebe um ID novo no final
        } else {
            $usedIds[$id] = true;
        }

        $emails[] = [
            'id'         => $id,
            'email'      => $email,
            'created_at' => (string) ($row['created_at'] ?? date('c')),
        ];
    }

    $nextId = $usedIds === [] ? 1 : max(array_keys($usedIds)) + 1;
    foreach ($emails as $index => $row) {
        if ($row['id'] <= 0) {
            $emails[$index]['id'] = $nextId++;
        }
    }

    return $emails;
}

/**
 * Estrutura inicial do arquivo de dados.
 *
 * @return array<string, mixed>
 */
function store_defaults(): array
{
    $emails = store_bootstrap_emails();

    return [
        'version'           => STORE_VERSION,
        'next_category_id'  => 1,
        'next_image_id'     => 1,
        'next_link_id'      => 1,
        'next_email_id'     => count($emails) + 1,
        'categories'        => [],
        'images'            => [],
        'links'             => [],
        'authorized_emails' => $emails,
    ];
}

/**
 * Cria as pastas de dados/uploads e semeia o arquivo JSON na primeira execução.
 */
function ensure_storage(): void
{
    static $done = false;

    if ($done) {
        return;
    }
    $done = true;

    foreach ([DATA_DIR => 'data', UPLOAD_DIR => 'uploads'] as $path => $label) {
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            http_response_code(500);
            exit('Não foi possível criar a pasta "' . $label . '". Verifique as permissões de escrita.');
        }
    }

    if (!is_file(STORE_FILE)) {
        $json = json_encode(store_defaults(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        store_write_file($json !== false ? $json : '{}');
    }

    // Em Apache, impede o download direto do arquivo de dados pelo navegador.
    $guard = DATA_DIR . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($guard)) {
        @file_put_contents(
            $guard,
            "# Bloqueia o acesso direto ao arquivo de dados pelo navegador.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );
    }
}

/**
 * Grava o conteúdo bruto no arquivo de dados (sem bloqueio — uso interno).
 */
function store_write_file(string $contents): void
{
    $written = @file_put_contents(STORE_FILE, $contents . PHP_EOL);

    if ($written === false) {
        http_response_code(500);
        exit('Não foi possível gravar o arquivo de dados. Verifique as permissões de escrita em "data".');
    }
}

/**
 * Abre o arquivo de dados aplicando bloqueio compartilhado (leitura) ou
 * exclusivo (escrita).
 *
 * @return resource
 */
function store_open(int $lock)
{
    ensure_storage();

    $handle = @fopen(STORE_FILE, 'c+');
    if ($handle === false) {
        http_response_code(500);
        exit('Não foi possível abrir o arquivo de dados. Verifique as permissões de escrita em "data".');
    }

    if (!flock($handle, $lock)) {
        fclose($handle);
        http_response_code(500);
        exit('Não foi possível bloquear o arquivo de dados para acesso.');
    }

    return $handle;
}

/**
 * Normaliza a estrutura lida do arquivo, tolerando arquivos antigos/incompletos.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function store_normalize(array $data): array
{
    $categories = [];
    foreach ((array) ($data['categories'] ?? []) as $category) {
        if (!is_array($category) || !isset($category['id'], $category['name'])) {
            continue;
        }
        $categories[] = [
            'id'         => (int) $category['id'],
            'name'       => (string) $category['name'],
            'created_at' => (string) ($category['created_at'] ?? date('c')),
        ];
    }

    $images = [];
    foreach ((array) ($data['images'] ?? []) as $image) {
        if (!is_array($image) || !isset($image['id'], $image['filename'])) {
            continue;
        }
        $ids = array_map('intval', (array) ($image['categories'] ?? []));

        $images[] = [
            'id'            => (int) $image['id'],
            'filename'      => (string) $image['filename'],
            'original_name' => (string) ($image['original_name'] ?? $image['filename']),
            'mime'          => (string) ($image['mime'] ?? ''),
            'size'          => (int) ($image['size'] ?? 0),
            'width'         => (int) ($image['width'] ?? 0),
            'height'        => (int) ($image['height'] ?? 0),
            'created_at'    => (string) ($image['created_at'] ?? date('c')),
            'categories'    => array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0))),
        ];
    }

    // Links salvos: "thumbnail" e "icon" são nomes de arquivo em uploads/links.
    $links = [];
    foreach ((array) ($data['links'] ?? []) as $link) {
        if (!is_array($link) || !isset($link['id'], $link['url'])) {
            continue;
        }
        $ids = array_map('intval', (array) ($link['categories'] ?? []));

        $links[] = [
            'id'         => (int) $link['id'],
            'url'        => (string) $link['url'],
            'title'      => (string) ($link['title'] ?? ''),
            'host'       => (string) ($link['host'] ?? ''),
            'thumbnail'  => (string) ($link['thumbnail'] ?? ''),
            'icon'       => (string) ($link['icon'] ?? ''),
            'created_at' => (string) ($link['created_at'] ?? date('c')),
            'categories' => array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0))),
        ];
    }

    // Arquivos anteriores ao login com Google não têm a chave: nesse caso a
    // lista inicial é semeada. Uma lista vazia (todas as contas removidas) é
    // preservada como está.
    $emails = store_normalize_emails(
        array_key_exists('authorized_emails', $data)
            ? (array) $data['authorized_emails']
            : store_bootstrap_emails()
    );

    $maxCategoryId = $categories !== [] ? max(array_column($categories, 'id')) : 0;
    $maxImageId    = $images !== [] ? max(array_column($images, 'id')) : 0;
    $maxLinkId     = $links !== [] ? max(array_column($links, 'id')) : 0;
    $maxEmailId    = $emails !== [] ? max(array_column($emails, 'id')) : 0;

    return [
        'version'           => STORE_VERSION,
        'next_category_id'  => max((int) ($data['next_category_id'] ?? 1), $maxCategoryId + 1),
        'next_image_id'     => max((int) ($data['next_image_id'] ?? 1), $maxImageId + 1),
        'next_link_id'      => max((int) ($data['next_link_id'] ?? 1), $maxLinkId + 1),
        'next_email_id'     => max((int) ($data['next_email_id'] ?? 1), $maxEmailId + 1),
        'categories'        => $categories,
        'images'            => $images,
        'links'             => $links,
        'authorized_emails' => $emails,
    ];
}

/**
 * Decodifica o conteúdo do arquivo (o ponteiro volta ao início antes de ler).
 *
 * @param resource $handle
 * @return array<string, mixed>
 */
function store_decode($handle): array
{
    rewind($handle);
    $raw = stream_get_contents($handle);

    if ($raw === false || trim($raw) === '') {
        return store_defaults();
    }

    $data = json_decode($raw, true);

    return is_array($data) ? store_normalize($data) : store_defaults();
}

/**
 * Reescreve o arquivo com o conteúdo informado (chamado com LOCK_EX).
 *
 * @param resource             $handle
 * @param array<string, mixed> $data
 */
function store_encode($handle, array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        throw new RuntimeException('Não foi possível serializar os dados: ' . json_last_error_msg());
    }

    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, $json . PHP_EOL);
    fflush($handle);
}

/**
 * Cache dos dados dentro da mesma requisição (evita reler o arquivo várias
 * vezes por página). É atualizada a cada gravação.
 *
 * @param array<string, mixed>|null $set
 * @return array<string, mixed>|null
 */
function store_cache(?array $set = null): ?array
{
    static $cache = null;

    if ($set !== null) {
        $cache = $set;
    }

    return $cache;
}

/**
 * Lê todos os dados de forma consistente (bloqueio compartilhado).
 * Use $fresh = true para forçar a releitura do arquivo.
 *
 * @return array<string, mixed>
 */
function store_read(bool $fresh = false): array
{
    if (!$fresh) {
        $cached = store_cache();
        if ($cached !== null) {
            return $cached;
        }
    }

    $handle = store_open(LOCK_SH);

    try {
        $data = store_decode($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    store_cache($data);

    return $data;
}

/**
 * Altera os dados de forma atômica: lê, aplica a alteração e regrava sob
 * bloqueio exclusivo. O callback recebe os dados por referência e o valor que
 * ele retornar é devolvido por store_update().
 *
 * @param callable(array<string, mixed>&): mixed $mutator
 */
function store_update(callable $mutator): mixed
{
    $handle = store_open(LOCK_EX);

    try {
        $data   = store_decode($handle);
        $result = $mutator($data);
        store_encode($handle, $data);
        store_cache($data);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return $result;
}
