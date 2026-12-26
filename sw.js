/* ==========================================================================
   Minha Galeria — service worker mínimo
   --------------------------------------------------------------------------
   Existe só para permitir a instalação do atalho na tela inicial: o Chrome e
   o Edge (Android, Windows e Linux) exigem um service worker com um ouvinte
   de "fetch" para oferecer o convite de instalação (beforeinstallprompt).

   Nada é guardado em cache: o ouvinte de "fetch" não intercepta as
   requisições, então todas as páginas continuam vindo da rede, como sempre.
   Registrado por initInstallPrompt() em assets/js/app.js.
   ========================================================================== */
'use strict';

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function () {
    /* Sem respondWith(): o navegador segue o caminho normal da rede. */
});
