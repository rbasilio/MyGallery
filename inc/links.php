<?php
declare(strict_types=1);

/**
 * Links salvos (links.php): busca remota de título/miniatura/ícone, download
 * das imagens para "uploads/links/" e persistência no arquivo de dados.
 *
 * Ao salvar uma URL, o servidor:
 *   1. valida a URL (apenas http/https) e bloqueia destinos da rede local
 *      (SSRF: localhost, faixas privadas/reservadas e redirecionamentos para
 *      esses endereços);
 *   2. lê o HTML da página (limitado a MAX_LINK_HTML_BYTES, ou a
 *      MAX_LINK_YOUTUBE_HTML_BYTES no YouTube) e extrai
 *      og:title/twitter:title/<title>, og:description/twitter:description/
 *      description, og:image/twitter:image e os ícones declarados
 *      (apple-touch-icon/icon); quando o título não serve (vazio ou só o nome
 *      do serviço/host), o cartão fica com um trecho da descrição — veja
 *      link_title_from_meta();
 *   3. baixa a miniatura e o ícone (limitados a MAX_LINK_ASSET_BYTES),
 *      validando o tipo real da imagem; sem ícone declarado, tenta
 *      /favicon.ico e, por último, o serviço de favicons do Google;
 *   4. grava no JSON apenas título, host, URL e os nomes dos arquivos locais.
 *
 * Sites que exigem login ou bloqueiam robôs (Instagram, por exemplo, em
 * algumas situações) podem não devolver as tags: nesse caso o link é salvo
 * com o título padrão (o host) e sem miniatura. No Instagram o og:title vem
 * como "Nome no Instagram: "legenda"" e o og:description como "2 mil
 * curtidas, 10 comentários - usuario em 10 de maio de 2026: "legenda"";
 * link_instagram_title() guarda só a legenda (ou o nome do perfil, quando o
 * post não tem texto).
 *
 * Vídeos do YouTube (watch, youtu.be, shorts, embed, live, m./music.) têm um
 * caminho próprio: a URL é normalizada para o formato "watch?v=ID" (assim o
 * mesmo vídeo salvo por endereços diferentes é reconhecido como duplicata) e
 * os dados vêm do oEmbed público (título, canal e miniatura oficial). Canais e
 * playlists leem a própria página do YouTube, que só entrega o conteúdo com o
 * cookie de consentimento (LINK_YOUTUBE_COOKIE); sem ele vem a tela "Antes de
 * você continuar", sem título. O ícone desses cartões (e dos links do
 * Instagram) é um SVG embutido — veja link_brand_svg() — e os demais sites
 * usam o favicon baixado.
 */

/* --------------------------------------------------------------------------
 * URL e rede
 * ----------------------------------------------------------------------- */

/**
 * Normaliza a URL informada (completa com https:// quando falta o esquema) e
 * valida. Devolve null para qualquer coisa que não seja http(s) válido, com
 * usuário/senha embutidos ou acima de 2000 caracteres.
 */
function normalize_link_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2000) {
        return null;
    }
    if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url) !== 1) {
        $url = 'https://' . ltrim($url, '/');
    }

    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }

    $scheme = strtolower((string) $parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $rebuilt = $scheme . '://' . strtolower((string) $parts['host'])
        . (isset($parts['port']) ? ':' . (int) $parts['port'] : '')
        . (string) ($parts['path'] ?? '/');

    if (isset($parts['query']) && $parts['query'] !== '') {
        $rebuilt .= '?' . $parts['query'];
    }

    // Vídeo do YouTube: guarda sempre o endereço canônico (watch?v=ID), o que
    // também faz youtu.be/shorts/embed contarem como o mesmo link.
    $videoId = link_youtube_id($rebuilt);
    if ($videoId !== '') {
        return link_youtube_watch_url($videoId);
    }

    return $rebuilt;
}

/**
 * Host exibido no cartão do link (sem "www." e em minúsculas).
 */
function link_host_from_url(string $url): string
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = (string) preg_replace('/^www\./', '', $host);

    return trim($host, '[]');
}

/* --------------------------------------------------------------------------
 * YouTube
 * ----------------------------------------------------------------------- */

/**
 * O host pertence ao YouTube (youtube.com, youtu.be, youtube-nocookie.com e
 * quaisquer subdomínios, como www., m. e music.)?
 */
function link_is_youtube_host(string $host): bool
{
    $host = strtolower(trim($host, '.'));
    if ($host === '') {
        return false;
    }

    foreach (['youtube.com', 'youtu.be', 'youtube-nocookie.com'] as $base) {
        if ($host === $base || str_ends_with($host, '.' . $base)) {
            return true;
        }
    }

    return false;
}

/**
 * ID do vídeo em uma URL do YouTube ('' quando não é um vídeo: canal, página
 * inicial, playlist etc.). Aceita watch?v=, youtu.be/, /shorts/, /embed/,
 * /live/ e /v/.
 */
function link_youtube_id(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }

    $host = strtolower((string) $parts['host']);
    if (!link_is_youtube_host($host)) {
        return '';
    }

    $path = trim((string) ($parts['path'] ?? ''), '/');
    $id   = '';

    if ($host === 'youtu.be' || str_ends_with($host, '.youtu.be')) {
        $id = (string) (explode('/', $path)[0] ?? '');
    } else {
        if (isset($parts['query'])) {
            parse_str((string) $parts['query'], $query);
            if (isset($query['v']) && is_string($query['v'])) {
                $id = $query['v'];
            }
        }
        if ($id === '') {
            $segments = explode('/', $path);
            $first    = strtolower((string) ($segments[0] ?? ''));
            if (in_array($first, ['shorts', 'embed', 'live', 'v', 'e'], true) && isset($segments[1])) {
                $id = (string) $segments[1];
            }
        }
    }

    return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? $id : '';
}

/**
 * Endereço canônico de um vídeo do YouTube.
 */
function link_youtube_watch_url(string $videoId): string
{
    return 'https://www.youtube.com/watch?v=' . rawurlencode($videoId);
}

/**
 * Nome exibido para páginas do YouTube que não são vídeos: "@canal" em
 * youtube.com/@canal e o nome em /c/nome, /user/nome ou /channel/ID.
 */
function link_youtube_channel_title(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return '';
    }
    if (!link_is_youtube_host(strtolower((string) $parts['host']))) {
        return '';
    }

    $segments = explode('/', trim((string) ($parts['path'] ?? ''), '/'));
    $first    = (string) ($segments[0] ?? '');
    $second   = (string) ($segments[1] ?? '');

    if ($first !== '' && $first[0] === '@') {
        return link_trim_text($first, 60);
    }
    if ($second !== '' && in_array(strtolower($first), ['c', 'user', 'channel'], true)) {
        return link_trim_text(rawurldecode($second), 60);
    }

    return '';
}

/**
 * Serviço de origem do link: "youtube" ou "site".
 */
function link_provider_from_url(string $url): string
{
    return link_is_youtube_host(link_host_from_url($url)) ? 'youtube' : 'site';
}

/**
 * Endereço IP público? Bloqueia faixas privadas, reservadas e CGNAT.
 */
function link_ip_is_public(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $long  = ip2long($ip);
        $start = ip2long('100.64.0.0');   // CGNAT (RFC 6598)
        $end   = ip2long('100.127.255.255');
        if ($long !== false && $start !== false && $end !== false && $long >= $start && $long <= $end) {
            return false;
        }
    }

    return true;
}

/**
 * O host da URL resolve somente para endereços públicos? Usado antes de cada
 * requisição (inclusive em cada salto de redirecionamento).
 */
function link_host_is_public(string $url): bool
{
    $host = trim(strtolower((string) parse_url($url, PHP_URL_HOST)), '[]');
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
        return false;
    }

    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return link_ip_is_public($host);
    }

    $ips = [];
    if (function_exists('gethostbynamel')) {
        $ips = gethostbynamel($host) ?: [];
    }
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }
    }

    if ($ips === []) {
        return false;
    }
    foreach ($ips as $ip) {
        if (!link_ip_is_public($ip)) {
            return false;
        }
    }

    return true;
}

/**
 * Requisição HTTP GET de um único salto (sem seguir redirecionamentos).
 *
 * @return array{status:int, body:string, content_type:string, location:string}|null
 */
function link_http_once(string $url, int $maxBytes): ?array
{
    $agent   = 'Mozilla/5.0 (compatible; MinhaGaleria/1.0; link preview)';
    $headers = [
        'Accept: text/html,application/xhtml+xml,image/avif,image/webp,image/*;q=0.8,*/*;q=0.5',
        'Accept-Language: pt-BR,pt;q=0.9,en;q=0.8',
    ];

    // A página do YouTube (canais, playlists) só entrega o conteúdo com o
    // cookie de consentimento; sem ele vem a tela "Antes de você continuar",
    // sem título nem miniatura.
    if (link_is_youtube_host(link_host_from_url($url))) {
        $headers[] = 'Cookie: ' . LINK_YOUTUBE_COOKIE;
    }

    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        if ($handle === false) {
            return null;
        }

        $buffer   = '';
        $location = '';
        $type     = '';
        $options  = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => LINK_FETCH_TIMEOUT,
            CURLOPT_USERAGENT      => $agent,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$location, &$type): int {
                $trimmed = trim($header);
                if (stripos($trimmed, 'location:') === 0) {
                    $location = trim(substr($trimmed, 9));
                } elseif (stripos($trimmed, 'content-type:') === 0) {
                    $type = trim(substr($trimmed, 13));
                }
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$buffer, $maxBytes): int {
                $room = $maxBytes - strlen($buffer);
                if ($room <= 0) {
                    return 0;
                }
                if (strlen($chunk) > $room) {
                    $buffer .= substr($chunk, 0, $room);
                    return 0;
                }
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($handle, $options);
        curl_exec($handle);
        $errno  = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if (($errno !== 0 || $status === 0) && $buffer === '') {
            return null;
        }

        return ['status' => $status, 'body' => $buffer, 'content_type' => $type, 'location' => $location];
    }

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'header'          => "User-Agent: {$agent}\r\n" . implode("\r\n", $headers) . "\r\n",
            'timeout'         => LINK_FETCH_TIMEOUT,
            'follow_location' => 0,
            'max_redirects'   => 1,
            'ignore_errors'   => true,
        ],
    ]);

    $handle = @fopen($url, 'rb', false, $context);
    if ($handle === false) {
        return null;
    }

    $body = '';
    while (!feof($handle) && strlen($body) < $maxBytes) {
        $chunk = fread($handle, 8192);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $body .= $chunk;
    }
    fclose($handle);

    $status   = 0;
    $location = '';
    $type     = '';
    foreach ((array) ($http_response_header ?? []) as $line) {
        $line = (string) $line;
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
            $status = (int) $matches[1];
        } elseif (stripos($line, 'location:') === 0) {
            $location = trim(substr($line, 9));
        } elseif (stripos($line, 'content-type:') === 0) {
            $type = trim(substr($line, 13));
        }
    }

    if ($status === 0 && $body === '') {
        return null;
    }

    return ['status' => $status, 'body' => substr($body, 0, $maxBytes), 'content_type' => $type, 'location' => $location];
}

/**
 * Requisição HTTP GET com limite de bytes e redirecionamentos manuais (cada
 * salto é validado para não cair na rede local).
 *
 * @return array{status:int, body:string, content_type:string, effective_url:string}|null
 */
function link_http_get(string $url, int $maxBytes): ?array
{
    $current = $url;

    for ($hop = 0; $hop <= 5; $hop++) {
        if (!link_host_is_public($current)) {
            return null;
        }

        $response = link_http_once($current, $maxBytes);
        if ($response === null) {
            return null;
        }

        if ($response['location'] !== '' && in_array($response['status'], [301, 302, 303, 307, 308], true)) {
            $next = link_resolve_url($current, $response['location']);
            if ($next === null) {
                return null;
            }
            $current = $next;
            continue;
        }

        return [
            'status'        => $response['status'],
            'body'          => $response['body'],
            'content_type'  => $response['content_type'],
            'effective_url' => $current,
        ];
    }

    return null;
}

/* --------------------------------------------------------------------------
 * Resolução de URLs e leitura do HTML
 * ----------------------------------------------------------------------- */

/**
 * Resolve uma referência relativa ("/img.png", "//cdn/x.jpg", "../a.png")
 * contra a URL base e devolve a URL absoluta já normalizada.
 */
function link_resolve_url(string $base, string $ref): ?string
{
    $ref = trim(str_replace(["\r", "\n", "\t", ' '], ['', '', '', '%20'], $ref));
    if ($ref === '' || preg_match('#^(data|javascript|mailto|tel):#i', $ref) === 1) {
        return null;
    }

    $parts = parse_url($base);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    $scheme = strtolower((string) $parts['scheme']);
    $origin = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');

    if (str_starts_with($ref, '//')) {
        $absolute = $scheme . ':' . $ref;
    } elseif (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $ref) === 1) {
        $absolute = $ref;
    } elseif ($ref[0] === '#') {
        return null;
    } elseif ($ref[0] === '/') {
        $absolute = $origin . $ref;
    } elseif ($ref[0] === '?') {
        $absolute = $origin . (string) ($parts['path'] ?? '/') . $ref;
    } else {
        $path = (string) ($parts['path'] ?? '/');
        $cut  = strrpos($path, '/');
        $dir  = $cut === false ? '/' : substr($path, 0, $cut + 1);
        $absolute = $origin . $dir . $ref;
    }

    return normalize_link_url(link_collapse_dot_segments($absolute));
}

/**
 * Remove os segmentos "." e ".." (e barras duplicadas) do caminho da URL.
 */
function link_collapse_dot_segments(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $url;
    }

    $resolved = [];
    foreach (explode('/', (string) ($parts['path'] ?? '/')) as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            array_pop($resolved);
            continue;
        }
        $resolved[] = $segment;
    }

    $rebuilt = $parts['scheme'] . '://' . $parts['host']
        . (isset($parts['port']) ? ':' . (int) $parts['port'] : '')
        . '/' . implode('/', $resolved);
    if (isset($parts['query']) && $parts['query'] !== '') {
        $rebuilt .= '?' . $parts['query'];
    }

    return $rebuilt;
}

/**
 * Decodifica entidades HTML e normaliza espaços de um texto extraído.
 */
function link_clean_text(string $value): string
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = (string) preg_replace('/\s+/u', ' ', $value);

    return trim($value);
}

function link_trim_text(string $value, int $max): string
{
    $value = trim($value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }

    return substr($value, 0, $max);
}

/**
 * Lê os atributos de uma tag HTML (aceita aspas duplas, simples ou ausentes).
 *
 * @return array<string, string>
 */
function link_parse_tag_attributes(string $tag): array
{
    $attributes = [];
    $pattern    = '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>`]+))/';

    if (preg_match_all($pattern, $tag, $matches, PREG_SET_ORDER) > 0) {
        foreach ($matches as $match) {
            $name  = strtolower((string) $match[1]);
            $value = '';
            foreach ([3, 4, 5] as $index) {
                if (isset($match[$index]) && $match[$index] !== '') {
                    $value = (string) $match[$index];
                    break;
                }
            }
            if (!isset($attributes[$name])) {
                $attributes[$name] = link_clean_text($value);
            }
        }
    }

    return $attributes;
}

/**
 * Host pertence ao Instagram (instagram.com e subdomínios)?
 */
function link_is_instagram_host(string $host): bool
{
    $host = strtolower(trim($host, '.'));

    return $host === 'instagram.com' || str_ends_with($host, '.instagram.com');
}

/**
 * Texto em minúsculas (com mbstring quando disponível).
 */
function link_lower(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

/**
 * Limita o texto a $max caracteres, cortando numa fronteira de palavra e
 * acrescentando "…" quando precisa cortar.
 */
function link_excerpt_text(string $value, int $max): string
{
    $value  = trim($value);
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($length <= $max) {
        return $value;
    }

    $cut   = rtrim(link_trim_text($value, max(1, $max - 1)));
    $space = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');
    if ($space !== false && $space > (int) ($max * 0.6)) {
        $cut = link_trim_text($cut, (int) $space);
    }

    return rtrim($cut, " \t.,;:-") . '…';
}

/**
 * Texto entre aspas no fim da meta tag ("...: "legenda""), que é como o
 * Instagram (e alguns sites) guardam a descrição do post. '' quando não há.
 */
function link_quoted_text(string $value): string
{
    if (preg_match('/:\s*"(.*?)(?:"\s*\.?)?$/su', link_clean_text($value), $matches) !== 1) {
        return '';
    }

    return link_clean_text($matches[1]);
}

/**
 * Texto da descrição da página (og:description, twitter:description ou
 * description), já limpo.
 *
 * @param array<string, string> $meta
 */
function link_meta_description(array $meta): string
{
    foreach (['og:description', 'twitter:description', 'description'] as $key) {
        $text = link_clean_text((string) ($meta[$key] ?? ''));
        if ($text !== '') {
            return $text;
        }
    }

    return '';
}

/**
 * Trecho aproveitável de uma descrição: o texto entre aspas, quando houver
 * ("2 mil curtidas, 10 comentários - usuario em 10 de maio de 2026: "legenda""),
 * ou a própria descrição.
 */
function link_description_excerpt(string $description): string
{
    $description = link_clean_text($description);
    if ($description === '') {
        return '';
    }

    $quoted = link_quoted_text($description);

    return $quoted !== '' ? $quoted : $description;
}

/**
 * Título "limpo" de uma página do Instagram: a legenda do post ou, quando o
 * post não tem texto, o nome do perfil (com o @usuario, se a página informar).
 *
 * O Instagram publica o og:title como "Nome no Instagram: "legenda"" (uma
 * legenda longa vem cortada, sem a aspa final), o twitter:title como
 * "Nome (@usuario) • Reel do Instagram" e o og:description como "2 mil
 * curtidas, 10 comentários - usuario em 10 de maio de 2026: "legenda"".
 */
function link_instagram_title(string $title): string
{
    $title = link_clean_text($title);
    if ($title === '') {
        return '';
    }

    $caption = link_quoted_text($title);
    if ($caption !== '') {
        return $caption;
    }

    // Sem legenda: sobra o nome do perfil.
    $title = (string) preg_replace('/:\s*"\s*"?\s*$/u', '', $title);
    $title = (string) preg_replace('/\s*•.*$/us', '', $title);
    $title = (string) preg_replace('/\s+(?:no|on)\s+Instagram$/iu', '', $title);

    return link_clean_text($title);
}

/**
 * O texto é só o nome do serviço (Instagram, YouTube...) ou do host, sem
 * valor como título do cartão?
 */
function link_title_is_generic(string $title, string $host = '', string $siteName = ''): bool
{
    $key = link_lower(link_clean_text($title));
    if ($key === '') {
        return true;
    }

    $generic = ['instagram', 'youtube', 'facebook', 'tiktok', 'twitter', 'linkedin', 'pinterest', 'x'];
    $host    = link_lower(trim($host));
    if ($host !== '') {
        $generic[] = $host;
        $generic[] = (string) preg_replace('/\.[a-z.]+$/', '', $host); // "youtube" de "youtube.com"
    }
    if ($siteName !== '') {
        $generic[] = link_lower(link_clean_text($siteName));
    }

    return in_array($key, $generic, true);
}

/**
 * Escolhe o título do cartão com o que a página oferece: o título (og:title,
 * twitter:title, <title> e og:site_name) e, quando ele não serve (vazio, só o
 * nome do serviço ou o host), um trecho da descrição. No Instagram vale a
 * legenda do post (veja link_instagram_title()).
 *
 * @param array<string, string> $meta
 */
function link_title_from_meta(array $meta, string $titleTag, string $baseUrl): string
{
    $host        = link_host_from_url($baseUrl);
    $siteName    = link_clean_text((string) ($meta['og:site_name'] ?? ''));
    $description = link_meta_description($meta);
    $instagram   = link_is_instagram_host($host);

    $titles = [
        link_clean_text((string) ($meta['og:title'] ?? '')),
        link_clean_text((string) ($meta['twitter:title'] ?? '')),
        link_clean_text($titleTag),
        $siteName,
    ];

    if ($instagram) {
        // A legenda do post vem no og:title ou na descrição, sempre entre
        // aspas; sem ela, o twitter:title traz o perfil com o @usuario
        // ("Nome (@usuario) • Reel do Instagram").
        $caption    = link_quoted_text($titles[0]);
        $candidates = [
            $caption !== '' ? $caption : link_quoted_text($description),
            $titles[1],
            $titles[0],
            $titles[2],
            $titles[3],
        ];
    } else {
        $candidates = $titles;
    }

    foreach ($candidates as $candidate) {
        $text = $instagram ? link_instagram_title($candidate) : $candidate;
        if (!link_title_is_generic($text, $host, $siteName)) {
            return $text;
        }
    }

    // Sem título aproveitável: um trecho da descrição do post.
    $excerpt = link_description_excerpt($description);
    if (!link_title_is_generic($excerpt, $host, $siteName)) {
        return $excerpt;
    }

    // Último recurso: o primeiro título não vazio, mesmo repetindo o serviço.
    foreach ($candidates as $candidate) {
        $text = $instagram ? link_instagram_title($candidate) : $candidate;
        if ($text !== '') {
            return $text;
        }
    }

    return '';
}

/**
 * Extrai título, miniatura e ícone do HTML da página. O título vem de
 * link_title_from_meta(), que prefere o texto do conteúdo (a legenda do post,
 * no Instagram) a nomes genéricos do serviço.
 *
 * @return array{title:string, thumbnail:?string, icon:?string}
 */
function link_parse_html(string $html, string $baseUrl): array
{
    $meta = [];
    if (preg_match_all('/<meta\b[^>]*>/i', $html, $matches) > 0) {
        foreach ($matches[0] as $tag) {
            $attributes = link_parse_tag_attributes($tag);
            $key        = strtolower((string) ($attributes['property'] ?? ($attributes['name'] ?? '')));
            if ($key === '' || isset($meta[$key]) || !isset($attributes['content'])) {
                continue;
            }
            $meta[$key] = $attributes['content'];
        }
    }

    $title = '';
    if (preg_match('/<title\b[^>]*>(.*?)<\/title\s*>/is', $html, $matches) === 1) {
        $title = link_clean_text(strip_tags((string) $matches[1]));
    }

    $icons = [];
    if (preg_match_all('/<link\b[^>]*>/i', $html, $matches) > 0) {
        foreach ($matches[0] as $tag) {
            $attributes = link_parse_tag_attributes($tag);
            $rel        = strtolower((string) ($attributes['rel'] ?? ''));
            $href       = (string) ($attributes['href'] ?? '');
            if ($rel === '' || $href === '') {
                continue;
            }
            $tokens = preg_split('/\s+/', $rel) ?: [];
            if (in_array('apple-touch-icon', $tokens, true) || in_array('apple-touch-icon-precomposed', $tokens, true)) {
                $icons[] = ['score' => 3, 'href' => $href];
            } elseif (in_array('icon', $tokens, true)) {
                $icons[] = ['score' => 2, 'href' => $href];
            }
        }
    }

    $candidateTitle = link_title_from_meta($meta, $title, $baseUrl);

    $thumbRef = (string) ($meta['og:image'] ?? '');
    if ($thumbRef === '') {
        $thumbRef = (string) ($meta['og:image:secure_url'] ?? '');
    }
    if ($thumbRef === '') {
        $thumbRef = (string) ($meta['twitter:image'] ?? ($meta['twitter:image:src'] ?? ''));
    }

    // Estável: com a mesma pontuação prevalece a ordem em que apareceu no HTML.
    usort($icons, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

    return [
        'title'     => link_excerpt_text($candidateTitle, 300),
        'thumbnail' => $thumbRef !== '' ? link_resolve_url($baseUrl, $thumbRef) : null,
        'icon'      => isset($icons[0]) ? link_resolve_url($baseUrl, (string) $icons[0]['href']) : null,
    ];
}

/* --------------------------------------------------------------------------
 * Download de imagens (miniatura e ícone)
 * ----------------------------------------------------------------------- */

/**
 * Extensão a partir do tipo real da imagem (rejeita SVG e outros formatos).
 */
function link_image_extension(string $bytes): ?string
{
    $map = [
        'image/jpeg'               => 'jpg',
        'image/pjpeg'              => 'jpg',
        'image/png'                => 'png',
        'image/gif'                => 'gif',
        'image/webp'               => 'webp',
        'image/avif'               => 'avif',
        'image/x-icon'             => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/ico'                => 'ico',
    ];

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = finfo_buffer($finfo, $bytes);
            finfo_close($finfo);
            if (is_string($mime) && isset($map[strtolower($mime)])) {
                return $map[strtolower($mime)];
            }
        }
    }

    $info = @getimagesizefromstring($bytes);
    if (is_array($info) && isset($info['mime']) && isset($map[strtolower((string) $info['mime'])])) {
        return $map[strtolower((string) $info['mime'])];
    }

    // Assinaturas conhecidas (quando fileinfo/gd não estão disponíveis).
    if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
        return 'jpg';
    }
    if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
        return 'png';
    }
    if (str_starts_with($bytes, 'GIF8')) {
        return 'gif';
    }
    if (str_starts_with($bytes, "\x00\x00\x01\x00")) {
        return 'ico';
    }
    if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
        return 'webp';
    }
    if (substr($bytes, 4, 4) === 'ftyp' && str_contains(substr($bytes, 8, 4), 'avif')) {
        return 'avif';
    }

    return null;
}

/**
 * Guarda os bytes de uma imagem em uploads/links/ com nome aleatório.
 * Devolve o nome do arquivo ou null se o formato não for aceito.
 */
function link_save_image(string $bytes): ?string
{
    $extension = link_image_extension($bytes);
    if ($extension === null) {
        return null;
    }
    if (!is_dir(LINK_ASSET_DIR) && !@mkdir(LINK_ASSET_DIR, 0775, true) && !is_dir(LINK_ASSET_DIR)) {
        return null;
    }

    $filename = bin2hex(random_bytes(12)) . '.' . $extension;
    if (@file_put_contents(LINK_ASSET_DIR . DIRECTORY_SEPARATOR . $filename, $bytes) === false) {
        return null;
    }
    @chmod(LINK_ASSET_DIR . DIRECTORY_SEPARATOR . $filename, 0644);

    return $filename;
}

/**
 * Baixa uma imagem remota (limitada a MAX_LINK_ASSET_BYTES) e guarda localmente.
 */
function link_download_image(string $url): ?string
{
    if (preg_match('#^https?://#i', $url) !== 1) {
        return null;
    }

    $response = link_http_get($url, MAX_LINK_ASSET_BYTES);
    if ($response === null || $response['status'] < 200 || $response['status'] >= 300 || $response['body'] === '') {
        return null;
    }

    return link_save_image($response['body']);
}

/**
 * Baixa o ícone do site: primeiro os ícones declarados no HTML, depois
 * /apple-touch-icon.png e /favicon.ico do próprio host, o serviço de ícones do
 * DuckDuckGo e, por último, o serviço de favicons do Google.
 *
 * @param array<int, string> $candidates
 */
function link_download_icon(array $candidates, string $host): string
{
    $urls = $candidates;
    if ($host !== '') {
        $urls[] = 'https://' . $host . '/apple-touch-icon.png';
        $urls[] = 'https://' . $host . '/favicon.ico';
        $urls[] = 'https://icons.duckduckgo.com/ip3/' . rawurlencode($host) . '.ico';
        $urls[] = 'https://www.google.com/s2/favicons?domain=' . rawurlencode($host) . '&sz=128';
    }

    foreach (array_unique($urls) as $candidate) {
        $filename = link_download_image((string) $candidate);
        if ($filename !== null) {
            return $filename;
        }
    }

    return '';
}

/**
 * Consulta o oEmbed público do YouTube (não exige chave de API). Devolve
 * título, canal e URL da miniatura; null quando o vídeo não existe ou o
 * serviço não respondeu.
 *
 * @return array{title:string, author:string, thumbnail:string}|null
 */
function link_youtube_oembed(string $watchUrl): ?array
{
    $endpoint = 'https://www.youtube.com/oembed?url=' . rawurlencode($watchUrl) . '&format=json';
    $response = link_http_get($endpoint, 64 * 1024);

    if ($response === null || $response['status'] < 200 || $response['status'] >= 300 || $response['body'] === '') {
        return null;
    }

    $data = json_decode($response['body'], true);
    if (!is_array($data)) {
        return null;
    }

    $thumbnail = (string) ($data['thumbnail_url'] ?? '');

    return [
        'title'     => link_trim_text(link_clean_text((string) ($data['title'] ?? '')), 300),
        'author'    => link_trim_text(link_clean_text((string) ($data['author_name'] ?? '')), 120),
        'thumbnail' => preg_match('#^https?://#i', $thumbnail) === 1 ? $thumbnail : '',
    ];
}

/**
 * Dados de um vídeo do YouTube: título e canal pelo oEmbed e miniatura oficial
 * baixada para uploads/links (com a miniatura padrão do i.ytimg.com como
 * reserva). O ícone fica vazio de propósito: o cartão usa o SVG da marca.
 *
 * @return array{ok:bool, error:?string, title:string, host:string, thumbnail:string, icon:string, author:string}
 */
function link_youtube_metadata(string $videoId): array
{
    $host   = 'youtube.com';
    $result = ['ok' => false, 'error' => 'fetch', 'title' => $host, 'host' => $host, 'thumbnail' => '', 'icon' => '', 'author' => ''];

    $oembed = link_youtube_oembed(link_youtube_watch_url($videoId));
    if ($oembed !== null) {
        if ($oembed['title'] !== '') {
            $result['title'] = $oembed['title'];
        }
        $result['author'] = $oembed['author'];
        if ($oembed['thumbnail'] !== '') {
            $result['thumbnail'] = link_download_image($oembed['thumbnail']) ?? '';
        }
    }

    if ($result['thumbnail'] === '') {
        $fallback = 'https://i.ytimg.com/vi/' . rawurlencode($videoId) . '/hqdefault.jpg';
        $result['thumbnail'] = link_download_image($fallback) ?? '';
    }

    if ($oembed !== null || $result['thumbnail'] !== '') {
        $result['ok']    = true;
        $result['error'] = null;
    }

    return $result;
}

/**
 * Ícone de marca (SVG embutido) para os serviços conhecidos: garante um ícone
 * nítido mesmo quando o site não fornece favicon. Devolve string vazia para os
 * demais hosts (o cartão usa o favicon baixado ou a inicial do host).
 *
 * @param array{provider?:string, host?:string, url?:string} $link
 */
function link_brand_key(array $link): string
{
    $provider = (string) ($link['provider'] ?? '');
    $host     = strtolower((string) ($link['host'] ?? ''));
    if ($host === '') {
        $host = link_host_from_url((string) ($link['url'] ?? ''));
    }

    if ($provider === 'youtube' || link_is_youtube_host($host)) {
        return 'youtube';
    }
    if (link_is_instagram_host($host)) {
        return 'instagram';
    }

    return '';
}

/**
 * Segmentos do caminho de uma URL (sem as barras das pontas).
 *
 * @return array<int, string>
 */
function link_url_segments(string $url): array
{
    $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

    return $path === '' ? [] : explode('/', $path);
}

/**
 * Tipo de conteúdo do link, usado no rótulo em maiúsculas exibido acima do
 * cartão ("Vídeo no YouTube", "Post no Instagram" etc.). Devolve o sufixo da
 * chave de tradução "links.kicker_<tipo>" (veja inc/lang/pt.php).
 *
 * @param array{provider?:string, host?:string, url?:string, video_id?:string} $link
 */
function link_kind_key(array $link): string
{
    $brand    = link_brand_key($link);
    $url      = (string) ($link['url'] ?? '');
    $segments = link_url_segments($url);
    $first    = strtolower((string) ($segments[0] ?? ''));

    if ($brand === 'youtube') {
        $videoId = (string) ($link['video_id'] ?? '');
        if ($videoId === '') {
            $videoId = link_youtube_id($url);
        }
        if ($videoId !== '') {
            return 'youtube_video';
        }
        if ($first === 'playlist') {
            return 'youtube_playlist';
        }
        if ($first !== '' && ($first[0] === '@' || in_array($first, ['c', 'user', 'channel'], true))) {
            return 'youtube_channel';
        }

        return 'youtube';
    }

    if ($brand === 'instagram') {
        if (in_array($first, ['p', 'tv'], true)) {
            return 'instagram_post';
        }
        if ($first === 'reel' || $first === 'reels') {
            return 'instagram_reel';
        }
        if ($first === 'stories' || $first === 'story') {
            return 'instagram_story';
        }

        return count($segments) === 1 ? 'instagram_profile' : 'instagram';
    }

    return 'site';
}

/**
 * SVG (24x24) do ícone de marca. As cores são fixas (marcas) e o conteúdo é
 * constante — pode ser impresso direto no HTML, sem escape.
 */
function link_brand_svg(string $key): string
{
    switch ($key) {
        case 'youtube':
            return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
                . '<path fill="#ff3d3d" d="M21.6 7.2a2.8 2.8 0 0 0-2-2C17.9 4.8 12 4.8 12 4.8s-5.9 0-7.6.4a2.8 2.8 0 0 0-2 2A29 29 0 0 0 2 12a29 29 0 0 0 .4 4.8 2.8 2.8 0 0 0 2 2c1.7.4 7.6.4 7.6.4s5.9 0 7.6-.4a2.8 2.8 0 0 0 2-2A29 29 0 0 0 22 12a29 29 0 0 0-.4-4.8Z"/>'
                . '<path fill="#ffffff" d="M10 15.2V8.8L15.2 12 10 15.2Z"/>'
                . '</svg>';
        case 'instagram':
            return '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">'
                . '<rect x="3" y="3" width="18" height="18" rx="5" stroke="#e1306c" stroke-width="2"/>'
                . '<circle cx="12" cy="12" r="4.2" stroke="#e1306c" stroke-width="2"/>'
                . '<circle cx="17.2" cy="6.8" r="1.15" fill="#e1306c"/>'
                . '</svg>';
    }

    return '';
}

/**
 * Busca título, miniatura e ícone de uma URL.
 *
 * "ok" é true quando a página respondeu e pôde ser lida; links diretos para
 * imagens usam a própria imagem como miniatura; vídeos do YouTube usam o
 * oEmbed (veja link_youtube_metadata()). Em "error": "invalid" (URL
 * inválida), "blocked" (rede local) ou "fetch" (site não respondeu).
 *
 * @return array{ok:bool, error:?string, title:string, host:string, thumbnail:string, icon:string, author:string}
 */
function link_fetch_metadata(string $url): array
{
    $result = ['ok' => false, 'error' => 'invalid', 'title' => '', 'host' => '', 'thumbnail' => '', 'icon' => '', 'author' => ''];

    $url = normalize_link_url($url);
    if ($url === null) {
        return $result;
    }

    // Vídeo do YouTube: oEmbed (título, canal e miniatura oficial) em vez da página.
    $videoId = link_youtube_id($url);
    if ($videoId !== '') {
        return link_youtube_metadata($videoId);
    }

    $host            = link_host_from_url($url);
    $result['host']  = $host;
    $result['title'] = $host;

    if (!link_host_is_public($url)) {
        $result['error'] = 'blocked';
        return $result;
    }

    // No YouTube (canal, playlist) as meta tags só aparecem depois de quase
    // 900 KB de scripts no <head>.
    $limit    = link_is_youtube_host($host) ? MAX_LINK_YOUTUBE_HTML_BYTES : MAX_LINK_HTML_BYTES;
    $response = link_http_get($url, $limit);
    if ($response === null || $response['status'] < 200 || $response['status'] >= 400) {
        $result['error'] = 'fetch';
        return $result;
    }

    $contentType = strtolower(trim(explode(';', $response['content_type'])[0]));
    $finalUrl    = $response['effective_url'] !== '' ? $response['effective_url'] : $url;

    // Link direto para uma imagem: usa a própria imagem como miniatura.
    if (str_starts_with($contentType, 'image/')) {
        $name = pathinfo((string) parse_url($finalUrl, PHP_URL_PATH), PATHINFO_FILENAME);
        $result['title']     = link_trim_text($name !== '' ? $name : $host, 300);
        $result['thumbnail'] = link_download_image($finalUrl) ?? link_save_image($response['body']) ?? '';
        $result['icon']      = link_download_icon([], $host);
        $result['ok']        = true;
        $result['error']     = null;
        return $result;
    }

    $parsed = link_parse_html($response['body'], $finalUrl);
    if ($parsed['title'] !== '') {
        $result['title'] = $parsed['title'];
    } elseif (link_is_youtube_host($host)) {
        // Página do YouTube sem meta tags: usa o @canal (ou /c/nome) da URL.
        $channel = link_youtube_channel_title($url);
        if ($channel !== '') {
            $result['title'] = $channel;
        }
    }
    if ($parsed['thumbnail'] !== null) {
        $result['thumbnail'] = link_download_image($parsed['thumbnail']) ?? '';
    }
    $result['icon']  = link_download_icon($parsed['icon'] !== null ? [$parsed['icon']] : [], $host);
    $result['ok']    = true;
    $result['error'] = null;

    return $result;
}

/* --------------------------------------------------------------------------
 * Persistência dos links
 * ----------------------------------------------------------------------- */

/**
 * URL pública de um arquivo guardado em uploads/links (string vazia se não há).
 */
function link_asset_url(string $filename): string
{
    return $filename === '' ? '' : LINK_ASSET_URL . rawurlencode(basename($filename));
}

/**
 * Caminho absoluto de um arquivo em uploads/links (sempre dentro da pasta).
 */
function link_asset_path(string $filename): ?string
{
    $filename = basename($filename);
    if ($filename === '' || $filename === '.' || $filename === '..') {
        return null;
    }

    return LINK_ASSET_DIR . DIRECTORY_SEPARATOR . $filename;
}

function link_remove_asset(string $filename): void
{
    $path = link_asset_path($filename);
    if ($path !== null && is_file($path)) {
        @unlink($path);
    }
}

/**
 * Primeira letra de um texto (usada como ícone/miniatura reserva nos cartões).
 */
function link_initial(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '•';
    }
    $letter = function_exists('mb_substr') ? mb_substr($text, 0, 1, 'UTF-8') : substr($text, 0, 1);

    return function_exists('mb_strtoupper') ? mb_strtoupper($letter, 'UTF-8') : strtoupper($letter);
}

/**
 * Título exibido no cartão: limpa o título do Instagram gravado por versões
 * anteriores ("Nome no Instagram: "legenda"" vira a legenda) e usa o host
 * quando não há título.
 *
 * @param array{title?:string, host?:string} $link
 */
function link_display_title(array $link): string
{
    $title = (string) ($link['title'] ?? '');
    $host  = (string) ($link['host'] ?? '');

    if ($title !== '' && link_is_instagram_host($host)) {
        $clean = link_instagram_title($title);
        if (!link_title_is_generic($clean, $host)) {
            $title = $clean;
        }
    }

    return $title !== '' ? $title : $host;
}

/**
 * Link antigo cujo título guardado não serve para o cartão: é só o nome do
 * serviço ("Instagram", "YouTube"...) ou o host e ainda não passou pela busca
 * nova de título. Vale reler a página de origem, o que fica registrado em
 * "title_checked" para não repetir a requisição a cada carregamento.
 *
 * @param array{title?:string, host?:string, title_checked?:bool} $link
 */
function link_needs_title_refresh(array $link): bool
{
    if (!empty($link['title_checked'])) {
        return false;
    }

    $host  = (string) ($link['host'] ?? '');
    $title = link_display_title($link);

    // Título vazio ou igual ao host é o resultado normal de um site que
    // bloqueia robôs: não vale outra requisição.
    return $title !== '' && $title !== $host && link_title_is_generic($title, $host);
}

/**
 * Relê a página de origem dos links antigos que ficaram com um título genérico
 * (veja link_needs_title_refresh()) e grava o título encontrado, junto do canal
 * e das imagens que faltavam. Devolve quantos links receberam um título novo.
 * No máximo $limit links são revistos por chamada (LINK_TITLE_REFRESH_LIMIT).
 */
function link_refresh_generic_titles(int $limit = LINK_TITLE_REFRESH_LIMIT): int
{
    $pending = [];
    if ($limit > 0) {
        foreach (store_read()['links'] as $link) {
            if (link_needs_title_refresh($link)) {
                $pending[] = $link;
                if (count($pending) >= $limit) {
                    break;
                }
            }
        }
    }

    if ($pending === []) {
        return 0;
    }

    $refreshed = [];
    foreach ($pending as $link) {
        $metadata = link_fetch_metadata((string) $link['url']);
        $title    = (string) $metadata['title'];

        if ($title === '' || link_title_is_generic($title, (string) ($link['host'] ?? ''))) {
            // Nada melhor: descarta as imagens baixadas e marca o link como
            // já verificado, para não repetir a tentativa.
            link_remove_asset((string) $metadata['thumbnail']);
            link_remove_asset((string) $metadata['icon']);
            $refreshed[(int) $link['id']] = null;
            continue;
        }

        // Miniaturas e ícones que o link já tem são mantidos.
        if ((string) ($link['thumbnail'] ?? '') !== '') {
            link_remove_asset((string) $metadata['thumbnail']);
        }
        if ((string) ($link['icon'] ?? '') !== '') {
            link_remove_asset((string) $metadata['icon']);
        }

        $refreshed[(int) $link['id']] = $metadata;
    }

    $count = 0;
    store_update(static function (array &$data) use ($refreshed, &$count): void {
        foreach ($data['links'] as &$link) {
            $id = (int) $link['id'];
            if (!array_key_exists($id, $refreshed)) {
                continue;
            }

            $link['title_checked'] = true;
            $metadata              = $refreshed[$id];
            if ($metadata === null) {
                continue;
            }

            $link['title'] = (string) $metadata['title'];
            if ((string) $link['author'] === '') {
                $link['author'] = (string) $metadata['author'];
            }
            if ((string) $link['thumbnail'] === '') {
                $link['thumbnail'] = (string) $metadata['thumbnail'];
            }
            if ((string) $link['icon'] === '') {
                $link['icon'] = (string) $metadata['icon'];
            }
            $count++;
        }
        unset($link);
    });

    return $count;
}

/**
 * Lista os links salvos (opcionalmente filtrados por categoria), do mais
 * recente para o mais antigo. Cada item traz "provider" (youtube|site),
 * "video_id", "author" (canal), "type" (video|site), "brand" (chave do ícone
 * de marca, veja link_brand_svg()) e "kind" (tipo de conteúdo do rótulo do
 * cartão, veja link_kind_key()), além dos dados de exibição. O "title" já vem
 * limpo por link_display_title().
 *
 * @return array<int, array<string, mixed>>
 */
function list_links(?int $categoryId = null): array
{
    $data  = store_read();
    $names = category_names($data['categories']);
    $list  = [];

    foreach ($data['links'] as $link) {
        if ($categoryId !== null && !in_array($categoryId, $link['categories'], true)) {
            continue;
        }

        $categories = [];
        foreach ($link['categories'] as $linkedId) {
            if (isset($names[$linkedId])) {
                $categories[] = ['id' => $linkedId, 'name' => $names[$linkedId]];
            }
        }
        sort_by_name($categories);

        // Links antigos (sem "provider"/"video_id") são classificados pela URL.
        $provider = (string) ($link['provider'] ?? '');
        if ($provider === '') {
            $provider = link_provider_from_url($link['url']);
        }
        $videoId = (string) ($link['video_id'] ?? '');
        if ($videoId === '') {
            $videoId = link_youtube_id($link['url']);
        }

        $list[] = [
            'id'            => $link['id'],
            'url'           => $link['url'],
            'title'         => link_excerpt_text(link_display_title($link), 300),
            'host'          => $link['host'],
            'thumbnail'     => $link['thumbnail'],
            'thumbnail_url' => link_asset_url($link['thumbnail']),
            'icon'          => $link['icon'],
            'icon_url'      => link_asset_url($link['icon']),
            'provider'      => $provider,
            'video_id'      => $videoId,
            'author'        => (string) ($link['author'] ?? ''),
            'type'          => $videoId !== '' ? 'video' : 'site',
            'brand'         => link_brand_key(['provider' => $provider, 'host' => $link['host'], 'url' => $link['url']]),
            'kind'          => link_kind_key([
                'provider' => $provider,
                'host'     => $link['host'],
                'url'      => $link['url'],
                'video_id' => $videoId,
            ]),
            'created_at'    => $link['created_at'],
            'categories'    => $categories,
        ];
    }

    usort($list, static function (array $a, array $b): int {
        return [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']];
    });

    return $list;
}

function find_link(int $id): ?array
{
    foreach (store_read()['links'] as $link) {
        if ($link['id'] === $id) {
            return $link;
        }
    }

    return null;
}

/**
 * Procura um link já salvo pela URL normalizada (evita duplicatas).
 */
function find_link_by_url(string $url): ?array
{
    $normalized = normalize_link_url($url);
    if ($normalized === null) {
        return null;
    }

    foreach (store_read()['links'] as $link) {
        if (normalize_link_url($link['url']) === $normalized) {
            return $link;
        }
    }

    return null;
}

/**
 * Registra um link salvo e devolve o ID gerado. Categorias inexistentes são
 * ignoradas. "provider", "video_id" e "author" são opcionais (links de sites
 * ficam com os três vazios; vídeos do YouTube guardam o ID e o canal).
 *
 * @param array{url:string, title?:string, host?:string, thumbnail?:string, icon?:string, provider?:string, video_id?:string, author?:string, created_at?:string, categories?:array<int, int|string>} $fields
 */
function create_link(array $fields): int
{
    return (int) store_update(static function (array &$data) use ($fields): int {
        $valid       = array_column($data['categories'], 'id');
        $requested   = array_map('intval', (array) ($fields['categories'] ?? []));
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        $id = $data['next_link_id']++;

        $url = (string) ($fields['url'] ?? '');

        $data['links'][] = [
            'id'         => $id,
            'url'        => $url,
            'title'      => (string) ($fields['title'] ?? ''),
            'host'       => (string) ($fields['host'] ?? ''),
            'thumbnail'  => (string) ($fields['thumbnail'] ?? ''),
            'icon'       => (string) ($fields['icon'] ?? ''),
            'provider'   => (string) ($fields['provider'] ?? link_provider_from_url($url)),
            'video_id'   => (string) ($fields['video_id'] ?? link_youtube_id($url)),
            'author'     => (string) ($fields['author'] ?? ''),
            'created_at' => (string) ($fields['created_at'] ?? date('c')),
            'categories' => $categoryIds,
        ];

        return $id;
    });
}

/**
 * Substitui as categorias associadas a um link.
 *
 * @param array<int, int|string> $categoryIds
 */
function set_link_categories(int $linkId, array $categoryIds): void
{
    $requested = array_map('intval', $categoryIds);

    store_update(static function (array &$data) use ($linkId, $requested): void {
        $valid       = array_column($data['categories'], 'id');
        $categoryIds = array_values(array_unique(array_intersect($requested, $valid)));

        foreach ($data['links'] as &$link) {
            if ($link['id'] === $linkId) {
                $link['categories'] = $categoryIds;
                break;
            }
        }
        unset($link);
    });
}

/**
 * Exclui um link e as imagens (miniatura e ícone) guardadas localmente.
 */
function delete_link(int $id): bool
{
    $link = find_link($id);
    if ($link === null) {
        return false;
    }

    $deleted = (bool) store_update(static function (array &$data) use ($id): bool {
        $before = count($data['links']);

        $data['links'] = array_values(array_filter(
            $data['links'],
            static fn (array $link): bool => $link['id'] !== $id
        ));

        return count($data['links']) < $before;
    });

    if ($deleted) {
        link_remove_asset((string) $link['thumbnail']);
        link_remove_asset((string) $link['icon']);
    }

    return $deleted;
}

function count_links(?int $categoryId = null): int
{
    $data = store_read();

    if ($categoryId === null) {
        return count($data['links']);
    }

    $total = 0;
    foreach ($data['links'] as $link) {
        if (in_array($categoryId, $link['categories'], true)) {
            $total++;
        }
    }

    return $total;
}







