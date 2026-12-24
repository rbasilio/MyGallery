<?php
declare(strict_types=1);

/**
 * Internacionalização da interface (português e inglês).
 *
 * - O idioma escolhido fica em $_SESSION['lang'] e sobrevive a login/logout.
 * - Sem escolha salva, usa o primeiro idioma suportado de "Accept-Language";
 *   se nenhum for suportado, usa DEFAULT_LANG (inc/config.php).
 * - A troca é feita por links com "?lang=pt|en": lang_handle_switch() (chamada
 *   no bootstrap) salva a preferência e redireciona para a mesma URL sem o
 *   parâmetro (padrão PRG).
 * - Os textos ficam em inc/lang/{pt,en}.php. As chaves "js.*" são enviadas ao
 *   navegador (window.MG_I18N) para uso em assets/js/app.js.
 */

/**
 * Nome da aplicação exibido na interface (traduzido; APP_NAME como reserva).
 */
function app_name(): string
{
    $name = t('app.name');

    return $name === 'app.name' ? APP_NAME : $name;
}

/**
 * Idiomas suportados (código => nome exibido no seletor).
 *
 * @return array<string, string>
 */
function supported_langs(): array
{
    return APP_LANGS;
}

function lang_is_supported(string $lang): bool
{
    return isset(APP_LANGS[$lang]);
}

/**
 * Primeiro idioma suportado citado pelo navegador em Accept-Language.
 */
function detect_lang(): string
{
    $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if ($header === '') {
        return DEFAULT_LANG;
    }

    foreach (explode(',', $header) as $part) {
        $code = strtolower(substr(trim($part), 0, 2));
        if ($code !== '' && lang_is_supported($code)) {
            return $code;
        }
    }

    return DEFAULT_LANG;
}

/**
 * Idioma ativo na requisição (escolha da sessão ou preferência do navegador).
 */
function current_lang(): string
{
    $stored = $_SESSION['lang'] ?? null;
    if (is_string($stored) && lang_is_supported($stored)) {
        return $stored;
    }

    return detect_lang();
}

function set_lang(string $lang): void
{
    $lang = strtolower(trim($lang));
    if (lang_is_supported($lang)) {
        $_SESSION['lang'] = $lang;
    }
}

/**
 * Atributo lang do elemento <html>.
 */
function lang_attr(): string
{
    return current_lang() === 'en' ? 'en' : 'pt-BR';
}

/**
 * Dicionário do idioma informado (ou do idioma atual), com cache em memória.
 *
 * @return array<string, string>
 */
function translations(?string $lang = null): array
{
    static $cache = [];

    $lang = $lang ?? current_lang();
    if (!lang_is_supported($lang)) {
        $lang = DEFAULT_LANG;
    }

    if (!isset($cache[$lang])) {
        $file = __DIR__ . '/lang/' . $lang . '.php';
        $data = is_file($file) ? require $file : [];
        $cache[$lang] = is_array($data) ? $data : [];
    }

    return $cache[$lang];
}

/**
 * Texto traduzido para o idioma atual. Chaves ausentes caem no idioma padrão
 * e, em último caso, na própria chave. Parâmetros usam o formato ":nome".
 *
 * @param array<string, string|int> $params
 */
function t(string $key, array $params = []): string
{
    $text = translations()[$key] ?? null;
    if (!is_string($text) || $text === '') {
        $fallback = translations(DEFAULT_LANG)[$key] ?? null;
        $text = is_string($fallback) && $fallback !== '' ? $fallback : $key;
    }

    if ($params !== []) {
        $replace = [];
        foreach ($params as $name => $value) {
            $replace[':' . $name] = (string) $value;
        }
        $text = strtr($text, $replace);
    }

    return $text;
}

/**
 * Caminho da requisição atual (sem a query string).
 */
function lang_request_path(): string
{
    $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = (string) parse_url($uri, PHP_URL_PATH);

    if ($path === '') {
        $path = (string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    }

    return $path;
}

/**
 * URL da página atual com o parâmetro "lang" apontando para o idioma pedido
 * (os demais parâmetros, como "category" e "next", são preservados).
 */
function lang_switch_url(string $lang): string
{
    $lang = lang_is_supported($lang) ? $lang : current_lang();

    $query = $_GET;
    unset($query['lang']);
    $query['lang'] = $lang;

    return lang_request_path() . '?' . http_build_query($query);
}

/**
 * Processa "?lang=xx" (GET): salva a preferência na sessão e redireciona para
 * a mesma página sem o parâmetro (padrão PRG).
 */
function lang_handle_switch(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!isset($_GET['lang']) || !is_string($_GET['lang'])) {
        return;
    }

    $requested = strtolower(trim($_GET['lang']));
    if (!lang_is_supported($requested)) {
        return;
    }

    set_lang($requested);

    $query = $_GET;
    unset($query['lang']);
    $qs = http_build_query($query);

    redirect(lang_request_path() . ($qs !== '' ? '?' . $qs : ''));
}

/**
 * Traduções usadas pelo JavaScript (chaves "js.*", sem o prefixo).
 *
 * @return array<string, string>
 */
function js_translations(): array
{
    $all = array_merge(translations(DEFAULT_LANG), translations());
    $out = [];

    foreach ($all as $key => $value) {
        if (strncmp($key, 'js.', 3) === 0) {
            $out[substr($key, 3)] = (string) $value;
        }
    }

    return $out;
}

/**
 * Tag <script> que entrega os textos ao app.js (window.MG_I18N).
 */
function i18n_script_tag(): string
{
    $payload = ['lang' => current_lang()] + js_translations();
    $flags   = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    return '<script>window.MG_I18N = ' . json_encode($payload, $flags) . ';</script>';
}

/**
 * Seletor de idioma (links PT/EN) usado na topbar e na tela de login.
 */
function render_lang_switch(string $class = ''): void
{
    $current = current_lang();
    ?>
    <div class="lang-switch<?= $class !== '' ? ' ' . e($class) : '' ?>" role="group" aria-label="<?= e(t('lang.label')) ?>">
        <?php foreach (supported_langs() as $code => $label): ?>
            <?php
            $key  = 'lang.' . $code;
            $name = t($key);
            if ($name === $key) {
                $name = (string) $label;
            }
            ?>
            <a class="lang-link<?= $current === $code ? ' is-active' : '' ?>"
               href="<?= e(lang_switch_url((string) $code)) ?>"
               hreflang="<?= e((string) $code) ?>"
               lang="<?= e((string) $code) ?>"
               title="<?= e($name) ?>"<?= $current === $code ? ' aria-current="true"' : '' ?>><?= e(strtoupper((string) $code)) ?></a>
        <?php endforeach; ?>
    </div>
    <?php
}