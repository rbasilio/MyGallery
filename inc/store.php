<?php
declare(strict_types=1);

/**
 * Persistência em arquivo JSON, separada por usuário.
 *
 * São dois tipos de arquivo (a leitura usa bloqueio compartilhado — LOCK_SH —
 * e a escrita usa bloqueio exclusivo — LOCK_EX — com reescrita do arquivo,
 * evitando dados corrompidos quando duas requisições gravam ao mesmo tempo):
 *
 * 1. data/gallery.json (STORE_FILE) — dados globais do aplicativo:
 *
 * {
 *     "version": 1,
 *     "next_email_id": 2,
 *     "authorized_emails": [ { "id": 1, "email": "...", "created_at": "..." } ],
 *     "legacy_migrated": true,
 *     "legacy_owner": "jricardo.basilio@gmail.com"
 * }
 *
 * 2. data/users/<sha1 do e-mail>.json — dados de cada conta autorizada.
 *    Categorias, imagens, links salvos e prompts são independentes por usuário:
 *
 * {
 *     "version": 1,
 *     "email": "jricardo.basilio@gmail.com",
 *     "next_category_id": 3,
 *     "next_image_id": 4,
 *     "next_link_id": 2,
 *     "next_prompt_id": 2,
 *     "categories": [ { "id": 1, "name": "Viagens", "created_at": "..." } ],
 *     "images":     [ { "id": 1, "filename": "...", "categories": [1, 2], ... } ],
 *     "links":      [ { "id": 1, "url": "https://...", "title": "...", "thumbnail": "...", "icon": "...", "provider": "youtube", "video_id": "dQw4w9WgXcQ", "author": "Canal", "categories": [1], ... } ],
 *     "prompts":    [ { "id": 1, "title": "...", "text": "...", "created_at": "...", "categories": [1] } ]
 * }
 *
 * Versões antigas guardavam tudo (inclusive categorias, imagens e links) no
 * data/gallery.json compartilhado. Na primeira execução após a atualização o
 * conteúdo compartilhado é copiado para o arquivo da conta mais antiga (menor
 * ID em authorized_emails) e removido do arquivo global — veja
 * store_migrate_legacy(). O flag "legacy_migrated" garante que isso acontece
 * uma única vez.
 *
 * store_read()/store_update() operam no arquivo do usuário da sessão atual;
 * store_global_read()/store_global_update() operam no data/gallery.json
 * (lista de contas autorizadas e migração).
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
        $email = store_email_key((string) $email);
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

        $email = store_email_key((string) $row['email']);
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
 * Chave canônica de um e-mail (usada para comparar contas e nomear o arquivo
 * do usuário).
 */
function store_email_key(string $email): string
{
    $email = trim($email);

    return function_exists('mb_strtolower') ? mb_strtolower($email, 'UTF-8') : strtolower($email);
}

/**
 * Chave de comparação de nomes de categoria (ignora maiúsculas/minúsculas).
 */
function store_name_key(string $name): string
{
    return function_exists('mb_strtolower') ? mb_strtolower(trim($name), 'UTF-8') : strtolower(trim($name));
}

/**
 * Normaliza o conteúdo de uma galeria (categorias, imagens e links salvos),
 * tolerando arquivos antigos/incompletos.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function store_normalize_content(array $data): array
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

    // Links salvos: "thumbnail" e "icon" são nomes de arquivo em uploads/links;
    // "provider" (youtube|site), "video_id" e "author" (canal) são opcionais
    // (links antigos ficam com eles vazios e são classificados pela URL).
    // "title_checked" marca os links cujo título já foi buscado de novo depois
    // de ficarem só com o nome do serviço (veja link_refresh_generic_titles()).
    $links = [];
    foreach ((array) ($data['links'] ?? []) as $link) {
        if (!is_array($link) || !isset($link['id'], $link['url'])) {
            continue;
        }
        $ids = array_map('intval', (array) ($link['categories'] ?? []));

        $links[] = [
            'id'            => (int) $link['id'],
            'url'           => (string) $link['url'],
            'title'         => (string) ($link['title'] ?? ''),
            'host'          => (string) ($link['host'] ?? ''),
            'thumbnail'     => (string) ($link['thumbnail'] ?? ''),
            'icon'          => (string) ($link['icon'] ?? ''),
            'provider'      => (string) ($link['provider'] ?? ''),
            'video_id'      => (string) ($link['video_id'] ?? ''),
            'author'        => (string) ($link['author'] ?? ''),
            'created_at'    => (string) ($link['created_at'] ?? date('c')),
            'categories'    => array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0))),
            'title_checked' => (bool) ($link['title_checked'] ?? false),
        ];
    }

    // Prompts: textos prontos (prompts.php) guardados por usuário e
    // classificados nas mesmas categorias das imagens e dos links.
    $prompts = [];
    foreach ((array) ($data['prompts'] ?? []) as $prompt) {
        if (!is_array($prompt) || !isset($prompt['id'], $prompt['text'])) {
            continue;
        }
        $ids = array_map('intval', (array) ($prompt['categories'] ?? []));

        $prompts[] = [
            'id'         => (int) $prompt['id'],
            'title'      => (string) ($prompt['title'] ?? ''),
            'text'       => (string) $prompt['text'],
            'created_at' => (string) ($prompt['created_at'] ?? date('c')),
            'categories' => array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0))),
        ];
    }

    $maxCategoryId = $categories !== [] ? max(array_column($categories, 'id')) : 0;
    $maxImageId    = $images !== [] ? max(array_column($images, 'id')) : 0;
    $maxLinkId     = $links !== [] ? max(array_column($links, 'id')) : 0;
    $maxPromptId   = $prompts !== [] ? max(array_column($prompts, 'id')) : 0;

    return [
        'next_category_id' => max((int) ($data['next_category_id'] ?? 1), $maxCategoryId + 1),
        'next_image_id'    => max((int) ($data['next_image_id'] ?? 1), $maxImageId + 1),
        'next_link_id'     => max((int) ($data['next_link_id'] ?? 1), $maxLinkId + 1),
        'next_prompt_id'   => max((int) ($data['next_prompt_id'] ?? 1), $maxPromptId + 1),
        'categories'       => $categories,
        'images'           => $images,
        'links'            => $links,
        'prompts'          => $prompts,
    ];
}

/**
 * Estrutura inicial do arquivo global (data/gallery.json).
 *
 * @return array<string, mixed>
 */
function store_global_defaults(): array
{
    $emails = store_bootstrap_emails();

    return array_merge(
        [
            'version'           => STORE_VERSION,
            'next_email_id'     => count($emails) + 1,
            'authorized_emails' => $emails,
            'legacy_migrated'   => false,
            'legacy_owner'      => '',
        ],
        store_normalize_content([])
    );
}

/**
 * Normaliza o arquivo global. Arquivos anteriores ao login com Google não têm
 * a chave "authorized_emails": nesse caso a lista inicial é semeada. Uma lista
 * vazia (todas as contas removidas) é preservada como está.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function store_normalize_global(array $data): array
{
    $emails = store_normalize_emails(
        array_key_exists('authorized_emails', $data)
            ? (array) $data['authorized_emails']
            : store_bootstrap_emails()
    );

    $maxEmailId = $emails !== [] ? max(array_column($emails, 'id')) : 0;

    return array_merge(
        [
            'version'           => STORE_VERSION,
            'next_email_id'     => max((int) ($data['next_email_id'] ?? 1), $maxEmailId + 1),
            'authorized_emails' => $emails,
            'legacy_migrated'   => (bool) ($data['legacy_migrated'] ?? false),
            'legacy_owner'      => (string) ($data['legacy_owner'] ?? ''),
        ],
        store_normalize_content($data)
    );
}

/**
 * Estrutura inicial do arquivo de um usuário.
 *
 * @return array<string, mixed>
 */
function store_user_defaults(string $email): array
{
    return array_merge(
        [
            'version' => STORE_VERSION,
            'email'   => store_email_key($email),
        ],
        store_normalize_content([])
    );
}

/**
 * Normaliza o arquivo de um usuário.
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>
 */
function store_normalize_user(array $data, string $email): array
{
    return array_merge(
        [
            'version' => STORE_VERSION,
            'email'   => store_email_key($email),
        ],
        store_normalize_content($data)
    );
}

/**
 * Cria as pastas de dados/uploads e semeia o arquivo global na primeira
 * execução. Também dispara a migração do conteúdo compartilhado antigo
 * (store_migrate_legacy()), uma única vez.
 */
function ensure_storage(): void
{
    static $done = false;

    if ($done) {
        return;
    }
    $done = true;

    foreach ([DATA_DIR => 'data', STORE_USERS_DIR => 'data/users', UPLOAD_DIR => 'uploads'] as $path => $label) {
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            http_response_code(500);
            exit('Não foi possível criar a pasta "' . $label . '". Verifique as permissões de escrita.');
        }
    }

    if (!is_file(STORE_FILE)) {
        $json = json_encode(store_global_defaults(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        store_write_file($json !== false ? $json : '{}');
    }

    // Em Apache, impede o download direto do arquivo de dados pelo navegador.
    // O bloqueio vale para a pasta data/ inteira, incluindo data/users/.
    $guard = DATA_DIR . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($guard)) {
        @file_put_contents(
            $guard,
            "# Bloqueia o acesso direto ao arquivo de dados pelo navegador.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );
    }

    store_migrate_legacy();
}

/**
 * Grava o conteúdo bruto no arquivo global de dados (sem bloqueio — uso
 * interno da semeadura inicial).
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
 * Abre um arquivo de dados aplicando bloqueio compartilhado (leitura) ou
 * exclusivo (escrita), criando a pasta do arquivo se preciso.
 *
 * @return resource
 */
function store_open_file(string $file, int $lock)
{
    ensure_storage();

    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        http_response_code(500);
        exit('Não foi possível criar a pasta "' . basename($dir) . '" em "data". Verifique as permissões de escrita.');
    }

    $handle = @fopen($file, 'c+');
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
 * Decodifica o conteúdo de um arquivo (o ponteiro volta ao início antes de
 * ler) aplicando o normalizador e a estrutura padrão recebidos.
 *
 * @param resource                                          $handle
 * @param callable(array<string, mixed>): array<string, mixed> $normalize
 * @param callable(): array<string, mixed>                 $defaults
 * @return array<string, mixed>
 */
function store_decode_file($handle, callable $normalize, callable $defaults): array
{
    rewind($handle);
    $raw = stream_get_contents($handle);

    if ($raw === false || trim($raw) === '') {
        return $defaults();
    }

    $data = json_decode($raw, true);

    return is_array($data) ? $normalize($data) : $defaults();
}

/**
 * Reescreve um arquivo com o conteúdo informado (chamado com LOCK_EX).
 *
 * @param resource             $handle
 * @param array<string, mixed> $data
 */
function store_encode_file($handle, array $data): void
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
 * Cache dos dados dentro da mesma requisição, separado por arquivo (evita
 * reler o arquivo várias vezes por página). É atualizada a cada gravação.
 *
 * @param array<string, mixed>|null $set
 * @return array<string, mixed>|null
 */
function store_cache(string $key, ?array $set = null): ?array
{
    static $cache = [];

    if ($set !== null) {
        $cache[$key] = $set;
    }

    return $cache[$key] ?? null;
}

/**
 * Lê um arquivo de dados de forma consistente (bloqueio compartilhado).
 * Use $fresh = true para forçar a releitura do arquivo.
 *
 * @param callable(array<string, mixed>): array<string, mixed> $normalize
 * @param callable(): array<string, mixed>                     $defaults
 * @return array<string, mixed>
 */
function store_read_file(string $file, callable $normalize, callable $defaults, bool $fresh = false): array
{
    if (!$fresh) {
        $cached = store_cache($file);
        if ($cached !== null) {
            return $cached;
        }
    }

    $handle = store_open_file($file, LOCK_SH);

    try {
        $data = store_decode_file($handle, $normalize, $defaults);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    store_cache($file, $data);

    return $data;
}

/**
 * Altera um arquivo de dados de forma atômica: lê, aplica a alteração e
 * regrava sob bloqueio exclusivo. O callback recebe os dados por referência e
 * o valor que ele retornar é devolvido.
 *
 * @param callable(array<string, mixed>): array<string, mixed> $normalize
 * @param callable(): array<string, mixed>                     $defaults
 * @param callable(array<string, mixed>&): mixed               $mutator
 */
function store_update_file(string $file, callable $normalize, callable $defaults, callable $mutator): mixed
{
    $handle = store_open_file($file, LOCK_EX);

    try {
        $data   = store_decode_file($handle, $normalize, $defaults);
        $result = $mutator($data);
        store_encode_file($handle, $data);
        store_cache($file, $data);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return $result;
}

/* --------------------------------------------------------------------------
 * Arquivo global (data/gallery.json): contas autorizadas
 * ----------------------------------------------------------------------- */

/**
 * Lê o arquivo global de dados (lista de contas autorizadas e flags de
 * migração), de forma consistente.
 *
 * @return array<string, mixed>
 */
function store_global_read(bool $fresh = false): array
{
    return store_read_file(STORE_FILE, 'store_normalize_global', 'store_global_defaults', $fresh);
}

/**
 * Altera o arquivo global de dados de forma atômica.
 *
 * @param callable(array<string, mixed>&): mixed $mutator
 */
function store_global_update(callable $mutator): mixed
{
    return store_update_file(STORE_FILE, 'store_normalize_global', 'store_global_defaults', $mutator);
}

/* --------------------------------------------------------------------------
 * Arquivo por usuário (data/users/<sha1 do e-mail>.json)
 * ----------------------------------------------------------------------- */

/**
 * Caminho do arquivo de dados de um usuário. O nome usa o sha1 do e-mail
 * normalizado, então qualquer endereço vira um nome de arquivo simples.
 */
function store_user_file(string $email): string
{
    return STORE_USERS_DIR . DIRECTORY_SEPARATOR . sha1(store_email_key($email)) . '.json';
}

/**
 * E-mail da conta dona dos dados no contexto atual: o usuário da sessão. Em
 * scripts de linha de comando (sem sessão), o script define
 * $_SESSION['user']['email'] antes de usar as funções de dados.
 */
function store_owner_email(): ?string
{
    if (function_exists('current_user')) {
        $user = current_user();
        if (is_array($user) && !empty($user['email'])) {
            return store_email_key((string) $user['email']);
        }
    }

    return null;
}

/**
 * Lê os dados (categorias, imagens e links salvos) de um usuário.
 *
 * @return array<string, mixed>
 */
function store_user_read(string $email, bool $fresh = false): array
{
    return store_read_file(
        store_user_file($email),
        static fn (array $data): array => store_normalize_user($data, $email),
        static fn (): array => store_user_defaults($email),
        $fresh
    );
}

/**
 * Altera os dados de um usuário de forma atômica.
 *
 * @param callable(array<string, mixed>&): mixed $mutator
 */
function store_user_update(string $email, callable $mutator): mixed
{
    return store_update_file(
        store_user_file($email),
        static fn (array $data): array => store_normalize_user($data, $email),
        static fn (): array => store_user_defaults($email),
        $mutator
    );
}

/* --------------------------------------------------------------------------
 * API usada pelas demais partes do aplicativo (usuário da sessão atual)
 * ----------------------------------------------------------------------- */

/**
 * Lê os dados do usuário da sessão atual. Sem sessão autenticada devolve uma
 * galeria vazia (os dados de outros usuários nunca são expostos).
 * Use $fresh = true para forçar a releitura do arquivo.
 *
 * @return array<string, mixed>
 */
function store_read(bool $fresh = false): array
{
    $email = store_owner_email();
    if ($email === null) {
        return store_user_defaults('');
    }

    return store_user_read($email, $fresh);
}

/**
 * Altera os dados do usuário da sessão atual de forma atômica: lê, aplica a
 * alteração e regrava sob bloqueio exclusivo. O callback recebe os dados por
 * referência e o valor que ele retornar é devolvido por store_update().
 *
 * @param callable(array<string, mixed>&): mixed $mutator
 */
function store_update(callable $mutator): mixed
{
    $email = store_owner_email();
    if ($email === null) {
        throw new RuntimeException('Nenhuma conta autenticada: não é possível alterar os dados.');
    }

    return store_user_update($email, $mutator);
}

/* --------------------------------------------------------------------------
 * Migração do arquivo compartilhado antigo
 * ----------------------------------------------------------------------- */

/**
 * Copia categorias, imagens e links salvos que estavam no data/gallery.json
 * compartilhado para o arquivo da conta mais antiga (menor ID em
 * authorized_emails) e limpa o arquivo global. Roda uma única vez: depois
 * disso "legacy_migrated" fica true. Se ainda não houver conta autorizada, o
 * conteúdo é preservado e a migração é tentada de novo na próxima execução.
 */
function store_migrate_legacy(): void
{
    $global = store_global_read();

    if ($global['legacy_migrated']) {
        return;
    }

    $hasContent = $global['categories'] !== [] || $global['images'] !== []
        || $global['links'] !== [] || $global['prompts'] !== [];

    if (!$hasContent) {
        store_global_update(static function (array &$data): void {
            $data['legacy_migrated'] = true;
        });

        return;
    }

    $owner = null;
    foreach ($global['authorized_emails'] as $row) {
        if ($owner === null || (int) $row['id'] < (int) $owner['id']) {
            $owner = $row;
        }
    }

    if ($owner === null) {
        return; // sem conta autorizada para receber o conteúdo
    }

    $ownerEmail = (string) $owner['email'];

    store_user_update($ownerEmail, static function (array &$data) use ($global): void {
        $data = store_merge_legacy_content($data, $global);
    });

    store_global_update(static function (array &$data) use ($ownerEmail): void {
        $data['categories']       = [];
        $data['images']           = [];
        $data['links']            = [];
        $data['prompts']          = [];
        $data['next_category_id'] = 1;
        $data['next_image_id']    = 1;
        $data['next_link_id']     = 1;
        $data['next_prompt_id']   = 1;
        $data['legacy_migrated']  = true;
        $data['legacy_owner']     = $ownerEmail;
    });
}

/**
 * Junta o conteúdo compartilhado antigo ao arquivo de um usuário: categorias
 * com o mesmo nome são reaproveitadas e os demais registros recebem IDs novos
 * (os vínculos entre imagens/links e categorias são remapeados).
 *
 * @param array<string, mixed> $data   dados normalizados do usuário
 * @param array<string, mixed> $legacy conteúdo lido do arquivo global antigo
 * @return array<string, mixed>
 */
function store_merge_legacy_content(array $data, array $legacy): array
{
    $categoryMap = [];

    foreach ($legacy['categories'] as $category) {
        $existingId = null;
        foreach ($data['categories'] as $row) {
            if (store_name_key((string) $row['name']) === store_name_key((string) $category['name'])) {
                $existingId = (int) $row['id'];
                break;
            }
        }

        if ($existingId !== null) {
            $categoryMap[(int) $category['id']] = $existingId;
            continue;
        }

        $newId = (int) $data['next_category_id']++;
        $categoryMap[(int) $category['id']] = $newId;
        $data['categories'][] = [
            'id'         => $newId,
            'name'       => (string) $category['name'],
            'created_at' => (string) $category['created_at'],
        ];
    }

    foreach ($legacy['images'] as $image) {
        $categoryIds = [];
        foreach ($image['categories'] as $oldId) {
            if (isset($categoryMap[(int) $oldId])) {
                $categoryIds[] = $categoryMap[(int) $oldId];
            }
        }

        $data['images'][] = [
            'id'            => (int) $data['next_image_id']++,
            'filename'      => (string) $image['filename'],
            'original_name' => (string) $image['original_name'],
            'mime'          => (string) $image['mime'],
            'size'          => (int) $image['size'],
            'width'         => (int) $image['width'],
            'height'        => (int) $image['height'],
            'created_at'    => (string) $image['created_at'],
            'categories'    => array_values(array_unique($categoryIds)),
        ];
    }

    foreach ($legacy['links'] as $link) {
        $categoryIds = [];
        foreach ($link['categories'] as $oldId) {
            if (isset($categoryMap[(int) $oldId])) {
                $categoryIds[] = $categoryMap[(int) $oldId];
            }
        }

        $data['links'][] = [
            'id'         => (int) $data['next_link_id']++,
            'url'        => (string) $link['url'],
            'title'      => (string) $link['title'],
            'host'       => (string) $link['host'],
            'thumbnail'  => (string) $link['thumbnail'],
            'icon'       => (string) $link['icon'],
            'provider'   => (string) ($link['provider'] ?? ''),
            'video_id'   => (string) ($link['video_id'] ?? ''),
            'author'     => (string) ($link['author'] ?? ''),
            'created_at' => (string) $link['created_at'],
            'categories' => array_values(array_unique($categoryIds)),
        ];
    }

    // Prompts nunca existiram no arquivo compartilhado antigo, mas a mesclagem
    // segue o mesmo remapeamento de categorias caso apareçam no futuro.
    foreach ($legacy['prompts'] ?? [] as $prompt) {
        $categoryIds = [];
        foreach ((array) ($prompt['categories'] ?? []) as $oldId) {
            if (isset($categoryMap[(int) $oldId])) {
                $categoryIds[] = $categoryMap[(int) $oldId];
            }
        }

        $data['prompts'][] = [
            'id'         => (int) $data['next_prompt_id']++,
            'title'      => (string) ($prompt['title'] ?? ''),
            'text'       => (string) $prompt['text'],
            'created_at' => (string) ($prompt['created_at'] ?? date('c')),
            'categories' => array_values(array_unique($categoryIds)),
        ];
    }

    return $data;
}
