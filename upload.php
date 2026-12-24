<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/bootstrap.php';

/* Envio de imagens exige sessão autenticada (resposta JSON, não redirect). */
require_login(true);

/**
 * Converte valores do php.ini ("8M", "1G", ...) em bytes.
 */
function ini_to_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower($value[strlen($value) - 1]);
    $number = (int) $value;

    return match ($unit) {
        'g'     => $number * 1024 * 1024 * 1024,
        'm'     => $number * 1024 * 1024,
        'k'     => $number * 1024,
        default => $number,
    };
}

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'arquivo maior que o limite permitido pelo servidor',
        UPLOAD_ERR_PARTIAL                        => 'envio incompleto',
        UPLOAD_ERR_NO_FILE                        => 'nenhum arquivo recebido',
        UPLOAD_ERR_NO_TMP_DIR                     => 'pasta temporária ausente no servidor',
        UPLOAD_ERR_CANT_WRITE                     => 'não foi possível gravar no disco',
        UPLOAD_ERR_EXTENSION                      => 'envio bloqueado por uma extensão do PHP',
        default                                   => 'erro desconhecido (' . $code . ')',
    };
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Método não permitido.'], 405);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
$postMaxBytes  = ini_to_bytes((string) ini_get('post_max_size'));
if ($postMaxBytes > 0 && $contentLength > $postMaxBytes) {
    json_response([
        'ok'    => false,
        'error' => 'O lote enviado excede o limite do servidor (post_max_size = ' . ini_get('post_max_size') . ').',
    ], 413);
}

$token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!csrf_verify(is_string($token) ? $token : null)) {
    json_response(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página e tente novamente.'], 419);
}

$action = (string) ($_POST['action'] ?? 'upload');

/* --------------------------------------------------------------------------
 * Criação rápida de categoria a partir do painel de envio
 * ----------------------------------------------------------------------- */
if ($action === 'create_category') {
    $name = normalize_category_name((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        json_response(['ok' => false, 'error' => 'Informe um nome para a categoria.'], 422);
    }

    $id = find_or_create_category($name);
    if ($id === null) {
        json_response(['ok' => false, 'error' => 'Não foi possível criar a categoria.'], 422);
    }

    $category = find_category($id);

    json_response([
        'ok'       => true,
        'category' => [
            'id'   => $id,
            'name' => $category['name'] ?? $name,
        ],
    ]);
}

/* --------------------------------------------------------------------------
 * Upload de imagens
 * ----------------------------------------------------------------------- */
if (!isset($_FILES['files']) || !is_array($_FILES['files']['name'])) {
    json_response(['ok' => false, 'error' => 'Nenhum arquivo foi recebido.'], 422);
}

$categoryIds = array_map('intval', (array) ($_POST['categories'] ?? []));
$categoryIds = array_values(array_filter($categoryIds, static fn (int $id): bool => $id > 0));

$newCategoryName = normalize_category_name((string) ($_POST['new_category'] ?? ''));
if ($newCategoryName !== '') {
    $newId = find_or_create_category($newCategoryName);
    if ($newId !== null) {
        $categoryIds[] = $newId;
    }
}
$categoryIds = array_values(array_unique($categoryIds));

$names    = $_FILES['files']['name'];
$tmpNames = $_FILES['files']['tmp_name'];
$sizes    = $_FILES['files']['size'];
$errors   = $_FILES['files']['error'];

$uploaded = [];
$failures = [];

if (count($names) > MAX_FILES_PER_UPLOAD) {
    json_response([
        'ok'    => false,
        'error' => 'Envie no máximo ' . MAX_FILES_PER_UPLOAD . ' arquivos por vez.',
    ], 422);
}

foreach (array_keys($names) as $i) {
    $originalName = (string) $names[$i];
    $tmpPath      = (string) $tmpNames[$i];
    $size         = (int) $sizes[$i];
    $errorCode    = (int) $errors[$i];
    $label        = $originalName !== '' ? $originalName : 'arquivo #' . ($i + 1);

    if ($errorCode !== UPLOAD_ERR_OK) {
        $failures[] = $label . ': ' . upload_error_message($errorCode);
        continue;
    }

    if ($size <= 0) {
        $failures[] = $label . ': arquivo vazio';
        continue;
    }

    if ($size > MAX_UPLOAD_BYTES) {
        $failures[] = $label . ': excede o limite de ' . format_bytes(MAX_UPLOAD_BYTES);
        continue;
    }

    if (!is_uploaded_file($tmpPath)) {
        $failures[] = $label . ': arquivo temporário inválido';
        continue;
    }

    $info = @getimagesize($tmpPath);
    if ($info === false) {
        $failures[] = $label . ': não é uma imagem válida';
        continue;
    }

    $mime = detect_image_mime($tmpPath) ?? strtolower((string) ($info['mime'] ?? ''));
    if (!isset(ALLOWED_MIME[$mime])) {
        $failures[] = $label . ': formato não suportado (' . ($mime !== '' ? $mime : 'desconhecido') . ')';
        continue;
    }

    $filename = bin2hex(random_bytes(12)) . '.' . ALLOWED_MIME[$mime];
    $target   = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $target)) {
        $failures[] = $label . ': não foi possível salvar no servidor';
        continue;
    }
    @chmod($target, 0644);

    $width  = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);

    $imageId = create_image([
        'filename'      => $filename,
        'original_name' => function_exists('mb_substr') ? mb_substr($label, 0, 255, 'UTF-8') : substr($label, 0, 255),
        'mime'          => $mime,
        'size'          => $size,
        'width'         => $width,
        'height'        => $height,
        'created_at'    => date('c'),
        'categories'    => $categoryIds,
    ]);

    $uploaded[] = [
        'id'       => $imageId,
        'filename' => $filename,
        'url'      => UPLOAD_URL . $filename,
        'name'     => $label,
        'width'    => $width,
        'height'   => $height,
    ];
}

if ($uploaded === []) {
    json_response([
        'ok'       => false,
        'error'    => $failures !== [] ? implode(' · ', $failures) : 'Nenhuma imagem foi enviada.',
        'failures' => $failures,
    ], 422);
}

json_response([
    'ok'       => true,
    'uploaded' => $uploaded,
    'failures' => $failures,
]);
