<?php
declare(strict_types=1);

/**
 * Funções utilitárias (escape, sessão, CSRF, flash, acesso a dados).
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * URL de um arquivo estático (CSS, JS) com a data de modificação na query
 * string: assim o navegador baixa a cópia nova a cada alteração em vez de
 * reaproveitar o cache antigo (o servidor não envia Cache-Control).
 */
function asset_url(string $relative): string
{
    $relative = ltrim($relative, '/');
    $version  = @filemtime(dirname(__DIR__) . '/' . $relative);

    return $version ? $relative . '?v=' . $version : $relative;
}

/**
 * Tags do <head> que transformam a galeria em um aplicativo instalável
 * (manifest.json + ícones): é o que permite criar o atalho na tela inicial no
 * Android, no Windows, no Linux e no iOS. Usadas em inc/layout.php e em
 * login.php; o convite para instalar o atalho é feito por initInstallPrompt()
 * (assets/js/app.js) depois do login, quando a caixa "Ícone na tela inicial"
 * da tela de login foi marcada.
 */
function pwa_head_tags(): string
{
    $tags = [
        '<link rel="manifest" href="' . e(asset_url('manifest.json')) . '">',
        '<link rel="apple-touch-icon" href="' . e(asset_url('assets/icons/apple-touch-icon.png')) . '">',
        '<meta name="mobile-web-app-capable" content="yes">',
        '<meta name="apple-mobile-web-app-capable" content="yes">',
        '<meta name="apple-mobile-web-app-title" content="' . e(app_name()) . '">',
        '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">',
    ];

    return implode("\n    ", $tags);
}

/**
 * Ícone "?" para ficar ao lado de um título, com a explicação da funcionalidade
 * em um balão flutuante (fora do fluxo da página).
 *
 * O balão aparece ao passar o mouse ou ao focar o ícone pelo teclado (CSS) e
 * fica fixado por clique/toque (initHelpTips() em assets/js/app.js).
 */
function help_tip(string $text, string $label = ''): string
{
    static $counter = 0;
    $counter++;

    $id = 'help-tip-' . $counter;

    return '<span class="help-tip">'
        . '<button type="button" class="help-tip-btn" aria-label="' . e($label !== '' ? $label : t('common.help')) . '" aria-describedby="' . e($id) . '">?</button>'
        . '<span class="help-tip-bubble" id="' . e($id) . '" role="tooltip">' . e($text) . '</span>'
        . '</span>';
}

/**
 * Detecta se a requisição atual usa HTTPS (inclusive atrás de proxy reverso).
 */
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }

    return ((int) ($_SERVER['SERVER_PORT'] ?? 0)) === 443;
}

/**
 * Pasta do aplicativo na URL (ex.: "/myGallery/"), usada como caminho dos
 * cookies próprios para valerem em todas as páginas do diretório.
 */
function app_cookie_path(): string
{
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $dir = rtrim($dir, '/');

    return $dir === '' ? '/' : $dir . '/';
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('gallery_sid');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => request_is_https(),
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_verify(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['csrf'])
        && hash_equals((string) $_SESSION['csrf'], $token);
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Grava uma mensagem que será exibida na próxima renderização de página.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return array<int, array{type:string, message:string}>
 */
function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashes) ? $flashes : [];
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Idioma ativo para formatar datas e números (funciona mesmo sem a sessão,
 * como nos scripts de linha de comando que carregam só helpers.php).
 */
function format_locale_is_en(): bool
{
    return function_exists('current_lang') && current_lang() === 'en';
}

function format_bytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $value = (float) $bytes;
    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }
    $decimal   = format_locale_is_en() ? '.' : ',';
    $thousands = format_locale_is_en() ? ',' : '.';
    return ($i === 0 ? (string) (int) $value : number_format($value, 1, $decimal, $thousands)) . ' ' . $units[$i];
}

/**
 * Formato de data conforme o idioma: pt "d/m/Y", en "m/d/Y".
 */
function format_date_pattern(bool $withTime = true): string
{
    $pattern = format_locale_is_en() ? 'm/d/Y' : 'd/m/Y';

    return $withTime ? $pattern . ' H:i' : $pattern;
}

function format_date(?string $iso): string
{
    if (!$iso) {
        return '';
    }
    try {
        return (new DateTimeImmutable($iso))->format(format_date_pattern(true));
    } catch (Exception $e) {
        return (string) $iso;
    }
}

/**
 * Data sem a hora (usada nas listas, como a tela de acessos).
 */
function format_day(?string $iso): string
{
    if (!$iso) {
        return '';
    }
    try {
        return (new DateTimeImmutable($iso))->format(format_date_pattern(false));
    } catch (Exception $e) {
        return (string) $iso;
    }
}

/* --------------------------------------------------------------------------
 * Categorias
 * ----------------------------------------------------------------------- */

/**
 * Chave de comparação de nomes (ignora maiúsculas/minúsculas, como o
 * COLLATE NOCASE do SQLite fazia).
 */
function name_key(string $name): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

/**
 * Ordena uma lista de registros pelo campo "name", em ordem alfabética.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function sort_by_name(array &$rows): void
{
    usort($rows, static fn (array $a, array $b): int => strcmp(name_key((string) $a['name']), name_key((string) $b['name'])));
}

/**
 * Todas as categorias em ordem alfabética, com o total de imagens ("total"),
 * de links salvos ("links") e de prompts ("prompts") de cada uma.
 *
 * @return array<int, array{id:int, name:string, total:int, links:int, prompts:int}>
 */
function all_categories(): array
{
    $data         = store_read();
    $imageTotals  = [];
    $linkTotals   = [];
    $promptTotals = [];

    foreach ($data['images'] as $image) {
        foreach ($image['categories'] as $categoryId) {
            $imageTotals[$categoryId] = ($imageTotals[$categoryId] ?? 0) + 1;
        }
    }

    foreach ($data['links'] ?? [] as $link) {
        foreach ($link['categories'] as $categoryId) {
            $linkTotals[$categoryId] = ($linkTotals[$categoryId] ?? 0) + 1;
        }
    }

    foreach ($data['prompts'] ?? [] as $prompt) {
        foreach ($prompt['categories'] as $categoryId) {
            $promptTotals[$categoryId] = ($promptTotals[$categoryId] ?? 0) + 1;
        }
    }

    $categories = [];
    foreach ($data['categories'] as $category) {
        $categories[] = [
            'id'      => $category['id'],
            'name'    => $category['name'],
            'total'   => $imageTotals[$category['id']] ?? 0,
            'links'   => $linkTotals[$category['id']] ?? 0,
            'prompts' => $promptTotals[$category['id']] ?? 0,
        ];
    }

    sort_by_name($categories);

    return $categories;
}

function find_category(int $id): ?array
{
    foreach (store_read()['categories'] as $category) {
        if ($category['id'] === $id) {
            return ['id' => $category['id'], 'name' => $category['name']];
        }
    }

    return null;
}

/**
 * Verifica se já existe uma categoria com o nome informado.
 */
function category_exists(string $name): bool
{
    $key = name_key(normalize_category_name($name));

    foreach (store_read()['categories'] as $category) {
        if (name_key($category['name']) === $key) {
            return true;
        }
    }

    return false;
}

/**
 * Normaliza e limita o nome de uma categoria.
 */
function normalize_category_name(string $name): string
{
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    $name = trim($name, " \t\n\r\0\x0B-");
    $name = function_exists('mb_substr') ? mb_substr($name, 0, 40, 'UTF-8') : substr($name, 0, 40);

    return $name;
}

/**
 * Cria a categoria caso ainda não exista e devolve o ID.
 */
function find_or_create_category(string $name): ?int
{
    $name = normalize_category_name($name);
    if ($name === '') {
        return null;
    }

    return store_update(static function (array &$data) use ($name): int {
        $key = name_key($name);

        foreach ($data['categories'] as $category) {
            if (name_key($category['name']) === $key) {
                return $category['id'];
            }
        }

        $id = $data['next_category_id']++;
        $data['categories'][] = [
            'id'         => $id,
            'name'       => $name,
            'created_at' => date('c'),
        ];

        return $id;
    });
}

/**
 * Renomeia uma categoria. Devolve false se a categoria não existir ou se o
 * nome já estiver em uso por outra categoria.
 */
function rename_category(int $id, string $name): bool
{
    $name = normalize_category_name($name);
    if ($id <= 0 || $name === '') {
        return false;
    }

    return (bool) store_update(static function (array &$data) use ($id, $name): bool {
        $key   = name_key($name);
        $index = null;

        foreach ($data['categories'] as $i => $category) {
            if ($category['id'] === $id) {
                $index = $i;
            } elseif (name_key($category['name']) === $key) {
                return false;
            }
        }

        if ($index === null) {
            return false;
        }

        $data['categories'][$index]['name'] = $name;

        return true;
    });
}

/**
 * Exclui uma categoria e remove seus vínculos das imagens, dos links salvos e
 * dos prompts (as imagens, os links e os prompts ficam).
 */
function delete_category(int $id): bool
{
    return (bool) store_update(static function (array &$data) use ($id): bool {
        $before = count($data['categories']);

        $data['categories'] = array_values(array_filter(
            $data['categories'],
            static fn (array $category): bool => $category['id'] !== $id
        ));

        if (count($data['categories']) === $before) {
            return false;
        }

        foreach ($data['images'] as &$image) {
            $image['categories'] = array_values(array_filter(
                $image['categories'],
                static fn (int $categoryId): bool => $categoryId !== $id
            ));
        }
        unset($image);

        foreach ($data['links'] as &$link) {
            $link['categories'] = array_values(array_filter(
                $link['categories'],
                static fn (int $categoryId): bool => $categoryId !== $id
            ));
        }
        unset($link);

        foreach ($data['prompts'] as &$prompt) {
            $prompt['categories'] = array_values(array_filter(
                $prompt['categories'],
                static fn (int $categoryId): bool => $categoryId !== $id
            ));
        }
        unset($prompt);

        return true;
    });
}

/* --------------------------------------------------------------------------
 * Imagens
 * ----------------------------------------------------------------------- */

/**
 * Mapa category_id => nome, usado para montar os dados das imagens.
 *
 * @param array<int, array{id:int, name:string}> $categories
 * @return array<int, string>
 */
function category_names(array $categories): array
{
    $names = [];
    foreach ($categories as $category) {
        $names[$category['id']] = $category['name'];
    }

    return $names;
}

/**
 * Lista imagens (opcionalmente filtradas por categoria), da mais recente para
 * a mais antiga.
 *
 * @return array<int, array<string, mixed>>
 */
function list_images(?int $categoryId = null): array
{
    $data  = store_read();
    $names = category_names($data['categories']);
    $list  = [];

    foreach ($data['images'] as $image) {
        if ($categoryId !== null && !in_array($categoryId, $image['categories'], true)) {
            continue;
        }

        $categories = [];
        foreach ($image['categories'] as $linkedId) {
            if (isset($names[$linkedId])) {
                $categories[] = ['id' => $linkedId, 'name' => $names[$linkedId]];
            }
        }
        sort_by_name($categories);

        $list[] = [
            'id'            => $image['id'],
            'filename'      => $image['filename'],
            'original_name' => $image['original_name'],
            'mime'          => $image['mime'],
            'size'          => $image['size'],
            'width'         => $image['width'],
            'height'        => $image['height'],
            'created_at'    => $image['created_at'],
            'url'           => UPLOAD_URL . rawurlencode($image['filename']),
            'categories'    => $categories,
        ];
    }

    usort($list, static function (array $a, array $b): int {
        return [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']];
    });

    return $list;
}

/**
 * Registra uma imagem recém-enviada e devolve o ID gerado. Categorias
 * inexistentes são ignoradas.
 *
 * @param array{filename:string, original_name:string, mime:string, size:int, width:int, height:int, created_at?:string, categories?:array<int, int|string>} $fields
 */
function create_image(array $fields): int
{
    return (int) store_update(static function (array &$data) use ($fields): int {
        $valid       = array_column($data['categories'], 'id');
        $requested   = array_map('intval', (array) ($fields['categories'] ?? []));
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        $id = $data['next_image_id']++;

        $data['images'][] = [
            'id'            => $id,
            'filename'      => (string) ($fields['filename'] ?? ''),
            'original_name' => (string) ($fields['original_name'] ?? ''),
            'mime'          => (string) ($fields['mime'] ?? ''),
            'size'          => (int) ($fields['size'] ?? 0),
            'width'         => (int) ($fields['width'] ?? 0),
            'height'        => (int) ($fields['height'] ?? 0),
            'created_at'    => (string) ($fields['created_at'] ?? date('c')),
            'categories'    => $categoryIds,
        ];

        return $id;
    });
}

function find_image(int $id): ?array
{
    foreach (store_read()['images'] as $image) {
        if ($image['id'] === $id) {
            return $image;
        }
    }

    return null;
}

/**
 * Substitui as categorias associadas a uma imagem.
 *
 * @param array<int, int|string> $categoryIds
 */
function set_image_categories(int $imageId, array $categoryIds): void
{
    $requested = array_map('intval', $categoryIds);

    store_update(static function (array &$data) use ($imageId, $requested): void {
        $valid       = array_column($data['categories'], 'id');
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        foreach ($data['images'] as &$image) {
            if ($image['id'] === $imageId) {
                $image['categories'] = $categoryIds;
                break;
            }
        }
        unset($image);
    });
}

function delete_image(int $id): bool
{
    $image = find_image($id);
    if (!$image) {
        return false;
    }

    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . basename((string) $image['filename']);
    if (is_file($path)) {
        @unlink($path);
    }

    return (bool) store_update(static function (array &$data) use ($id): bool {
        $before = count($data['images']);

        $data['images'] = array_values(array_filter(
            $data['images'],
            static fn (array $image): bool => $image['id'] !== $id
        ));

        return count($data['images']) < $before;
    });
}

function count_images(?int $categoryId = null): int
{
    $data = store_read();

    if ($categoryId === null) {
        return count($data['images']);
    }

    $total = 0;
    foreach ($data['images'] as $image) {
        if (in_array($categoryId, $image['categories'], true)) {
            $total++;
        }
    }

    return $total;
}

/**
 * Detecta o MIME real do arquivo enviado.
 */
function detect_image_mime(string $path): ?string
{
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = finfo_file($finfo, $path);
            finfo_close($finfo);
            if (is_string($mime) && $mime !== '') {
                return strtolower($mime);
            }
        }
    }

    $info = @getimagesize($path);

    return is_array($info) && isset($info['mime']) ? strtolower((string) $info['mime']) : null;
}

