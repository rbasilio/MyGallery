# Minha Galeria

Galeria de imagens em PHP com armazenamento em JSON: envio por arrastar e soltar, categorias, visualização em grade (lado a lado) ou carrossel, lightbox, painel de administração, uma coleção de links salvos (com título, miniatura e ícone do site de origem) e uma biblioteca de prompts (textos prontos em caixas de texto com botão de copiar). Interface em tema azul escuro com detalhes em amarelo de Nápoles, disponível em português e inglês, sem dependências externas (nenhum framework, nenhum build step, nenhum banco de dados).

## Requisitos

- PHP 8.1 ou superior (testado em 8.4 e 8.6). Não é necessária nenhuma extensão de banco de dados; `fileinfo` e `mbstring` são opcionais (melhoram a detecção de MIME e o corte de textos acentuados) e `gd` não é usado.
- Permissão de escrita na pasta do projeto — as pastas `data/` (dados) e `uploads/` (arquivos) são criadas automaticamente no primeiro acesso.

## Dados

Os dados são **separados por usuário**: cada conta autorizada tem a sua própria galeria (categorias, imagens, links salvos e prompts), e a lista de contas fica em um arquivo global.

`data/gallery.json` — dados globais (contas autorizadas):

```json
{
    "version": 1,
    "next_email_id": 2,
    "authorized_emails": [{ "id": 1, "email": "jricardo.basilio@gmail.com", "created_at": "2026-12-22T11:20:31-03:00" }],
    "legacy_migrated": true,
    "legacy_owner": "jricardo.basilio@gmail.com",
    "next_category_id": 1,
    "next_image_id": 1,
    "next_link_id": 1,
    "next_prompt_id": 1,
    "categories": [],
    "images": [],
    "links": [],
    "prompts": []
}
```

`data/users/<sha1 do e-mail>.json` — dados de cada conta (um arquivo por usuário):

```json
{
    "version": 1,
    "email": "jricardo.basilio@gmail.com",
    "next_category_id": 2,
    "next_image_id": 2,
    "next_link_id": 2,
    "next_prompt_id": 2,
    "categories": [{ "id": 1, "name": "Viagens", "created_at": "2026-12-22T11:20:31-03:00" }],
    "images": [{ "id": 1, "filename": "7ffae8....png", "original_name": "foto.png", "mime": "image/png", "size": 1234, "width": 4, "height": 4, "created_at": "...", "categories": [1] }],
    "links": [{ "id": 1, "url": "https://www.youtube.com/watch?v=dQw4w9WgXcQ", "title": "Vídeo", "host": "youtube.com", "thumbnail": "3b7c....jpg", "icon": "", "provider": "youtube", "video_id": "dQw4w9WgXcQ", "author": "Canal", "created_at": "...", "categories": [1] }],
    "prompts": [{ "id": 1, "title": "Resumir artigo", "text": "Resuma o texto abaixo em até 5 tópicos...", "created_at": "...", "categories": [1] }]
}
```

- **Separação por usuário**: cada conta enxerga e altera apenas as suas próprias categorias, imagens, links salvos e prompts. As funções de dados (`store_read()`/`store_update()` em `inc/store.php`) operam sempre no arquivo do e-mail da sessão; a lista de contas usa o arquivo global (`store_global_read()`/`store_global_update()`). Os arquivos enviados continuam em `uploads/` (nomes aleatórios), compartilhados entre as contas; os registros (JSON) são de cada uma.
- **Migração do arquivo compartilhado**: versões antigas guardavam tudo no `data/gallery.json`. Na primeira execução após a atualização, categorias, imagens e links salvos desse arquivo são copiados para o arquivo da conta mais antiga (menor ID em `authorized_emails`, com IDs remapeados se preciso) e o arquivo global é limpo, ficando `"legacy_migrated": true` e `"legacy_owner"` com o e-mail dono. Se ainda não houver conta autorizada, o conteúdo é preservado e a migração é tentada de novo na execução seguinte.
- As leituras usam bloqueio compartilhado (`flock`) e as gravações usam bloqueio exclusivo com reescrita do arquivo, então duas requisições simultâneas não corrompem os dados.
- Em Apache, o arquivo `data/.htaccess` (criado automaticamente) bloqueia o download direto dos JSONs (inclusive de `data/users/`) pelo navegador. Ele só é lido quando o `AllowOverride` da pasta permite `.htaccess`: se o servidor usa `AllowOverride None` no `/var/www/` (padrão Debian/Ubuntu), bloqueie pela configuração do Apache — por exemplo em `/etc/apache2/conf-available/mygallery-data.conf`, habilitado com `a2enconf mygallery-data` e `systemctl reload apache2`:

  ```apache
  <Directory /var/www/html/myGallery/data>
      Require all denied
  </Directory>
  ```

  Em Nginx ou no servidor embutido do PHP, bloqueie `/data/` na configuração do servidor.
- Para fazer backup basta copiar `data/gallery.json`, a pasta `data/users/` e `uploads/`. Apagar os arquivos de `data/users/` zera a galeria daquelas contas; apagar `data/gallery.json` recria a lista de acessos inicial (`BOOTSTRAP_AUTHORIZED_EMAILS`).
- Categorias ficam embutidas em cada imagem, link e prompt como lista de IDs, então excluir uma categoria apenas remove esses IDs (as imagens, os links e os prompts continuam salvos). Imagens, links e prompts usam a mesma lista de categorias da conta conectada.
- Em `links`, `thumbnail` e `icon` guardam apenas o nome dos arquivos baixados para `uploads/links/` (a URL pública é montada com `LINK_ASSET_URL`); apagar o link remove esses arquivos. `provider` (`youtube` ou `site`), `video_id` e `author` (canal) são opcionais: links antigos ficam com os três vazios e são classificados pela URL ao serem lidos (`list_links()` em `inc/links.php`).
- Em `prompts`, `title` é opcional (vazio = o cartão mostra o início do texto, por `prompt_excerpt()` em `inc/prompts.php`) e `text` guarda o texto completo, limitado a `MAX_PROMPT_TEXT_CHARS` caracteres.
- `authorized_emails` guarda as contas Google que podem entrar. Em arquivos antigos (sem essa chave) a lista é semeada com `BOOTSTRAP_AUTHORIZED_EMAILS` (`inc/config.php`) na primeira leitura; depois disso ela é gerenciada pela tela **Acessos** (`emails.php`). Uma lista vazia é respeitada (ninguém entra). Remover uma conta só tira o acesso: o arquivo `data/users/<sha1>.json` dela continua em `data/users/` (voltar a autorizar o mesmo e-mail recupera a galeria).
- **Migração da versão SQLite**: se você tem um `data/gallery.sqlite` antigo, rode `php tools/migrate-sqlite-to-json.php [--email=conta@exemplo.com]` (requer `pdo_sqlite` só nessa hora). O script importa categorias e imagens para a conta informada em `--email=` ou, sem ele, para a conta mais antiga cadastrada, preserva `uploads/`, é idempotente e renomeia o arquivo antigo para `gallery.sqlite.migrated`.

## Como executar

```powershell
php -S 127.0.0.1:8000 -t c:\PROJETOS\MyGallery
```

Depois abra <http://127.0.0.1:8000/index.php>. Num servidor Apache/Nginx basta apontar o document root para a pasta do projeto.

## Idiomas (PT/EN)

A interface fala português (`pt`, padrão) e inglês (`en`). O seletor **PT / EN** fica na topbar
(à direita dos atalhos) e na tela de login; a escolha é gravada em `$_SESSION['lang']` e sobrevive
a login e logout (sem escolha salva, vale o primeiro idioma suportado em `Accept-Language`,
caindo em `DEFAULT_LANG`).

- A troca usa `?lang=pt|en`: `lang_handle_switch()` (chamada em `inc/bootstrap.php` antes de
  qualquer saída) salva a preferência e redireciona para a mesma URL sem o parâmetro,
  preservando os demais parâmetros (por exemplo `index.php?category=2&lang=en` volta para
  `index.php?category=2`).
- Os textos ficam em `inc/lang/pt.php` e `inc/lang/en.php` (mesmas chaves e mesmos marcadores
  `:nome`). `t('chave', ['nome' => 'valor'])` resolve o texto, com queda para o idioma padrão e,
  depois, para a própria chave.
- As chaves `js.*` são entregues ao navegador por `i18n_script_tag()` em `window.MG_I18N` (sem o
  prefixo), e `assets/js/app.js` as usa pela função `t()` — por isso o `<script>` é impresso antes
  do `app.js` no rodapé.
- Datas e números seguem o idioma: `d/m/Y` e vírgula decimal em português, `m/d/Y` e ponto
  decimal em inglês (`format_date()`, `format_day()` e `format_bytes()` em `inc/helpers.php`).
- Para acrescentar um idioma, inclua o código em `APP_LANGS` (`inc/config.php`) e crie
  `inc/lang/{código}.php` com o mesmo conjunto de chaves.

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

**Sessão lembrada por 5 acessos**: depois do login pelo Google, a conta continua valendo nos
próximos `LOGIN_REMEMBER_ACCESSES` acessos (5, em `inc/config.php`) sem passar pelo Google de novo.
O cookie `gallery_remember` guarda o e-mail e quantos acessos ainda restam, assinado com
HMAC-SHA256 pela chave de `data/.remember.key` (criada na primeira utilização, na pasta `data/`
bloqueada pelo `.htaccess`). Cada sessão nova do navegador (fechar e reabrir, por exemplo) consome
um acesso; navegar entre páginas da mesma sessão não gasta nada. Quando os acessos terminam, o
cookie expira (`LOGIN_REMEMBER_DAYS`, 30 dias), é adulterado ou a conta sai da lista
`authorized_emails`, o cookie é descartado e o login com Google volta a ser exigido — o botão
**Sair** também descarta os acessos lembrados (`auth_remember_restore()` em `inc/auth.php`,
chamada em `inc/bootstrap.php`).

### Primeiro acesso

`inc/config.php` define `BOOTSTRAP_AUTHORIZED_EMAILS = ['jricardo.basilio@gmail.com']` — é a única
conta autorizada quando o `gallery.json` ainda não tem a lista. Os demais acessos são cadastrados
na tela **Acessos** (`emails.php`): incluir, alterar e excluir e-mails (não é possível alterar nem
excluir o e-mail da própria conta). Se a conta logada for removida da lista, a sessão é encerrada
no próximo acesso.

Cada conta autorizada tem a sua própria galeria (categorias, imagens, links salvos e prompts
separados em `data/users/`). A galeria que existia antes da separação por usuário fica com a conta
mais antiga (menor ID em `authorized_emails`).

## Ícone na tela inicial (atalho)

Na tela de login há a caixa **"Ícone na tela inicial"**. Marcada, ela guarda o pedido
(`localStorage`, chave `gallery.install`) enquanto o visitante escolhe a conta no Google e, na
primeira página depois do login, abre o diálogo `#install-dialog` (`inc/layout.php`) perguntando
se o atalho da galeria pode ser instalado; o pedido é descartado ao fechar o diálogo (botão
**Agora não**, Esc ou clique fora), ao instalar ou quando a caixa aparece desmarcada na tela de
login. Quem coordena isso é `initInstallCheckbox()` / `initInstallPrompt()`
(`assets/js/app.js`).

A galeria é um PWA mínimo: `manifest.json` (nome, `start_url: "./index.php"`, `scope: "./"`,
`display: "standalone"` e ícones em `assets/icons/`) mais `sw.js`, um service worker **sem
cache** (o ouvinte de `fetch` não intercepta nada) exigido pelo Chrome/Edge para oferecer a
instalação. As tags do `<head>` (manifest, `apple-touch-icon` e `apple-mobile-web-app-*`) vêm de
`pwa_head_tags()` (`inc/helpers.php`), usadas em `inc/layout.php` e em `login.php`.

| Plataforma | Como o atalho é criado |
| ---------- | ---------------------- |
| Android (Chrome, Edge) | Botão **Instalar** do diálogo → convite nativo (`beforeinstallprompt`) |
| Windows (Chrome, Edge) | Igual ao Android: o botão instala o app (atalho na área de trabalho/menu Iniciar) |
| Linux (Chrome, Chromium, Edge) | Igual ao Android: o botão instala o app (atalho no menu de aplicativos) |
| iOS (Safari) | O iOS não tem convite de instalação: o diálogo mostra a instrução **Compartilhar → Adicionar à Tela de Início** |

Quando o navegador não oferece o convite nativo (iOS, Firefox, ou quando os critérios de
instalação não são atendidos), o diálogo troca o botão **Instalar** pela instrução manual do
sistema (`install.tip_ios`, `install.tip_android` e `install.tip_desktop` em `inc/lang/`). Se a
galeria já estiver aberta como aplicativo instalado (`display-mode: standalone`), o convite não
aparece. O service worker e o manifest só valem em HTTPS (ou em `localhost`).

## Funcionalidades

- **Envio (`index.php` + `upload.php`, painel no fim da página principal)**: arrastar e soltar em qualquer ponto da página ou clicar na área de envio; fila com miniaturas e remoção individual; barra de progresso via XHR; limite configurável de 10 MB por arquivo e 30 arquivos por lote; aceita JPG, PNG, GIF, WEBP e AVIF (validação por MIME real no servidor).
- **Ajuda contextual ("?")**: cada título de funcionalidade (Galeria, Envio, Links salvos, Prompts, Acessos, Gerenciar e Login) tem um ícone "?" ao lado; a explicação que antes aparecia em texto abaixo do título fica em um balão flutuante, mostrado ao passar o mouse ou ao focar o ícone pelo teclado. O clique/toque fixa o balão (útil em telas sem mouse) e ele fecha ao clicar fora ou pressionar Esc; `initHelpTips()` também reposiciona o balão para não sair da janela em telas estreitas. O ícone e o balão são gerados por `help_tip()` (`inc/helpers.php`), com o rótulo acessível `common.help` ("Ajuda"/"Help") e o texto vindo das mesmas chaves `.intro` de antes.
- **Menu (topbar)**: "Galeria", "Links", "Prompts", menu suspenso "Categorias" com todas as categorias e a contagem de imagens de cada uma (a categoria filtrada fica destacada; há também a opção "Todas"), "Gerenciar", "Acessos" e o seletor de idioma **PT / EN**; no canto direito, o e-mail da conta conectada e o botão "Sair". O menu suspenso funciona sem JavaScript (`<details>`) e fecha ao clicar fora, ao pressionar Esc ou ao abrir outro menu. Em telas de até 720 px o menu fica recolhido atrás de um botão quadrado com três barras (estilo Bootstrap) à direita da marca: `initNavToggle()` (`assets/js/app.js`) abre e fecha `.nav-collapse` alternando `aria-expanded` e a classe `is-nav-open` na topbar, com o menu em coluna logo abaixo da barra (o painel de categorias deixa de flutuar e rola dentro do próprio menu) e o botão vira um "X" quando aberto; ele fecha ao clicar fora e ao pressionar Esc. No desktop o wrapper `.nav-collapse` usa `display: contents` e o layout continua o mesmo; sem JavaScript o `<html>` não recebe a classe `has-js` e o CSS mantém o menu aberto (o botão não aparece).
- **Links salvos (`links.php`)**: cole uma URL (o `https://` é opcional) e o servidor busca os dados do destino: para vídeos do YouTube (`watch?v=`, `youtu.be/`, `/shorts/`, `/embed/`, `/live/`, subdomínios `m.` e `music.`) usa o oEmbed público (título, canal e miniatura oficial, com a miniatura padrão do `i.ytimg.com` como reserva) e guarda a URL canônica `watch?v=ID` (o mesmo vídeo por endereços diferentes conta como duplicata); para os demais sites — inclusive canais e playlists do YouTube, cujas páginas só entregam as meta tags com o cookie de consentimento (`LINK_YOUTUBE_COOKIE`) e depois de quase 900 KB de HTML (`MAX_LINK_YOUTUBE_HTML_BYTES`) — lê a página de origem: título, descrição, miniatura (`og:image`, `twitter:image`) e ícone (`apple-touch-icon`/`icon` declarados, `/apple-touch-icon.png`, `/favicon.ico`, DuckDuckGo e, por último, o serviço de favicons do Google), baixando as imagens para `uploads/links/`. O título é escolhido por `link_title_from_meta()`: vale o primeiro com conteúdo entre `og:title`, `twitter:title`, `<title>` e `og:site_name` e, quando nenhum serve (vazio ou só o nome do serviço/host — `link_title_is_generic()`), um trecho da descrição (`og:description`, `twitter:description`, `description`), com até 300 caracteres cortados em fim de palavra e `…` (`link_excerpt_text()`). No Instagram, `link_instagram_title()` fica com a legenda do post publicada nas meta tags (`Nome no Instagram: "legenda"`) e, quando o post não tem texto, com o perfil e o @usuario (`Nome (@usuario) • Reel do Instagram`). Acima do cartão, um rótulo pequeno em maiúsculas indica o tipo de conteúdo (`link_kind_key()`: Vídeo no YouTube, Canal no YouTube, Playlist no YouTube, Post/Reel/Story/Perfil no Instagram ou Site). O cartão mostra miniatura, ícone, host (ou canal, nos vídeos), título, data e categorias; links diretos para imagens usam a própria imagem como miniatura; vídeos do YouTube ganham um selo de reprodução sobre a miniatura. Os ícones do YouTube e do Instagram são SVGs de marca embutidos (`link_brand_svg()`), garantindo ícone nítido mesmo sem favicon; os demais sites usam o favicon baixado e, na falta dele, a inicial do host. Quando o site bloqueia robôs ou exige login, o link é salvo mesmo assim com o host no lugar do título e sem miniaturas (aviso em flash). Títulos do Instagram gravados por versões anteriores (`Nome no Instagram: "legenda"`, `Nome no Instagram`) aparecem já limpos na hora de exibir, por `link_display_title()`. Links antigos que ficaram só com o nome do serviço no título (ex.: `Instagram`) são relidos uma única vez ao abrir a lista: `link_refresh_generic_titles()` busca de novo a página de origem, grava o título encontrado (e o canal, a miniatura e o ícone que faltavam) e marca o link em `title_checked`, para não repetir a requisição — no máximo `LINK_TITLE_REFRESH_LIMIT` links por carregamento. A lista aparece no topo da página, antes do painel "Adicionar novo link" (alcançado pelo botão "Novo link" na barra de filtros, que rola até o fim da página), com filtro por categoria e cartões compactos (grade de até cinco colunas na largura máxima do layout); quando há vídeos do YouTube e links de sites na mesma lista, ela é separada nas seções "Vídeos do YouTube" e "Sites e páginas" (com contagem), e com um só tipo fica em uma grade única. Há troca de categoria por cartão (ícone de lápis), exclusão por cartão (ícone de X vermelho, com confirmação e removendo também os arquivos locais) e criação rápida de categoria por AJAX. Por segurança (SSRF), apenas `http`/`https` são aceitos e endereços da rede local (localhost, faixas privadas/reservadas e redirecionamentos para elas) são bloqueados; o HTML é lido até `MAX_LINK_HTML_BYTES` e cada imagem baixada até `MAX_LINK_ASSET_BYTES`, sempre validando o tipo real (SVG é rejeitado).
- **Prompts (`prompts.php`)**: biblioteca de textos prontos separada por usuário e por categoria (as mesmas categorias da galeria). Cada prompt aparece em um cartão com o texto em uma caixa de texto somente leitura (`<textarea readonly>`) e o botão **Copiar** (`initPromptCopy()` em `assets/js/app.js`, que usa `navigator.clipboard` e cai no comando `copy` do navegador quando a API não está disponível); o cartão mostra o título (opcional — sem título, exibe o início do texto), as categorias, a data e a contagem de caracteres. O formulário "Novo prompt" aceita título, texto (até `MAX_PROMPT_TEXT_CHARS` caracteres) e categorias, com criação rápida de categoria por AJAX (`upload.php`, `initPromptForm()`); cada cartão tem "Editar" (abre um `<details>` com título, texto e categorias) e excluir com confirmação — tudo com POST + PRG e token CSRF. O filtro por categoria usa `?category=ID` e os chips mostram a contagem de prompts de cada categoria.
- **Login (`login.php`)**: página de entrada com o botão "Entrar com Google" (OAuth 2.0 em `auth-google.php`), a caixa **"Ícone na tela inicial"** (marcada, pergunta depois do login se o atalho da galeria pode ser instalado — veja "Ícone na tela inicial (atalho)"), mensagens de erro em flash e, quando as credenciais não estão configuradas, as instruções e a URL de redirecionamento a cadastrar no Google Cloud.
- **Acessos (`emails.php`)**: CRUD dos e-mails autorizados (incluir, alterar, excluir), com POST + PRG, token CSRF e confirmação (`data-confirm`); o e-mail da própria conta não pode ser alterado nem removido. Cada conta autorizada tem a sua própria galeria: categorias, imagens, links salvos e prompts são separados por usuário (arquivo próprio em `data/users/`).
- **Categorias**: seleção múltipla no lote, criação rápida durante o envio, nos links e nos prompts (AJAX) e gerenciamento completo em `admin.php` (criar, renomear, excluir — excluir categoria mantém as imagens, os links e os prompts). A mesma lista de categorias da conta conectada é usada por imagens, links e prompts; a tela "Gerenciar" mostra a contagem de imagens, de links e de prompts em cada categoria.
- **Galeria**: aparece no topo da página principal, antes do painel de envio; filtros por categoria, alternância entre grade e carrossel (preferência salva em `localStorage` na chave `gallery.view`) e o botão **"Enviar imagens"**, que fica na própria barra da galeria e leva ao painel de envio (`#upload-panel`); carrossel com autoplay, pontos de navegação e teclado (← →), lightbox com legenda (nome, dimensões, tamanho e categorias) e troca de categoria da imagem exibida (select + "Trocar categoria", que volta para a mesma página/filtro).
- **Administração (`admin.php`)**: atribuir categorias por imagem, abrir o original, excluir imagem (remove o arquivo e o registro) — todas as ações usam POST + PRG, token CSRF e confirmação (`data-confirm`).
- **Segurança**: escape de saída com `e()`, CSRF em todas as ações, nomes de arquivo gerados aleatoriamente, validação de MIME e de tipo real de imagem; login obrigatório em todas as páginas, cookie de sessão `HttpOnly`/`SameSite=Lax` (e `Secure` sob HTTPS), `state` no fluxo OAuth, `session_regenerate_id()` ao entrar e ao sair e validação do parâmetro `next` (só aceita destinos locais).

## Estrutura

```
admin.php              painel de administração (categorias e imagens)
index.php              galeria + formulário de envio
links.php              links salvos (colar URL, miniatura/ícone, categorias)
prompts.php            prompts (textos prontos em caixas de texto, por categoria)
upload.php             endpoints JSON (upload e criação rápida de categoria)
login.php              página de entrada ("Entrar com Google")
auth-google.php        fluxo OAuth 2.0 do Google (início e retorno)
logout.php             encerra a sessão (POST + CSRF)
emails.php             tela "Acessos" (CRUD dos e-mails autorizados)
manifest.json          manifest do PWA (nome, ícones, start_url, display standalone)
sw.js                  service worker mínimo (sem cache), exigido para instalar o atalho
tools/migrate-sqlite-to-json.php  importa um data/gallery.sqlite antigo para JSON
inc/config.php         constantes (limites, MIME aceitos, timezone, caminhos, idiomas, lista inicial de acessos)
inc/i18n.php           detecção/gravação do idioma, t(), ?lang= e seletor PT/EN
inc/lang/pt.php        textos da interface em português (idioma padrão)
inc/lang/en.php        textos da interface em inglês
inc/store.php          persistência em JSON (leitura/gravação com flock e IDs)
inc/helpers.php        funções de escape, sessão, CSRF, flash e acesso a dados
inc/links.php          links salvos (busca de título/miniatura/ícone, download e persistência)
inc/prompts.php        prompts (normalização do texto/título e persistência)
inc/access.php         contas autorizadas (listar, validar, criar, alterar, excluir)
inc/auth.php           autenticação Google (OAuth 2.0), sessão e require_login()
inc/bootstrap.php      inicialização comum (config, store, helpers, acesso, auth, sessão)
inc/layout.php         cabeçalho/rodapé comuns (inclui o bloco da conta conectada)
inc/google-oauth.local.example.php  modelo das credenciais do Google
inc/google-oauth.local.php          credenciais reais (ignorado pelo Git)
assets/css/style.css   estilos (tema azul escuro com detalhes em amarelo de Nápoles)
assets/js/app.js       fila de envio, drag & drop, filtros, carrossel, lightbox, copiar prompts
assets/icons/          ícones do aplicativo (192, 512, 512 maskable e apple-touch-icon 180)
data/gallery.json      dados globais (e-mails autorizados) — criado automaticamente
data/users/            dados de cada conta (<sha1 do e-mail>.json): categorias, imagens, links salvos e prompts
data/.htaccess         bloqueia o acesso direto aos dados em Apache (vale para data/users/ também)
uploads/               imagens enviadas (criado automaticamente)
uploads/links/         miniaturas e ícones dos links salvos (criado automaticamente)
```

O `<link>` de `assets/css/style.css` e o `<script>` de `assets/js/app.js` usam
`asset_url()` (`inc/helpers.php`), que acrescenta `?v=<data de modificação do arquivo>` na URL.
Assim o navegador baixa a versão nova a cada alteração, sem precisar limpar o cache à mão.

## Configuração

Todos os ajustes ficam em `inc/config.php`:

| Constante              | Valor atual                     | Descrição                                    |
| ---------------------- | ------------------------------- | -------------------------------------------- |
| `MAX_UPLOAD_BYTES`     | `10 * 1024 * 1024`              | Tamanho máximo por arquivo (10 MB)           |
| `MAX_FILES_PER_UPLOAD` | `30`                            | Máximo de arquivos por lote                  |
| `ALLOWED_MIME`         | jpeg, png, gif, webp, avif      | Tipos aceitos e extensão usada ao salvar     |
| `MAX_LINK_HTML_BYTES`  | `400 * 1024`                    | Limite de HTML lido ao buscar dados de um link |
| `MAX_LINK_YOUTUBE_HTML_BYTES` | `1536 * 1024`            | Limite de HTML nas páginas do YouTube (as meta tags vêm depois dos scripts) |
| `MAX_LINK_ASSET_BYTES` | `3 * 1024 * 1024`               | Limite de cada miniatura/ícone baixado       |
| `LINK_FETCH_TIMEOUT`   | `12`                            | Tempo máximo (s) de cada requisição remota   |
| `LINK_YOUTUBE_COOKIE`  | `CONSENT=YES+…`                 | Cookie de consentimento enviado ao YouTube   |
| `LINK_TITLE_REFRESH_LIMIT` | `2`                         | Links antigos com título genérico relidos por carregamento |
| `LINK_ASSET_DIR` / `LINK_ASSET_URL` | `uploads/links/`   | Pasta e URL das imagens dos links salvos     |
| `MAX_PROMPT_TITLE_CHARS` | `80`                          | Limite do título de um prompt (opcional)     |
| `MAX_PROMPT_TEXT_CHARS` | `20000`                         | Limite do texto de um prompt                 |
| `TIMEZONE`             | `America/Sao_Paulo`             | Fuso usado nas datas exibidas                |
| `APP_LANGS`            | `pt`, `en`                      | Idiomas da interface e rótulo do seletor     |
| `DEFAULT_LANG`         | `pt`                            | Idioma de reserva (sem escolha/`Accept-Language`) |
| `STORE_FILE`           | `data/gallery.json`             | Arquivo global (e-mails autorizados)         |
| `STORE_USERS_DIR`      | `data/users`                    | Pasta com o JSON de cada conta (um por usuário) |
| `LOGIN_PAGE`           | `login.php`                     | Página de login usada nos redirecionamentos  |
| `BOOTSTRAP_AUTHORIZED_EMAILS` | `jricardo.basilio@gmail.com` | Contas autorizadas quando o JSON é criado |

Os limites do `php.ini` (`upload_max_filesize` e `post_max_size`) precisam ser compatíveis com o total do lote — o `upload.php` avisa quando o lote excede o `post_max_size`.
