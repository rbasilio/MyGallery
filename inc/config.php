<?php
declare(strict_types=1);

/**
 * Configurações gerais da aplicação.
 */

define('APP_NAME', 'Minha Galeria');
define('TIMEZONE', 'America/Sao_Paulo');

/**
 * Idiomas da interface (código => nome exibido no seletor).
 * Os textos ficam em inc/lang/{código}.php; os demais ajustes em inc/i18n.php.
 */
const APP_LANGS = [
    'pt' => 'Português',
    'en' => 'English',
];
const DEFAULT_LANG = 'pt';

define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
define('STORE_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'gallery.json');

/**
 * Dados por usuário: cada conta autorizada tem o seu próprio arquivo
 * (data/users/<sha1 do e-mail>.json) com categorias, imagens e links salvos.
 */
const STORE_USERS_DIRNAME = 'users';
define('STORE_USERS_DIR', DATA_DIR . DIRECTORY_SEPARATOR . STORE_USERS_DIRNAME);

/** Tamanho máximo por arquivo (bytes). */
define('MAX_UPLOAD_BYTES', 10 * 1024 * 1024); // 10 MB

/** Quantidade máxima de arquivos enviados em um único lote. */
define('MAX_FILES_PER_UPLOAD', 30);

/*
 * Links salvos (links.php): ao colar uma URL, o servidor lê o HTML da página
 * (até MAX_LINK_HTML_BYTES) e baixa a miniatura e o ícone do site (até
 * MAX_LINK_ASSET_BYTES cada) para a pasta "uploads/links/".
 */
const LINK_ASSET_DIRNAME   = 'links';
const MAX_LINK_HTML_BYTES  = 400 * 1024; // 400 KB de HTML
const MAX_LINK_ASSET_BYTES = 3 * 1024 * 1024; // 3 MB por imagem
const LINK_FETCH_TIMEOUT   = 12; // segundos por requisição remota

/*
 * Consentimento de cookies do YouTube: sem ele as páginas do serviço (canais,
 * playlists) devolvem a tela "Antes de você continuar", sem título nem
 * miniatura. Enviado apenas nas requisições para hosts do YouTube.
 */
const LINK_YOUTUBE_COOKIE = 'CONSENT=YES+cb.20210328-17-p0.en+FX+000; SOCS=CAISEwgDEgk0ODE3Nzk3MjQaAmVuIAEaBgiA_LyaBg';

/*
 * Páginas do YouTube (canal, playlist) só trazem título, descrição e
 * miniatura depois de quase 900 KB de scripts no <head>; por isso o limite de
 * HTML é maior nesses hosts.
 */
const MAX_LINK_YOUTUBE_HTML_BYTES = 1536 * 1024; // 1,5 MB de HTML

/*
 * Links antigos cujo título guardado é só o nome do serviço ("Instagram") ou o
 * host têm o título buscado de novo no site de origem, uma única vez (veja
 * link_refresh_generic_titles()). Para a lista não ficar lenta quando há muitos
 * pendentes, no máximo LINK_TITLE_REFRESH_LIMIT links são revistos por
 * carregamento da página.
 */
const LINK_TITLE_REFRESH_LIMIT = 2;

/*
 * Prompts (prompts.php): textos prontos guardados por usuário e classificados
 * nas mesmas categorias da galeria. Cada prompt tem um título curto opcional e
 * o texto completo, exibido em uma caixa de texto com botão "Copiar"; os
 * limites abaixo evitam registros gigantes no arquivo JSON.
 */
const MAX_PROMPT_TITLE_CHARS = 80;
const MAX_PROMPT_TEXT_CHARS  = 20000;

/** Tipos MIME aceitos => extensão usada ao salvar. */
const ALLOWED_MIME = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'image/avif' => 'avif',
];

/** URL relativa (a partir da raiz do site) para os arquivos enviados. */
const UPLOAD_URL = 'uploads/';

/** Pasta e URL das miniaturas/ícones dos links salvos. */
define('LINK_ASSET_DIR', UPLOAD_DIR . DIRECTORY_SEPARATOR . LINK_ASSET_DIRNAME);
const LINK_ASSET_URL = UPLOAD_URL . LINK_ASSET_DIRNAME . '/';

/** Página pública de login (usada nos redirecionamentos de acesso). */
const LOGIN_PAGE = 'login.php';

/**
 * Sessão lembrada entre acessos: depois de entrar pelo Google, a conta fica
 * válida nos próximos LOGIN_REMEMBER_ACCESSES acessos (cada nova sessão do
 * navegador conta um acesso) sem precisar repetir o login. O cookie que
 * guarda essa lembrança expira em LOGIN_REMEMBER_DAYS dias.
 */
const LOGIN_REMEMBER_ACCESSES = 5;
const LOGIN_REMEMBER_DAYS     = 30;

/**
 * Contas autorizadas criadas automaticamente quando o arquivo de dados ainda
 * não possui a lista de e-mails (primeira execução ou gallery.json removido).
 * Depois disso, a lista é gerenciada pela tela "Acessos" (emails.php).
 */
const BOOTSTRAP_AUTHORIZED_EMAILS = [
    'jricardo.basilio@gmail.com',
];

/**
 * Credenciais do login com o Google (OAuth 2.0).
 *
 * Defina as constantes GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET e (opcional)
 * GOOGLE_REDIRECT_URI em "inc/google-oauth.local.php" — arquivo que não vai
 * para o Git — ou nas variáveis de ambiente MYGALLERY_GOOGLE_CLIENT_ID,
 * MYGALLERY_GOOGLE_CLIENT_SECRET e MYGALLERY_GOOGLE_REDIRECT_URI.
 * Veja o modelo em "inc/google-oauth.local.example.php".
 */
$oauthLocal = __DIR__ . '/google-oauth.local.php';
if (is_file($oauthLocal)) {
    require $oauthLocal;
}
unset($oauthLocal);

foreach ([
    'GOOGLE_CLIENT_ID'     => 'MYGALLERY_GOOGLE_CLIENT_ID',
    'GOOGLE_CLIENT_SECRET' => 'MYGALLERY_GOOGLE_CLIENT_SECRET',
    'GOOGLE_REDIRECT_URI'  => 'MYGALLERY_GOOGLE_REDIRECT_URI',
] as $constant => $envName) {
    if (!defined($constant)) {
        $envValue = getenv($envName);
        define($constant, is_string($envValue) ? trim($envValue) : '');
    }
}
unset($constant, $envName, $envValue);
