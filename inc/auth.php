<?php
declare(strict_types=1);

/**
 * Autenticação com conta Google (OAuth 2.0 — Authorization Code) e controle da
 * sessão do usuário.
 *
 * Fluxo:
 *   1. login.php                 → botão "Entrar com Google" (auth-google.php?start=1)
 *   2. auth-google.php?start=1   → guarda o state na sessão e redireciona ao Google
 *   3. auth-google.php?code=...  → troca o código por um token, lê o perfil
 *                                  (e-mail verificado) e confere se o e-mail está
 *                                  na lista de contas autorizadas (authorized_emails)
 *
 * Sem dependências externas: usa cURL (ou streams, como alternativa) e as
 * extensões openssl/json que já acompanham o PHP.
 */

const GOOGLE_AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
const GOOGLE_TOKEN_URL    = 'https://oauth2.googleapis.com/token';
const GOOGLE_USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

/**
 * O login com Google só funciona com as credenciais configuradas.
 */
function auth_configured(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}

/**
 * URL de retorno do OAuth (precisa ser idêntica à cadastrada no Google Cloud).
 * Se GOOGLE_REDIRECT_URI estiver vazia, é montada a partir da requisição atual.
 */
function google_redirect_uri(): string
{
    if (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '') {
        return GOOGLE_REDIRECT_URI;
    }

    $scheme = request_is_https() ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir    = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $dir    = rtrim($dir, '/');

    return $scheme . '://' . $host . $dir . '/auth-google.php';
}

/**
 * URL da tela de consentimento do Google.
 */
function google_auth_url(string $state): string
{
    return GOOGLE_AUTH_URL . '?' . http_build_query([
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => google_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
        'access_type'   => 'online',
    ], '', '&', PHP_QUERY_RFC3986);
}

/**
 * Requisição HTTP simples aos endpoints do Google (cURL ou streams).
 *
 * @param array<int, string>         $headers
 * @param array<string, string>|null $form
 * @return array{status:int, body:string, error:?string}
 */
function google_http_request(string $url, string $method = 'GET', array $headers = [], ?array $form = null): array
{
    $body = $form !== null ? http_build_query($form, '', '&', PHP_QUERY_RFC3986) : null;

    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CUSTOMREQUEST  => $method,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $response = curl_exec($handle);
        $status   = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error    = $response === false ? (curl_error($handle) ?: 'falha na requisição') : null;
        curl_close($handle);

        return [
            'status' => $status,
            'body'   => is_string($response) ? $response : '',
            'error'  => $error,
        ];
    }

    $context = stream_context_create([
        'http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers),
            'content'       => $body ?? '',
            'timeout'       => 20,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents($url, false, $context);
    $status   = 0;

    foreach ((array) ($http_response_header ?? []) as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $matches) === 1) {
            $status = (int) $matches[1];
        }
    }

    return [
        'status' => $status,
        'body'   => is_string($response) ? $response : '',
        'error'  => $response === false ? 'falha na requisição' : null,
    ];
}

/**
 * Troca o código de autorização por um token de acesso.
 *
 * @return array<string, mixed>|null
 */
function google_exchange_code(string $code): ?array
{
    $response = google_http_request(
        GOOGLE_TOKEN_URL,
        'POST',
        [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
        [
            'code'          => $code,
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => google_redirect_uri(),
            'grant_type'    => 'authorization_code',
        ]
    );

    if ($response['error'] !== null || $response['status'] !== 200) {
        return null;
    }

    $data = json_decode($response['body'], true);

    return is_array($data) && isset($data['access_token']) ? $data : null;
}

/**
 * Perfil da conta Google (e-mail, nome, e-mail verificado).
 *
 * @return array<string, mixed>|null
 */
function google_userinfo(string $accessToken): ?array
{
    $response = google_http_request(GOOGLE_USERINFO_URL, 'GET', [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json',
    ]);

    if ($response['error'] !== null || $response['status'] !== 200) {
        return null;
    }

    $data = json_decode($response['body'], true);

    return is_array($data) && isset($data['email']) ? $data : null;
}

/**
 * Usuário logado (ou null quando ninguém está autenticado).
 *
 * @return array{email:string, name:string, logged_at:string}|null
 */
function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;

    if (!is_array($user) || empty($user['email'])) {
        return null;
    }

    return [
        'email'     => (string) $user['email'],
        'name'      => (string) ($user['name'] ?? ''),
        'logged_at' => (string) ($user['logged_at'] ?? ''),
    ];
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/**
 * Abre a sessão autenticada (troca o ID da sessão para evitar fixação).
 *
 * @param array{email:string, name?:string} $profile
 */
function login_user(array $profile): void
{
    $email = normalize_email((string) ($profile['email'] ?? ''));

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    // Token CSRF novo para a sessão autenticada.
    unset($_SESSION['csrf'], $_SESSION['google_oauth']);

    $_SESSION['user'] = [
        'email'     => $email,
        'name'      => (string) ($profile['name'] ?? ''),
        'logged_at' => date('c'),
    ];
}

/**
 * Encerra a sessão autenticada mantendo a sessão viva para mensagens flash.
 */
function logout_user(): void
{
    unset($_SESSION['user'], $_SESSION['csrf'], $_SESSION['google_oauth']);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Valida o parâmetro "next" (URL local para onde voltar depois do login).
 */
function safe_next_url(?string $value, string $fallback = 'index.php'): string
{
    $value = is_string($value) ? trim($value) : '';

    if ($value === '' || strlen($value) > 2000) {
        return $fallback;
    }
    if (preg_match('#[\x00-\x1f\\\\]#', $value) === 1) {
        return $fallback;
    }
    if ($value[0] !== '/' && preg_match('#^[a-z0-9_\-]+\.php(?:[?\#].*)?$#i', $value) !== 1) {
        return $fallback;
    }
    if (str_starts_with($value, '//')) {
        return $fallback;
    }

    // Bloqueia "esquema:" e diretórios relativos no caminho (antes da query).
    $path = explode('?', $value, 2)[0];
    if (str_contains($path, ':') || str_contains($path, '..')) {
        return $fallback;
    }

    return $value;
}

/**
 * Garante que existe um usuário logado e ainda autorizado. Caso contrário,
 * redireciona para o login (páginas HTML) ou responde 401 em JSON (endpoints).
 */
function require_login(bool $json = false): void
{
    $user = current_user();

    if ($user === null) {
        if ($json) {
            json_response(['ok' => false, 'error' => 'Faça login para continuar.'], 401);
        }

        $next = safe_next_url((string) ($_SERVER['REQUEST_URI'] ?? ''), '');
        redirect(LOGIN_PAGE . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
    }

    // Se a conta foi removida da lista de autorizados, encerra a sessão.
    if (!email_is_authorized($user['email'])) {
        logout_user();

        if ($json) {
            json_response(['ok' => false, 'error' => 'Sua conta não está mais autorizada a acessar a galeria.'], 401);
        }

        flash('error', 'A conta ' . $user['email'] . ' não está mais autorizada a acessar a galeria.');
        redirect(LOGIN_PAGE);
    }
}
