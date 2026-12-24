<?php
declare(strict_types=1);

/**
 * Migração opcional: importa os dados de "data/gallery.sqlite" (versão antiga,
 * com PDO/SQLite) para o arquivo JSON da conta de destino (data/users/).
 *
 * Uso (linha de comando):
 *     php tools/migrate-sqlite-to-json.php [--email=conta@exemplo.com]
 *
 * - Desde que os dados passaram a ser separados por usuário, a importação vai
 *   para o arquivo da conta informada em --email=... ou, sem ele, da conta mais
 *   antiga cadastrada em "authorized_emails" (data/gallery.json).
 * - Pode ser executado várias vezes: categorias são reaproveitadas pelo nome e
 *   imagens já importadas (mesmo filename) são ignoradas.
 * - Os arquivos de imagem em "uploads/" não são movidos.
 * - Ao final, o arquivo SQLite é renomeado para "gallery.sqlite.migrated".
 * - Requer a extensão pdo_sqlite apenas para ler o arquivo antigo.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script deve ser executado pela linha de comando.');
}

require_once dirname(__DIR__) . '/inc/config.php';
require_once dirname(__DIR__) . '/inc/store.php';
require_once dirname(__DIR__) . '/inc/helpers.php';

date_default_timezone_set(TIMEZONE);
ensure_storage();

/* Conta dona dos dados importados: --email=... ou a conta mais antiga
   cadastrada (o mesmo critério da migração do arquivo compartilhado). */
$owner = '';
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--email=')) {
        $owner = strtolower(trim(substr($argument, strlen('--email='))));
    }
}
if ($owner === '') {
    $emails = store_global_read()['authorized_emails'];
    usort($emails, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
    $owner = (string) ($emails[0]['email'] ?? '');
}
if ($owner === '') {
    fwrite(STDERR, "Nenhuma conta autorizada para receber os dados. Cadastre um e-mail em emails.php ou informe --email=conta@exemplo.com.\n");
    exit(1);
}

// Mesmo formato do usuário guardado na sessão autenticada.
$_SESSION['user'] = [
    'email'     => $owner,
    'name'      => '',
    'logged_at' => date('c'),
];

echo 'Conta de destino: ' . $owner . PHP_EOL;

$sqliteFile = DATA_DIR . DIRECTORY_SEPARATOR . 'gallery.sqlite';

if (!is_file($sqliteFile)) {
    fwrite(STDERR, "Nada para migrar: {$sqliteFile} não existe.\n");
    exit(1);
}

if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "A extensão pdo_sqlite é necessária apenas para ler o arquivo antigo.\n");
    exit(1);
}

try {
    $pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);

    $categories = in_array('categories', $tables, true)
        ? $pdo->query('SELECT id, name, created_at FROM categories ORDER BY id')->fetchAll()
        : [];

    $images = in_array('images', $tables, true)
        ? $pdo->query('SELECT * FROM images ORDER BY id')->fetchAll()
        : [];

    $links = in_array('image_categories', $tables, true)
        ? $pdo->query('SELECT image_id, category_id FROM image_categories')->fetchAll()
        : [];
} catch (PDOException $e) {
    fwrite(STDERR, 'Falha ao ler o arquivo SQLite: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

// Categorias: reaproveita pelo nome (sem diferenciar maiúsculas) ou cria nova.
$categoryMap = [];
foreach ($categories as $row) {
    $newId = find_or_create_category((string) $row['name']);
    if ($newId !== null) {
        $categoryMap[(int) $row['id']] = $newId;
    }
}

$linksByImage = [];
foreach ($links as $link) {
    $linksByImage[(int) $link['image_id']][] = (int) $link['category_id'];
}

$existingNames = array_column(store_read()['images'], 'filename');
$imported      = 0;
$skipped       = 0;
$missingFiles  = [];

foreach ($images as $image) {
    $filename = basename((string) $image['filename']);

    if (in_array($filename, $existingNames, true)) {
        $skipped++;
        continue;
    }

    $categoryIds = [];
    foreach ($linksByImage[(int) $image['id']] ?? [] as $oldCategoryId) {
        if (isset($categoryMap[$oldCategoryId])) {
            $categoryIds[] = $categoryMap[$oldCategoryId];
        }
    }

    create_image([
        'filename'      => $filename,
        'original_name' => (string) $image['original_name'],
        'mime'          => (string) $image['mime'],
        'size'          => (int) $image['size'],
        'width'         => (int) $image['width'],
        'height'        => (int) $image['height'],
        'created_at'    => (string) $image['created_at'],
        'categories'    => $categoryIds,
    ]);

    if (!is_file(UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename)) {
        $missingFiles[] = $filename;
    }

    $existingNames[] = $filename;
    $imported++;
}

$pdo = null; // fecha a conexão: no Windows não é possível renomear um arquivo em uso

$backup = $sqliteFile . '.migrated';
if (!@rename($sqliteFile, $backup)) {
    $backup = null;
}

echo 'Categorias migradas: ' . count($categoryMap) . PHP_EOL;
echo 'Imagens migradas: ' . $imported . ' (ignoradas por já existirem: ' . $skipped . ')' . PHP_EOL;

if ($missingFiles !== []) {
    echo 'Atenção — arquivos não encontrados em uploads/: ' . implode(', ', $missingFiles) . PHP_EOL;
}

echo $backup !== null
    ? 'Arquivo antigo renomeado para: ' . $backup . ' (pode ser excluído).' . PHP_EOL
    : 'Não foi possível renomear o arquivo SQLite antigo; exclua-o manualmente.' . PHP_EOL;
