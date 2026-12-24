<?php
declare(strict_types=1);

/**
 * Modelo das credenciais do login com Google (OAuth 2.0).
 *
 * Copie este arquivo para "inc/google-oauth.local.php" e preencha com os dados
 * do cliente OAuth criado em Google Cloud Console → APIs e serviços →
 * Credenciais (tipo "Aplicativo da Web").
 *
 * O arquivo "inc/google-oauth.local.php" está no .gitignore e não é
 * versionado; ele é lido automaticamente por inc/config.php.
 *
 * Alternativa sem arquivo: variáveis de ambiente
 *   MYGALLERY_GOOGLE_CLIENT_ID
 *   MYGALLERY_GOOGLE_CLIENT_SECRET
 *   MYGALLERY_GOOGLE_REDIRECT_URI
 *
 * URL de redirecionamento autorizada a cadastrar no Google Cloud:
 *   https://SEU_DOMINIO/auth-google.php
 * (ou http://127.0.0.1:8000/auth-google.php para testes locais)
 */

define('GOOGLE_CLIENT_ID', 'SEU_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'SEU_CLIENT_SECRET');

// Recomendado em produção: informe a URL exata cadastrada no Google Cloud.
// Vazio = monta a URL a partir da requisição atual (use HTTPS no servidor).
define('GOOGLE_REDIRECT_URI', '');
