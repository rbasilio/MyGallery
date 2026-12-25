<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/access.php';
require_once __DIR__ . '/auth.php';

date_default_timezone_set(TIMEZONE);
ensure_storage();
start_session();

/* Sessão lembrada: reconhece a conta do cookie de acessos quando o navegador
   abre uma sessão nova (ver auth_remember_restore() em inc/auth.php). */
auth_remember_restore();

/* "?lang=pt|en" troca o idioma da interface e redireciona para a mesma URL. */
lang_handle_switch();
