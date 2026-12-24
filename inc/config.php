<?php
declare(strict_types=1);

/**
 * Configurações gerais da aplicação.
 */

define('APP_NAME', 'Minha Galeria');
define('TIMEZONE', 'America/Sao_Paulo');

define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
define('STORE_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'gallery.json');

/** Tamanho máximo por arquivo (bytes). */
define('MAX_UPLOAD_BYTES', 10 * 1024 * 1024); // 10 MB

/** Quantidade máxima de arquivos enviados em um único lote. */
define('MAX_FILES_PER_UPLOAD', 30);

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

/** Página pública de login (usada nos redirecionamentos de acesso). */
const LOGIN_PAGE = 'login.php';

/**
 * Contas autorizadas criadas automaticamente quando o arquivo de dados ainda
 * não possui a lista de e-mails (primeira execução ou gallery.json removido).
 * Depois disso, a lista é gerenciada pela tela "Acessos" (emails.php).
 */
const BOOTSTRAP_AUTHORIZED_EMAILS = [
    'jricardo.lbasilio@gmail.com',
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
