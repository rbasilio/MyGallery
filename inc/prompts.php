<?php
declare(strict_types=1);

/**
 * Prompts: textos prontos guardados por usuário e classificados nas mesmas
 * categorias da galeria (tela "Prompts", prompts.php).
 *
 * Cada prompt fica no arquivo do usuário (data/users/<sha1 do e-mail>.json)
 * como:
 *
 * {
 *     "id": 1,
 *     "title": "Resumir artigo",        // opcional (vazio = início do texto)
 *     "text": "Resuma o texto abaixo...",
 *     "created_at": "2026-12-23T10:00:00-03:00",
 *     "categories": [1, 2]              // IDs das categorias do usuário
 * }
 *
 * Valem as mesmas regras de categorias das imagens e dos links: IDs de
 * categorias inexistentes são ignorados (create_prompt()/update_prompt()) e
 * excluir uma categoria só remove o vínculo (delete_category() em
 * helpers.php). O texto aparece em uma caixa de texto somente leitura na lista,
 * com um botão "Copiar" (initPromptCopy() em assets/js/app.js).
 */

/**
 * Junta espaços, tabulações e quebras de linha em um único espaço.
 */
function prompt_single_line(string $text): string
{
    $text  = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $text);
    $clean = preg_replace('/\s+/u', ' ', $text);

    return trim(is_string($clean) ? $clean : $text);
}

/**
 * Normaliza o título de um prompt: uma única linha, sem espaços nas pontas e
 * limitado a MAX_PROMPT_TITLE_CHARS caracteres. Título vazio é permitido (o
 * cartão passa a mostrar o início do texto).
 */
function prompt_normalize_title(string $title): string
{
    $title = prompt_single_line($title);

    return function_exists('mb_substr')
        ? mb_substr($title, 0, MAX_PROMPT_TITLE_CHARS, 'UTF-8')
        : substr($title, 0, MAX_PROMPT_TITLE_CHARS);
}

/**
 * Normaliza o texto de um prompt: quebras de linha padronizadas em "\n",
 * caracteres de controle removidos (tabulação e quebras ficam), espaços nas
 * pontas removidos e limite de MAX_PROMPT_TEXT_CHARS caracteres.
 */
function prompt_normalize_text(string $text): string
{
    $text  = str_replace(["\r\n", "\r"], "\n", $text);
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    $text  = trim(is_string($clean) ? $clean : $text);

    $text = function_exists('mb_substr')
        ? mb_substr($text, 0, MAX_PROMPT_TEXT_CHARS, 'UTF-8')
        : substr($text, 0, MAX_PROMPT_TEXT_CHARS);

    return trim($text);
}

/**
 * Primeira linha não vazia do texto, cortada em fim de palavra com "…": é o
 * título usado quando o prompt não tem título próprio.
 */
function prompt_excerpt(string $text, int $limit = 60): string
{
    $line = '';
    foreach (explode("\n", $text) as $candidate) {
        $candidate = prompt_single_line($candidate);
        if ($candidate !== '') {
            $line = $candidate;
            break;
        }
    }

    $length = function_exists('mb_strlen') ? mb_strlen($line, 'UTF-8') : strlen($line);
    if ($limit <= 0 || $length <= $limit) {
        return $line;
    }

    $cut   = function_exists('mb_substr') ? mb_substr($line, 0, $limit, 'UTF-8') : substr($line, 0, $limit);
    $space = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');

    if ($space !== false && $space > 0) {
        $cut = function_exists('mb_substr') ? mb_substr($cut, 0, $space, 'UTF-8') : substr($cut, 0, $space);
    }

    return rtrim($cut, " \t.,;:") . '…';
}

/**
 * Título exibido no cartão: o título informado ou, quando ele está vazio, o
 * início do texto (ou "Prompt #ID" se o texto também estiver vazio).
 *
 * @param array<string, mixed> $prompt
 */
function prompt_display_title(array $prompt): string
{
    $title = trim((string) ($prompt['title'] ?? ''));
    if ($title !== '') {
        return $title;
    }

    $excerpt = prompt_excerpt((string) ($prompt['text'] ?? ''));
    if ($excerpt !== '') {
        return $excerpt;
    }

    return t('prompts.untitled', ['id' => (int) ($prompt['id'] ?? 0)]);
}

/**
 * Número de linhas (atributo "rows") da caixa de texto que exibe o prompt:
 * acompanha as linhas e o comprimento do texto, entre $minRows e $maxRows.
 */
function prompt_textarea_rows(string $text, int $minRows = 3, int $maxRows = 10): int
{
    $length  = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    $lines   = substr_count($text, "\n") + 1;
    $wrapped = (int) ceil($length / 90);

    return max($minRows, min($maxRows, max($lines, $wrapped)));
}

/**
 * Lista os prompts (opcionalmente filtrados por categoria), do mais recente
 * para o mais antigo. "title" é o título exibido (prompt_display_title()) e
 * "own_title" é o título guardado (vazio quando o usuário não informou um).
 *
 * @return array<int, array<string, mixed>>
 */
function list_prompts(?int $categoryId = null): array
{
    $data  = store_read();
    $names = category_names($data['categories']);
    $list  = [];

    foreach ($data['prompts'] ?? [] as $prompt) {
        if ($categoryId !== null && !in_array($categoryId, $prompt['categories'], true)) {
            continue;
        }

        $categories = [];
        foreach ($prompt['categories'] as $linkedId) {
            if (isset($names[$linkedId])) {
                $categories[] = ['id' => $linkedId, 'name' => $names[$linkedId]];
            }
        }
        sort_by_name($categories);

        $text = (string) $prompt['text'];

        $list[] = [
            'id'         => $prompt['id'],
            'title'      => prompt_display_title($prompt),
            'own_title'  => (string) $prompt['title'],
            'text'       => $text,
            'rows'       => prompt_textarea_rows($text),
            'chars'      => function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text),
            'created_at' => $prompt['created_at'],
            'categories' => $categories,
        ];
    }

    usort($list, static function (array $a, array $b): int {
        return [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']];
    });

    return $list;
}

function find_prompt(int $id): ?array
{
    foreach (store_read()['prompts'] ?? [] as $prompt) {
        if ($prompt['id'] === $id) {
            return $prompt;
        }
    }

    return null;
}

/**
 * Registra um prompt e devolve o ID gerado (0 quando o texto fica vazio).
 * Categorias inexistentes são ignoradas.
 *
 * @param array{title?:string, text:string, created_at?:string, categories?:array<int, int|string>} $fields
 */
function create_prompt(array $fields): int
{
    $text = prompt_normalize_text((string) ($fields['text'] ?? ''));
    if ($text === '') {
        return 0;
    }
    $title = prompt_normalize_title((string) ($fields['title'] ?? ''));

    return (int) store_update(static function (array &$data) use ($fields, $title, $text): int {
        $valid       = array_column($data['categories'], 'id');
        $requested   = array_map('intval', (array) ($fields['categories'] ?? []));
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        $id = $data['next_prompt_id']++;

        $data['prompts'][] = [
            'id'         => $id,
            'title'      => $title,
            'text'       => $text,
            'created_at' => (string) ($fields['created_at'] ?? date('c')),
            'categories' => $categoryIds,
        ];

        return $id;
    });
}

/**
 * Altera título e texto de um prompt; quando $fields traz "categories", as
 * categorias também são substituídas. Devolve false se o prompt não existir
 * ou se o texto ficar vazio.
 *
 * @param array{title?:string, text?:string, categories?:array<int, int|string>} $fields
 */
function update_prompt(int $id, array $fields): bool
{
    $text = prompt_normalize_text((string) ($fields['text'] ?? ''));
    if ($id <= 0 || $text === '') {
        return false;
    }

    $title         = prompt_normalize_title((string) ($fields['title'] ?? ''));
    $hasCategories = array_key_exists('categories', $fields);
    $requested     = array_map('intval', (array) ($fields['categories'] ?? []));

    return (bool) store_update(static function (array &$data) use ($id, $title, $text, $hasCategories, $requested): bool {
        $valid       = array_column($data['categories'], 'id');
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        foreach ($data['prompts'] as &$prompt) {
            if ($prompt['id'] !== $id) {
                continue;
            }

            $prompt['title'] = $title;
            $prompt['text']  = $text;
            if ($hasCategories) {
                $prompt['categories'] = $categoryIds;
            }
            unset($prompt);

            return true;
        }
        unset($prompt);

        return false;
    });
}

/**
 * Exclui um prompt.
 */
function delete_prompt(int $id): bool
{
    return (bool) store_update(static function (array &$data) use ($id): bool {
        $before = count($data['prompts']);

        $data['prompts'] = array_values(array_filter(
            $data['prompts'],
            static fn (array $prompt): bool => $prompt['id'] !== $id
        ));

        return count($data['prompts']) < $before;
    });
}

function count_prompts(?int $categoryId = null): int
{
    $data = store_read();

    if ($categoryId === null) {
        return count($data['prompts'] ?? []);
    }

    $total = 0;
    foreach ($data['prompts'] ?? [] as $prompt) {
        if (in_array($categoryId, $prompt['categories'], true)) {
            $total++;
        }
    }

    return $total;
}

