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
