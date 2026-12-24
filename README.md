# Minha Galeria

Galeria de imagens em PHP com armazenamento em JSON: envio por arrastar e soltar, categorias, visualização em grade (lado a lado) ou carrossel, lightbox e painel de administração. Interface em tema azul escuro com detalhes em amarelo de Nápoles, sem dependências externas (nenhum framework, nenhum build step, nenhum banco de dados).

## Requisitos

- PHP 8.1 ou superior (testado em 8.4 e 8.6). Não é necessária nenhuma extensão de banco de dados; `fileinfo` e `mbstring` são opcionais (melhoram a detecção de MIME e o corte de textos acentuados) e `gd` não é usado.
- Permissão de escrita na pasta do projeto — as pastas `data/` (dados) e `uploads/` (arquivos) são criadas automaticamente no primeiro acesso.

## Dados

Categorias e imagens ficam em um único arquivo `data/gallery.json`, com esta estrutura:

```json
{
    "version": 1,
    "next_category_id": 2,
    "next_image_id": 2,
    "next_email_id": 2,
    "categories": [{ "id": 1, "name": "Viagens", "created_at": "2026-12-22T11:20:31-03:00" }],
    "images": [{ "id": 1, "filename": "7ffae8....png", "original_name": "foto.png", "mime": "image/png", "size": 1234, "width": 4, "height": 4, "created_at": "...", "categories": [1] }],
    "authorized_emails": [{ "id": 1, "email": "jricardo.lbasilio@gmail.com", "created_at": "2026-12-22T11:20:31-03:00" }]
}
```

- As leituras usam bloqueio compartilhado (`flock`) e as gravações usam bloqueio exclusivo com reescrita do arquivo, então duas requisições simultâneas não corrompem os dados.
- Em Apache, o arquivo `data/.htaccess` (criado automaticamente) bloqueia o download direto do JSON pelo navegador. Ele só é lido quando o `AllowOverride` da pasta permite `.htaccess`: se o servidor usa `AllowOverride None` no `/var/www/` (padrão Debian/Ubuntu), bloqueie pela configuração do Apache — por exemplo em `/etc/apache2/conf-available/mygallery-data.conf`, habilitado com `a2enconf mygallery-data` e `systemctl reload apache2`:

  ```apache
  <Directory /var/www/html/myGallery/data>
      Require all denied
  </Directory>
  ```

  Em Nginx ou no servidor embutido do PHP, bloqueie `/data/` na configuração do servidor.
- Para fazer backup basta copiar `data/gallery.json` (e a pasta `uploads/`). Apagar o JSON zera a galeria.
- Categorias ficam embutidas em cada imagem como lista de IDs, então excluir uma categoria apenas remove esses IDs das imagens.
- `authorized_emails` guarda as contas Google que podem entrar. Em arquivos antigos (sem essa chave) a lista é semeada com `BOOTSTRAP_AUTHORIZED_EMAILS` (`inc/config.php`) na primeira leitura; depois disso ela é gerenciada pela tela **Acessos** (`emails.php`). Uma lista vazia é respeitada (ninguém entra).
- **Migração da versão SQLite**: se você tem um `data/gallery.sqlite` antigo, rode `php tools/migrate-sqlite-to-json.php` (requer `pdo_sqlite` só nessa hora). O script importa categorias e imagens, preserva `uploads/`, é idempotente e renomeia o arquivo antigo para `gallery.sqlite.migrated`.

## Como executar

```powershell
php -S 127.0.0.1:8000 -t c:\PROJETOS\MyGallery
```

Depois abra <http://127.0.0.1:8000/index.php>. Num servidor Apache/Nginx basta apontar o document root para a pasta do projeto.

## Login com Google (OAuth 2.0)

A galeria é privada: todas as páginas exigem uma sessão autenticada (`require_login()`), e o
`upload.php` responde `401` em JSON quando não há login. Só entram contas Google cujo e-mail
esteja na lista `authorized_emails`.

1. No [Google Cloud Console](https://console.cloud.google.com/apis/credentials) crie um cliente
   OAuth 2.0 do tipo **Aplicativo da Web**.
2. Em **URIs de redirecionamento autorizados**, cadastre a URL exibida na tela de login
   (`login.php`), por exemplo:
   - produção: `https://base.pro.br/myGallery/auth-google.php`
   - local: `http://127.0.0.1:8000/auth-google.php`
3. Copie `inc/google-oauth.local.example.php` para `inc/google-oauth.local.php` (arquivo
   ignorado pelo Git) e preencha `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`
   (`GOOGLE_REDIRECT_URI` é opcional — quando vazio, a URL é montada a partir da requisição).
   Alternativa sem arquivo: variáveis de ambiente `MYGALLERY_GOOGLE_CLIENT_ID`,
   `MYGALLERY_GOOGLE_CLIENT_SECRET` e `MYGALLERY_GOOGLE_REDIRECT_URI`.

Enquanto as credenciais não estiverem preenchidas, a tela de login mostra as instruções de
configuração e a URL de redirecionamento a cadastrar — ninguém consegue entrar.

Fluxo (`auth-google.php`): `?start=1` gera um `state` aleatório guardado na sessão e redireciona
para o Google; no retorno (`?code=...&state=...`) o `state` é conferido, o código é trocado por
um token em `oauth2.googleapis.com/token`, o perfil é lido em
`openidconnect.googleapis.com/v1/userinfo` (exigindo `email_verified`) e o e-mail é comparado com
`authorized_emails`. Só então a sessão é autenticada (`session_regenerate_id(true)`). Quem sai
usa o botão **Sair** da topbar (`logout.php`, POST + CSRF).

### Primeiro acesso

`inc/config.php` define `BOOTSTRAP_AUTHORIZED_EMAILS = ['jricardo.lbasilio@gmail.com']` — é a única
conta autorizada quando o `gallery.json` ainda não tem a lista. Os demais acessos são cadastrados
na tela **Acessos** (`emails.php`): incluir, alterar e excluir e-mails (não é possível alterar nem
excluir o e-mail da própria conta). Se a conta logada for removida da lista, a sessão é encerrada
no próximo acesso.

## Funcionalidades

- **Envio (`index.php` + `upload.php`, painel no fim da página principal)**: arrastar e soltar em qualquer ponto da página ou clicar na área de envio; fila com miniaturas e remoção individual; barra de progresso via XHR; limite configurável de 10 MB por arquivo e 30 arquivos por lote; aceita JPG, PNG, GIF, WEBP e AVIF (validação por MIME real no servidor).
- **Menu (topbar)**: "Galeria", menu suspenso "Categorias" com todas as categorias e a contagem de imagens de cada uma (a categoria filtrada fica destacada; há também a opção "Todas"), "Gerenciar", "Acessos" e o atalho "Enviar imagens", que leva direto ao painel de envio da página principal (`index.php#upload-panel`); no canto direito, o e-mail da conta conectada e o botão "Sair". O menu suspenso funciona sem JavaScript (`<details>`) e fecha ao clicar fora, ao pressionar Esc ou ao abrir outro menu.
- **Login (`login.php`)**: página de entrada com o botão "Entrar com Google" (OAuth 2.0 em `auth-google.php`), mensagens de erro em flash e, quando as credenciais não estão configuradas, as instruções e a URL de redirecionamento a cadastrar no Google Cloud.
- **Acessos (`emails.php`)**: CRUD dos e-mails autorizados (incluir, alterar, excluir), com POST + PRG, token CSRF e confirmação (`data-confirm`); o e-mail da própria conta não pode ser alterado nem removido.
- **Categorias**: seleção múltipla no lote, criação rápida durante o envio (AJAX) e gerenciamento completo em `admin.php` (criar, renomear, excluir — excluir categoria mantém as imagens).
- **Galeria**: aparece no topo da página principal, antes do painel de envio; filtros por categoria, alternância entre grade e carrossel (preferência salva em `localStorage` na chave `gallery.view`), carrossel com autoplay, pontos de navegação e teclado (← →), lightbox com legenda (nome, dimensões, tamanho e categorias) e troca de categoria da imagem exibida (select + "Trocar categoria", que volta para a mesma página/filtro).
- **Administração (`admin.php`)**: atribuir categorias por imagem, abrir o original, excluir imagem (remove o arquivo e o registro) — todas as ações usam POST + PRG, token CSRF e confirmação (`data-confirm`).
- **Segurança**: escape de saída com `e()`, CSRF em todas as ações, nomes de arquivo gerados aleatoriamente, validação de MIME e de tipo real de imagem; login obrigatório em todas as páginas, cookie de sessão `HttpOnly`/`SameSite=Lax` (e `Secure` sob HTTPS), `state` no fluxo OAuth, `session_regenerate_id()` ao entrar e ao sair e validação do parâmetro `next` (só aceita destinos locais).

## Estrutura

```
admin.php              painel de administração (categorias e imagens)
index.php              galeria + formulário de envio
upload.php             endpoints JSON (upload e criação rápida de categoria)
login.php              página de entrada ("Entrar com Google")
auth-google.php        fluxo OAuth 2.0 do Google (início e retorno)
logout.php             encerra a sessão (POST + CSRF)
emails.php             tela "Acessos" (CRUD dos e-mails autorizados)
tools/migrate-sqlite-to-json.php  importa um data/gallery.sqlite antigo para JSON
inc/config.php         constantes (limites, MIME aceitos, timezone, caminhos, lista inicial de acessos)
inc/store.php          persistência em JSON (leitura/gravação com flock e IDs)
inc/helpers.php        funções de escape, sessão, CSRF, flash e acesso a dados
inc/access.php         contas autorizadas (listar, validar, criar, alterar, excluir)
inc/auth.php           autenticação Google (OAuth 2.0), sessão e require_login()
inc/bootstrap.php      inicialização comum (config, store, helpers, acesso, auth, sessão)
inc/layout.php         cabeçalho/rodapé comuns (inclui o bloco da conta conectada)
inc/google-oauth.local.example.php  modelo das credenciais do Google
inc/google-oauth.local.php          credenciais reais (ignorado pelo Git)
assets/css/style.css   estilos (tema azul escuro com detalhes em amarelo de Nápoles)
assets/js/app.js       fila de envio, drag & drop, filtros, carrossel, lightbox
data/gallery.json      dados (categorias, imagens e e-mails autorizados) — criado automaticamente
data/.htaccess         bloqueia o acesso direto aos dados em Apache
uploads/               imagens enviadas (criado automaticamente)
```

## Configuração

Todos os ajustes ficam em `inc/config.php`:

| Constante              | Valor atual                     | Descrição                                    |
| ---------------------- | ------------------------------- | -------------------------------------------- |
| `MAX_UPLOAD_BYTES`     | `10 * 1024 * 1024`              | Tamanho máximo por arquivo (10 MB)           |
| `MAX_FILES_PER_UPLOAD` | `30`                            | Máximo de arquivos por lote                  |
| `ALLOWED_MIME`         | jpeg, png, gif, webp, avif      | Tipos aceitos e extensão usada ao salvar     |
| `TIMEZONE`             | `America/Sao_Paulo`             | Fuso usado nas datas exibidas                |
| `STORE_FILE`           | `data/gallery.json`             | Arquivo onde os dados são gravados           |
| `LOGIN_PAGE`           | `login.php`                     | Página de login usada nos redirecionamentos  |
| `BOOTSTRAP_AUTHORIZED_EMAILS` | `jricardo.lbasilio@gmail.com` | Contas autorizadas quando o JSON é criado |

Os limites do `php.ini` (`upload_max_filesize` e `post_max_size`) precisam ser compatíveis com o total do lote — o `upload.php` avisa quando o lote excede o `post_max_size`.
