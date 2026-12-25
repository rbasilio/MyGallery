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
 *   4. login_user()              → abre a sessão e grava o cookie de sessão
 *                                  lembrada (gallery_remember), que reconhece a
 *                                  conta nos próximos LOGIN_REMEMBER_ACCESSES
 *                                  acessos sem repetir o login com o Google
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
 * Abre a sessão autenticada (troca o ID da sessão para evitar fixação) e passa
 * a lembrar a conta pelos próximos LOGIN_REMEMBER_ACCESSES acessos.
 *
 * @param array{email:string, name?:string} $profile
 */
function login_user(array $profile): void
{
    $email = normalize_email((string) ($profile['email'] ?? ''));
    $name  = (string) ($profile['name'] ?? '');

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    // Token CSRF novo para a sessão autenticada.
    unset($_SESSION['csrf'], $_SESSION['google_oauth']);

    $_SESSION['user'] = [
        'email'     => $email,
        'name'      => $name,
        'logged_at' => date('c'),
    ];

    auth_remember_start($email, $name);
}

/**
 * Encerra a sessão autenticada mantendo a sessão viva para mensagens flash.
 * Também descarta os acessos lembrados: sair exige novo login com o Google.
 */
function logout_user(): void
{
    unset($_SESSION['user'], $_SESSION['csrf'], $_SESSION['google_oauth']);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    auth_remember_forget();
}

/* --------------------------------------------------------------------------
 * Sessão lembrada entre acessos
 *
 * Depois do login validado pelo Google, a conta fica guardada em um cookie
 * assinado (HMAC-SHA256) junto com a quantidade de acessos ainda permitidos.
 * Cada sessão nova do navegador (sem sessão PHP autenticada) consome um
 * acesso sem repetir o OAuth; quando os acessos acabam, quando o cookie
 * expira, é adulterado ou a conta deixa de estar autorizada, o login com
 * Google volta a ser exigido.
 * ----------------------------------------------------------------------- */

const REMEMBER_COOKIE = 'gallery_remember';

/**
 * Chave que assina o cookie de sessão lembrada. Fica em data/.remember.key
 * (pasta bloqueada pelo .htaccess de data/) e é criada na primeira utilização,
 * então cada instalação tem a sua própria chave.
 */
function auth_remember_key(): string
{
    static $key = null;

    if ($key !== null) {
        return $key;
    }

    $file  = DATA_DIR . DIRECTORY_SEPARATOR . '.remember.key';
    $saved = is_file($file) ? trim((string) @file_get_contents($file)) : '';

    if (strlen($saved) === 64 && ctype_xdigit($saved)) {
        $key = $saved;

        return $key;
    }

    $key = bin2hex(random_bytes(32));
    @file_put_contents($file, $key . PHP_EOL);
    @chmod($file, 0600);

    return $key;
}

/**
 * Monta o valor do cookie: conteúdo em base64url + assinatura HMAC em hex.
 */
function auth_remember_encode(string $email, string $name, int $remaining): string
{
    $payload = json_encode([
        'e' => normalize_email($email),
        'n' => $name,
        'r' => max(1, $remaining),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $body = rtrim(strtr(base64_encode((string) $payload), '+/', '-_'), '=');

    return $body . '.' . hash_hmac('sha256', $body, auth_remember_key());
}

/**
 * Confere a assinatura e devolve o conteúdo do cookie, ou null quando ele é
 * inválido (adulterado, cortado, de outra instalação ou sem acessos restantes).
 *
 * @return array{email:string, name:string, remaining:int}|null
 */
function auth_remember_read(?string $value): ?array
{
    $value = is_string($value) ? trim($value) : '';

    if ($value === '' || substr_count($value, '.') !== 1) {
        return null;
    }

    [$body, $signature] = explode('.', $value, 2);

    if ($body === '' || $signature === '') {
        return null;
    }
    if (!hash_equals(hash_hmac('sha256', $body, auth_remember_key()), $signature)) {
        return null;
    }

    $padded = $body . str_repeat('=', (4 - strlen($body) % 4) % 4);
    $json   = base64_decode(strtr($padded, '-_', '+/'), true);
    $data   = $json !== false ? json_decode($json, true) : null;

    if (!is_array($data) || empty($data['e'])) {
        return null;
    }

    $remaining = (int) ($data['r'] ?? 0);
    if ($remaining < 1) {
        return null;
    }

    return [
        'email'     => normalize_email((string) $data['e']),
        'name'      => (string) ($data['n'] ?? ''),
        'remaining' => $remaining,
    ];
}

/**
 * Grava (ou renova) o cookie de sessão lembrada com os acessos restantes.
 */
function auth_remember_write(string $email, string $name, int $remaining): void
{
    if (headers_sent()) {
        return;
    }

    setcookie(REMEMBER_COOKIE, auth_remember_encode($email, $name, $remaining), [
        'expires'  => time() + LOGIN_REMEMBER_DAYS * 86400,
        'path'     => app_cookie_path(),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => request_is_https(),
    ]);
}

/**
 * Apaga o cookie de sessão lembrada no navegador.
 */
function auth_remember_forget(): void
{
    if (headers_sent()) {
        return;
    }

    setcookie(REMEMBER_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => app_cookie_path(),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => request_is_https(),
    ]);
}

/**
 * Começa a lembrar a conta: LOGIN_REMEMBER_ACCESSES acessos disponíveis.
 */
function auth_remember_start(string $email, string $name): void
{
    auth_remember_write($email, $name, LOGIN_REMEMBER_ACCESSES);
}

/**
 * Reconhece a conta guardada no cookie quando o navegador abre uma sessão nova
 * (sem sessão PHP autenticada), consumindo um dos acessos lembrados. Chamada
 * em inc/bootstrap.php depois de start_session().
 */
function auth_remember_restore(): void
{
    // Sessão já autenticada: navegar entre páginas não gasta acesso.
    if (current_user() !== null) {
        return;
    }

    $value = $_COOKIE[REMEMBER_COOKIE] ?? null;
    if (!is_string($value) || $value === '') {
        return;
    }

    $remember = auth_remember_read($value);

    // Cookie inválido ou conta removida da lista de autorizados: descarta e
    // deixa o login com Google ser exigido.
    if ($remember === null || !email_is_authorized($remember['email'])) {
        auth_remember_forget();

        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    unset($_SESSION['csrf'], $_SESSION['google_oauth']);

    $_SESSION['user'] = [
        'email'     => $remember['email'],
        'name'      => $remember['name'],
        'logged_at' => date('c'),
    ];

    // Este acesso foi permitido; os próximos dependem do que sobrar.
    $remaining = $remember['remaining'] - 1;
    if ($remaining > 0) {
        auth_remember_write($remember['email'], $remember['name'], $remaining);
    } else {
        auth_remember_forget();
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
            json_response(['ok' => false, 'error' => t('flash.login_required')], 401);
        }

        $next = safe_next_url((string) ($_SERVER['REQUEST_URI'] ?? ''), '');
        redirect(LOGIN_PAGE . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
    }

    // Se a conta foi removida da lista de autorizados, encerra a sessão.
    if (!email_is_authorized($user['email'])) {
        logout_user();

        if ($json) {
            json_response(['ok' => false, 'error' => t('flash.account_revoked_json')], 401);
        }

        flash('error', t('flash.account_revoked', ['email' => $user['email']]));
        redirect(LOGIN_PAGE);
    }
}
