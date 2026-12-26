/* ==========================================================================
   Minha Galeria — interações do cliente
   ========================================================================== */
(function () {
    'use strict';

    var html = document.documentElement;
    var doc = document;

    /* ------------------------------ Utilidades -------------------------- */

    /* Textos traduzidos vindos do PHP (window.MG_I18N, gerado por inc/i18n.php). */
    var I18N = window.MG_I18N || {};

    /**
     * Texto traduzido. Parâmetros usam o formato ":nome", igual ao t() do PHP.
     * @param {string} key
     * @param {Object} [params]
     * @returns {string}
     */
    function t(key, params) {
        var text = typeof I18N[key] === 'string' ? I18N[key] : key;
        if (params) {
            Object.keys(params).forEach(function (name) {
                text = text.split(':' + name).join(String(params[name]));
            });
        }
        return text;
    }

    function isEnglish() {
        return I18N.lang === 'en';
    }

    function formatBytes(bytes) {
        var units = ['B', 'KB', 'MB', 'GB'];
        var index = 0;
        var value = Number(bytes) || 0;
        while (value >= 1024 && index < units.length - 1) {
            value /= 1024;
            index++;
        }
        var decimal = isEnglish() ? '.' : ',';
        return (index === 0 ? String(Math.round(value)) : value.toFixed(1).replace('.', decimal)) + ' ' + units[index];
    }

    function storageGet(key, fallback) {
        try {
            return window.localStorage.getItem(key) || fallback;
        } catch (e) {
            return fallback;
        }
    }

    function storageSet(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (e) { /* ignora navegadores sem storage */ }
    }

    /* ------------------------------ Toasts ------------------------------ */

    function showToast(message, type, timeout) {
        var container = doc.getElementById('toasts');
        if (!container) {
            return;
        }

        var toast = doc.createElement('div');
        toast.className = 'toast toast-' + (type || 'info');

        var text = doc.createElement('span');
        text.textContent = message;

        var close = doc.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', t('close'));
        close.textContent = '✕';
        close.addEventListener('click', function () {
            toast.remove();
        });

        toast.appendChild(text);
        toast.appendChild(close);
        container.appendChild(toast);

        var delay = typeof timeout === 'number' ? timeout : 5000;
        if (delay > 0) {
            window.setTimeout(function () {
                toast.remove();
            }, delay);
        }
    }

    function initToasts() {
        var container = doc.getElementById('toasts');
        if (!container) {
            return;
        }

        Array.prototype.forEach.call(container.querySelectorAll('.toast'), function (toast) {
            var close = toast.querySelector('.toast-close');
            if (close) {
                close.addEventListener('click', function () {
                    toast.remove();
                });
            }
            window.setTimeout(function () {
                toast.remove();
            }, 6000);
        });

        var pending = null;
        try {
            pending = window.sessionStorage.getItem('gallery.flash');
            if (pending) {
                window.sessionStorage.removeItem('gallery.flash');
            }
        } catch (e) {
            pending = null;
        }

        if (pending) {
            try {
                var data = JSON.parse(pending);
                showToast(data.message, data.type, 6000);
            } catch (e) { /* ignora flash inválido */ }
        }
    }

    /* ------------------------------ Confirmação ------------------------- */

    function initConfirmForms() {
        Array.prototype.forEach.call(doc.querySelectorAll('form[data-confirm]'), function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.getAttribute('data-confirm'))) {
                    event.preventDefault();
                }
            });
        });
    }

    /* ------------------------------ Modo de exibição -------------------- */

    function currentView() {
        return html.getAttribute('data-view') === 'carousel' ? 'carousel' : 'grid';
    }

    function applyView(view) {
        var target = view === 'carousel' ? 'carousel' : 'grid';
        html.setAttribute('data-view', target);
        storageSet('gallery.view', target);

        var event;
        try {
            event = new CustomEvent('gallery:viewchange', { detail: { view: target } });
        } catch (e) {
            event = doc.createEvent('Event');
            event.initEvent('gallery:viewchange', false, false);
        }
        doc.dispatchEvent(event);
    }

    function initViewToggle() {
        var buttons = doc.querySelectorAll('[data-view-btn]');
        Array.prototype.forEach.call(buttons, function (button) {
            button.addEventListener('click', function () {
                applyView(button.getAttribute('data-view-btn'));
            });
        });
    }

    /* ------------------------------ Lightbox ---------------------------- */

    function initLightbox() {
        var lightbox = doc.getElementById('lightbox');
        var image = doc.getElementById('lb-image');
        var caption = doc.getElementById('lb-caption');
        var slides = doc.querySelectorAll('#track .slide');
        var categoryForm = doc.getElementById('lb-category-form');
        var categorySelect = doc.getElementById('lb-category-select');
        var categoryImageId = doc.getElementById('lb-image-id');
        var categoryNote = doc.getElementById('lb-category-note');

        if (!lightbox || !image || !slides.length) {
            return;
        }

        var index = 0;

        /* Mantém o formulário de categoria alinhado com a imagem exibida. */
        function syncCategoryForm(slide) {
            if (!slide || !categoryForm) {
                return;
            }

            var ids = (slide.getAttribute('data-category-ids') || '').split(',').filter(function (id) {
                return id !== '';
            });

            if (categoryImageId) {
                categoryImageId.value = slide.getAttribute('data-id') || '';
            }
            if (categorySelect) {
                categorySelect.value = ids.length ? ids[0] : '';
            }
            if (categoryNote) {
                if (ids.length === 0) {
                    categoryNote.textContent = t('image_no_category');
                    categoryNote.hidden = false;
                } else if (ids.length > 1) {
                    categoryNote.textContent = t('image_multi_categories', { n: ids.length });
                    categoryNote.hidden = false;
                } else {
                    categoryNote.textContent = '';
                    categoryNote.hidden = true;
                }
            }
        }

        function render() {
            var slide = slides[index];
            if (!slide) {
                return;
            }
            resetImageState(image);
            image.src = slide.getAttribute('data-src') || '';
            image.alt = slide.getAttribute('data-title') || '';

            var parts = [
                slide.getAttribute('data-title'),
                slide.getAttribute('data-meta'),
                slide.getAttribute('data-categories')
            ].filter(function (part) {
                return part && part.replace(/\s+/g, '') !== '';
            });

            caption.textContent = parts.join(' · ');
            syncCategoryForm(slide);
        }

        function open(position) {
            index = position;
            render();
            lightbox.hidden = false;
            doc.body.style.overflow = 'hidden';
        }

        function close() {
            lightbox.hidden = true;
            image.src = '';
            doc.body.style.overflow = '';
        }

        function step(delta) {
            index = (index + delta + slides.length) % slides.length;
            render();
        }

        Array.prototype.forEach.call(slides, function (slide, position) {
            var trigger = slide.querySelector('.slide-media');
            if (trigger) {
                trigger.addEventListener('click', function () {
                    open(position);
                });
            }
        });

        doc.getElementById('lb-close').addEventListener('click', close);
        doc.getElementById('lb-prev').addEventListener('click', function () {
            step(-1);
        });
        doc.getElementById('lb-next').addEventListener('click', function () {
            step(1);
        });

        lightbox.addEventListener('click', function (event) {
            if (event.target === lightbox) {
                close();
            }
        });

        doc.addEventListener('keydown', function (event) {
            if (lightbox.hidden) {
                return;
            }
            if (event.key === 'Escape') {
                close();
            } else if (event.key === 'ArrowLeft') {
                step(-1);
            } else if (event.key === 'ArrowRight') {
                step(1);
            }
        });
    }

    /* ------------------------------ Carrossel --------------------------- */

    function initCarousel() {
        var track = doc.getElementById('track');
        var dotsWrap = doc.getElementById('carousel-dots');

        if (!track || !dotsWrap) {
            return;
        }

        var slides = Array.prototype.slice.call(track.querySelectorAll('.slide'));
        if (!slides.length) {
            return;
        }

        var prevBtn = doc.getElementById('carousel-prev');
        var nextBtn = doc.getElementById('carousel-next');
        var playBtn = doc.getElementById('carousel-play');
        var lightbox = doc.getElementById('lightbox');

        var current = 0;
        var dots = [];
        var autoplayTimer = null;
        var hovering = false;
        var AUTOPLAY_MS = 4000;

        slides.forEach(function (slide, index) {
            var dot = doc.createElement('button');
            dot.type = 'button';
            dot.className = 'dot';
            dot.setAttribute('role', 'tab');
            dot.setAttribute('aria-label', t('go_to_image', { n: index + 1 }));
            dot.addEventListener('click', function () {
                goTo(index);
            });
            dotsWrap.appendChild(dot);
            dots.push(dot);
        });

        function isCarousel() {
            return currentView() === 'carousel';
        }

        function slideWidth() {
            return track.clientWidth || 1;
        }

        function updateUi() {
            dots.forEach(function (dot, index) {
                var active = index === current;
                dot.classList.toggle('is-active', active);
                dot.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        }

        function goTo(index, instant) {
            current = ((index % slides.length) + slides.length) % slides.length;

            if (isCarousel()) {
                var left = current * slideWidth();
                if (instant || typeof track.scrollTo !== 'function') {
                    track.scrollLeft = left;
                } else {
                    track.scrollTo({ left: left, behavior: 'smooth' });
                }
            }
            updateUi();
        }

        function next() {
            goTo(current + 1);
        }

        function prev() {
            goTo(current - 1);
        }

        function stopAutoplay() {
            if (autoplayTimer) {
                window.clearInterval(autoplayTimer);
                autoplayTimer = null;
            }
            if (playBtn) {
                playBtn.setAttribute('aria-pressed', 'false');
                playBtn.textContent = '▶';
                playBtn.title = t('autoplay');
            }
        }

        function startAutoplay() {
            stopAutoplay();
            if (playBtn) {
                playBtn.setAttribute('aria-pressed', 'true');
                playBtn.textContent = '❚❚';
                playBtn.title = t('pause_autoplay');
            }
            autoplayTimer = window.setInterval(function () {
                if (hovering || !isCarousel()) {
                    return;
                }
                if (lightbox && !lightbox.hidden) {
                    return;
                }
                next();
            }, AUTOPLAY_MS);
        }

        var syncScheduled = false;
        track.addEventListener('scroll', function () {
            if (!isCarousel() || syncScheduled) {
                return;
            }
            syncScheduled = true;
            window.requestAnimationFrame(function () {
                syncScheduled = false;
                if (!isCarousel()) {
                    return;
                }
                var index = Math.round(track.scrollLeft / slideWidth());
                index = Math.max(0, Math.min(slides.length - 1, index));
                if (index !== current) {
                    current = index;
                    updateUi();
                }
            });
        }, { passive: true });

        track.addEventListener('mouseenter', function () {
            hovering = true;
        });
        track.addEventListener('mouseleave', function () {
            hovering = false;
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', prev);
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', next);
        }
        if (playBtn) {
            playBtn.addEventListener('click', function () {
                if (autoplayTimer) {
                    stopAutoplay();
                } else {
                    startAutoplay();
                }
            });
        }

        doc.addEventListener('gallery:viewchange', function (event) {
            var view = event && event.detail ? event.detail.view : currentView();
            if (view === 'carousel') {
                goTo(current, true);
                window.setTimeout(function () {
                    goTo(current, true);
                }, 60);
            } else {
                stopAutoplay();
            }
        });

        doc.addEventListener('keydown', function (event) {
            if (!isCarousel()) {
                return;
            }
            if (lightbox && !lightbox.hidden) {
                return;
            }
            var tag = event.target && event.target.tagName ? event.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                return;
            }
            if (event.key === 'ArrowRight') {
                next();
            } else if (event.key === 'ArrowLeft') {
                prev();
            }
        });

        updateUi();
        if (isCarousel()) {
            goTo(0, true);
        }
    }

    /* ------------------------------ Upload ------------------------------ */

    function initUpload() {
        var form = doc.getElementById('upload-form');
        if (!form) {
            return;
        }

        var dropzone = doc.getElementById('dropzone');
        var input = doc.getElementById('file-input');
        var queueEl = doc.getElementById('queue');
        var submitBtn = doc.getElementById('upload-submit');
        var statusEl = doc.getElementById('upload-status');
        var progress = doc.getElementById('progress');
        var progressBar = doc.getElementById('progress-bar');
        var categoriesEl = doc.getElementById('upload-categories');
        var newCategoryInput = doc.getElementById('new-category');
        var createCategoryBtn = doc.getElementById('create-category');
        var csrfInput = form.querySelector('input[name="csrf"]');

        var maxBytes = parseInt(form.getAttribute('data-max-bytes'), 10) || 10485760;
        var maxFiles = parseInt(form.getAttribute('data-max-files'), 10) || 30;
        var queue = [];
        var uploading = false;

        function setStatus(text) {
            if (statusEl) {
                statusEl.textContent = text;
            }
        }

        function removeAt(index) {
            var file = queue[index];
            if (file && file.previewUrl) {
                try {
                    URL.revokeObjectURL(file.previewUrl);
                } catch (e) { /* ignora */ }
            }
            queue.splice(index, 1);
            refreshState();
        }

        function refreshState() {
            if (queueEl) {
                queueEl.innerHTML = '';
                queueEl.hidden = queue.length === 0;

                queue.forEach(function (file, index) {
                    var item = doc.createElement('div');
                    item.className = 'queue-item';

                    var thumb = doc.createElement('img');
                    thumb.alt = '';
                    thumb.src = file.previewUrl;

                    var meta = doc.createElement('div');
                    meta.className = 'queue-meta';

                    var name = doc.createElement('span');
                    name.className = 'queue-name';
                    name.textContent = file.name;
                    name.title = file.name;

                    var size = doc.createElement('span');
                    size.className = 'queue-size';
                    size.textContent = formatBytes(file.size);

                    meta.appendChild(name);
                    meta.appendChild(size);

                    var remove = doc.createElement('button');
                    remove.type = 'button';
                    remove.className = 'queue-remove';
                    remove.setAttribute('aria-label', t('remove_file', { name: file.name }));
                    remove.textContent = '✕';
                    remove.addEventListener('click', function () {
                        removeAt(index);
                    });

                    item.appendChild(thumb);
                    item.appendChild(meta);
                    item.appendChild(remove);
                    queueEl.appendChild(item);
                });
            }

            if (submitBtn) {
                submitBtn.disabled = queue.length === 0 || uploading;
            }
            setStatus(queue.length ? t('files_ready', { n: queue.length }) : '');
        }

        function addFiles(fileList) {
            var incoming = Array.prototype.slice.call(fileList || []);
            var notImage = 0;
            var overSize = 0;
            var overLimit = 0;

            incoming.forEach(function (file) {
                if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                    notImage++;
                    return;
                }
                if (file.size > maxBytes) {
                    overSize++;
                    return;
                }
                var duplicate = queue.some(function (item) {
                    return item.name === file.name && item.size === file.size && item.lastModified === file.lastModified;
                });
                if (duplicate) {
                    return;
                }
                if (queue.length >= maxFiles) {
                    overLimit++;
                    return;
                }
                file.previewUrl = URL.createObjectURL(file);
                queue.push(file);
            });

            if (notImage > 0) {
                showToast(t('ignored_not_image', { n: notImage }), 'error', 6000);
            }
            if (overSize > 0) {
                showToast(t('ignored_oversize', { n: overSize, size: formatBytes(maxBytes) }), 'error', 6000);
            }
            if (overLimit > 0) {
                showToast(t('files_limit', { n: maxFiles }), 'error', 6000);
            }
            refreshState();
        }

        /* --- seleção por clique / teclado --- */
        if (dropzone && input) {
            dropzone.addEventListener('click', function () {
                input.click();
            });
            dropzone.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    input.click();
                }
            });
            input.addEventListener('change', function () {
                addFiles(input.files);
                input.value = '';
            });
        }

        /* --- arrastar e soltar em qualquer lugar da página --- */
        var overlay = null;
        var dragDepth = 0;

        function isFileDrag(event) {
            var dt = event.dataTransfer;
            if (!dt || !dt.types) {
                return false;
            }
            return Array.prototype.indexOf.call(dt.types, 'Files') !== -1;
        }

        function showOverlay() {
            if (!overlay) {
                overlay = doc.createElement('div');
                overlay.className = 'drop-overlay';
                overlay.textContent = t('drop_to_upload');
                doc.body.appendChild(overlay);
            }
            if (dropzone) {
                dropzone.classList.add('is-dragover');
            }
        }

        function hideOverlay() {
            if (overlay) {
                overlay.remove();
                overlay = null;
            }
            if (dropzone) {
                dropzone.classList.remove('is-dragover');
            }
        }

        window.addEventListener('dragenter', function (event) {
            if (!isFileDrag(event)) {
                return;
            }
            event.preventDefault();
            dragDepth++;
            showOverlay();
        });

        window.addEventListener('dragover', function (event) {
            if (!isFileDrag(event)) {
                return;
            }
            event.preventDefault();
            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'copy';
            }
        });

        window.addEventListener('dragleave', function (event) {
            if (!isFileDrag(event)) {
                return;
            }
            dragDepth = Math.max(0, dragDepth - 1);
            if (dragDepth === 0) {
                hideOverlay();
            }
        });

        window.addEventListener('drop', function (event) {
            if (!isFileDrag(event)) {
                return;
            }
            event.preventDefault();
            dragDepth = 0;
            hideOverlay();
            addFiles(event.dataTransfer.files);
            if (dropzone && typeof dropzone.scrollIntoView === 'function') {
                dropzone.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });

        /* --- criação rápida de categoria --- */
        function ensureCategoryChip(category, check) {
            if (!categoriesEl) {
                return;
            }
            var existing = categoriesEl.querySelector('input[name="categories[]"][value="' + category.id + '"]');
            if (existing) {
                if (check) {
                    existing.checked = true;
                }
                return;
            }

            var label = doc.createElement('label');
            label.className = 'chip chip-toggle';

            var checkbox = doc.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'categories[]';
            checkbox.value = String(category.id);
            checkbox.checked = !!check;

            var text = doc.createElement('span');
            text.textContent = category.name;

            label.appendChild(checkbox);
            label.appendChild(text);

            var note = doc.getElementById('no-categories-note');
            if (note) {
                categoriesEl.insertBefore(label, note);
                note.hidden = true;
            } else {
                categoriesEl.appendChild(label);
            }
        }

        function createCategory() {
            if (!newCategoryInput || !createCategoryBtn) {
                return;
            }
            var name = newCategoryInput.value.trim();
            if (!name) {
                newCategoryInput.focus();
                return;
            }

            createCategoryBtn.disabled = true;

            var body = new FormData();
            body.append('csrf', csrfInput ? csrfInput.value : '');
            body.append('action', 'create_category');
            body.append('name', name);

            fetch(form.getAttribute('action') || 'upload.php', { method: 'POST', body: body })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        throw new Error((data && data.error) || t('category_create_failed'));
                    }
                    ensureCategoryChip(data.category, true);
                    newCategoryInput.value = '';
                    showToast(t('category_ready', { name: data.category.name }), 'success', 4000);
                })
                .catch(function (error) {
                    showToast(error && error.message ? error.message : t('category_create_error'), 'error', 6000);
                })
                .then(function () {
                    createCategoryBtn.disabled = false;
                });
        }

        if (createCategoryBtn) {
            createCategoryBtn.addEventListener('click', createCategory);
        }
        if (newCategoryInput) {
            newCategoryInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    createCategory();
                }
            });
        }

        /* --- envio via XHR (com barra de progresso) --- */
        function setUploading(state) {
            uploading = state;
            if (submitBtn) {
                submitBtn.disabled = state || queue.length === 0;
            }
            if (progress) {
                progress.hidden = !state;
            }
            if (!state && progressBar) {
                progressBar.style.width = '0%';
            }
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (uploading || queue.length === 0) {
                return;
            }

            var payload = new FormData();
            payload.append('csrf', csrfInput ? csrfInput.value : '');

            if (newCategoryInput && newCategoryInput.value.trim() !== '') {
                payload.append('new_category', newCategoryInput.value.trim());
            }
            if (categoriesEl) {
                Array.prototype.forEach.call(
                    categoriesEl.querySelectorAll('input[name="categories[]"]:checked'),
                    function (checkbox) {
                        payload.append('categories[]', checkbox.value);
                    }
                );
            }
            queue.forEach(function (file) {
                payload.append('files[]', file, file.name);
            });

            var xhr = new XMLHttpRequest();
            xhr.open('POST', form.getAttribute('action') || 'upload.php', true);
            if (csrfInput) {
                xhr.setRequestHeader('X-CSRF-Token', csrfInput.value);
            }

            setUploading(true);
            setStatus(t('uploading_count', { n: queue.length }));

            xhr.upload.addEventListener('progress', function (progressEvent) {
                if (!progressEvent.lengthComputable) {
                    return;
                }
                var pct = Math.round((progressEvent.loaded / progressEvent.total) * 100);
                if (progressBar) {
                    progressBar.style.width = pct + '%';
                }
                setStatus(t('uploading_pct', { pct: pct }));
            });

            xhr.addEventListener('load', function () {
                var response = null;
                try {
                    response = JSON.parse(xhr.responseText);
                } catch (err) {
                    response = null;
                }

                if (xhr.status >= 200 && xhr.status < 300 && response && response.ok) {
                    var message = t('upload_success', { n: response.uploaded.length });
                    if (response.failures && response.failures.length) {
                        message += ' ' + t('upload_failures', { n: response.failures.length });
                    }
                    try {
                        window.sessionStorage.setItem('gallery.flash', JSON.stringify({ type: 'success', message: message }));
                    } catch (err) { /* ignora */ }
                    window.location.reload();
                    return;
                }

                setUploading(false);
                refreshState();
                showToast(
                    (response && response.error) || t('upload_failed', { status: xhr.status }),
                    'error',
                    8000
                );
            });

            xhr.addEventListener('error', function () {
                setUploading(false);
                refreshState();
                showToast(t('network_error'), 'error', 8000);
            });

            xhr.addEventListener('abort', function () {
                setUploading(false);
                refreshState();
            });

            xhr.send(payload);
        });

        refreshState();
    }

    /* ------------------------------ Imagens quebradas ------------------- */

    function resetImageState(image) {
        if (!image) {
            return;
        }
        image.classList.remove('is-broken');
        delete image.dataset.fallback;

        var holder = image.parentElement;
        if (holder) {
            holder.classList.remove('has-broken-image');
            holder.removeAttribute('data-fallback');
        }
    }

    function markBrokenImage(image) {
        if (!image || image.dataset.fallback === '1') {
            return;
        }
        image.dataset.fallback = '1';
        image.classList.add('is-broken');

        var holder = image.parentElement;
        if (holder) {
            holder.classList.add('has-broken-image');
            holder.setAttribute('data-fallback', t('image_unavailable'));
        }
    }

    function initImageFallbacks() {
        // O evento "error" de elementos <img> não borbulha, então o listener
        // precisa ser registrado na fase de captura para alcançar a galeria,
        // o painel de administração e o lightbox.
        doc.addEventListener('error', function (event) {
            var target = event.target;
            if (target && target.tagName === 'IMG') {
                markBrokenImage(target);
            }
        }, true);
    }

    /* ------------------------------ Menu de categorias ------------------ */

    function initNavMenus() {
        var menus = doc.querySelectorAll('.nav-menu');
        if (!menus.length) {
            return;
        }

        Array.prototype.forEach.call(menus, function (menu) {
            /* Apenas um menu aberto por vez. */
            menu.addEventListener('toggle', function () {
                if (!menu.open) {
                    return;
                }
                Array.prototype.forEach.call(menus, function (other) {
                    if (other !== menu) {
                        other.open = false;
                    }
                });
            });

            var summary = menu.querySelector('summary');
            if (summary) {
                summary.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape' && menu.open) {
                        menu.open = false;
                        summary.focus();
                    }
                });
            }
        });

        /* Fecha ao clicar fora do menu. */
        doc.addEventListener('click', function (event) {
            Array.prototype.forEach.call(menus, function (menu) {
                if (menu.open && !menu.contains(event.target)) {
                    menu.open = false;
                }
            });
        });
    }

    /* ------------------------------ Menu recolhido (mobile) ------------- */

    /**
     * Botão hambúrguer da topbar: abre e fecha o menu (.nav-collapse) em telas
     * estreitas, onde o CSS o mantém recolhido. Sem JavaScript o CSS mostra o
     * menu sempre aberto (html:not(.has-js)) e o botão nem aparece.
     */
    function initNavToggle() {
        var toggle = doc.getElementById('nav-toggle');
        var panel  = doc.getElementById('nav-collapse');
        if (!toggle || !panel) {
            return;
        }

        var header = doc.getElementById('topbar');

        function isOpen() {
            return toggle.getAttribute('aria-expanded') === 'true';
        }

        function setOpen(open) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (header) {
                header.classList.toggle('is-nav-open', open);
            }
        }

        toggle.addEventListener('click', function () {
            setOpen(!isOpen());
        });

        /* Fecha ao clicar fora do menu. */
        doc.addEventListener('click', function (event) {
            var target = event.target;
            if (!isOpen() || !target) {
                return;
            }
            if (panel.contains(target) || toggle.contains(target)) {
                return;
            }
            setOpen(false);
        });

        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && isOpen()) {
                setOpen(false);
                toggle.focus();
            }
        });
    }

    /* ------------------------------ Links salvos ------------------------ */

    function initLinkForm() {
        var form = doc.getElementById('links-form');
        if (!form) {
            return;
        }

        var submitBtn         = doc.getElementById('links-submit');
        var newCategoryInput  = doc.getElementById('links-new-category');
        var createCategoryBtn = doc.getElementById('links-create-category');
        var categoriesEl      = doc.getElementById('links-categories');
        var note              = doc.getElementById('links-no-categories');
        var csrfInput         = form.querySelector('input[name="csrf"]');

        function ensureCategoryChip(category, checked) {
            if (!categoriesEl || !category) {
                return;
            }
            var existing = categoriesEl.querySelector('input[name="categories[]"][value="' + String(category.id) + '"]');
            if (existing) {
                if (checked) {
                    existing.checked = true;
                }
                return;
            }

            var label = doc.createElement('label');
            label.className = 'chip chip-toggle';

            var input = doc.createElement('input');
            input.type = 'checkbox';
            input.name = 'categories[]';
            input.value = String(category.id);
            input.checked = checked !== false;

            var text = doc.createElement('span');
            text.textContent = category.name;

            label.appendChild(input);
            label.appendChild(text);

            if (note) {
                categoriesEl.insertBefore(label, note);
                note.hidden = true;
            } else {
                categoriesEl.appendChild(label);
            }
        }

        function createCategory() {
            if (!newCategoryInput || !createCategoryBtn) {
                return;
            }
            var name = newCategoryInput.value.trim();
            if (!name) {
                newCategoryInput.focus();
                return;
            }

            createCategoryBtn.disabled = true;

            var body = new FormData();
            body.append('csrf', csrfInput ? csrfInput.value : '');
            body.append('action', 'create_category');
            body.append('name', name);

            fetch('upload.php', { method: 'POST', body: body })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        throw new Error((data && data.error) || t('category_create_failed'));
                    }
                    ensureCategoryChip(data.category, true);
                    newCategoryInput.value = '';
                    showToast(t('category_ready', { name: data.category.name }), 'success', 4000);
                })
                .catch(function (error) {
                    showToast(error && error.message ? error.message : t('category_create_error'), 'error', 6000);
                })
                .then(function () {
                    createCategoryBtn.disabled = false;
                });
        }

        if (createCategoryBtn) {
            createCategoryBtn.addEventListener('click', createCategory);
        }
        if (newCategoryInput) {
            newCategoryInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    createCategory();
                }
            });
        }

        /* Enquanto o servidor busca os dados do link, o botão fica ocupado. */
        if (submitBtn) {
            var defaultLabel  = submitBtn.textContent;
            var fetchingLabel = submitBtn.getAttribute('data-fetching-label') || t('link_fetching');

            form.addEventListener('submit', function () {
                submitBtn.disabled = true;
                submitBtn.textContent = fetchingLabel;
            });

            window.addEventListener('pageshow', function () {
                submitBtn.disabled = false;
                submitBtn.textContent = defaultLabel;
            });
        }
    }

    /* ------------------------------ Prompts ----------------------------- */

    /**
     * Botões "Copiar" dos cartões de prompt: copia o texto da caixa de texto
     * com a API de clipboard e, quando ela não está disponível (ou é negada),
     * com o comando "copy" do navegador.
     */
    function initPromptCopy() {
        var buttons = doc.querySelectorAll('[data-copy-prompt]');
        if (!buttons.length) {
            return;
        }

        function fallback(textarea) {
            try {
                textarea.focus();
                textarea.select();
                if (typeof textarea.setSelectionRange === 'function') {
                    textarea.setSelectionRange(0, textarea.value.length);
                }
                return doc.execCommand('copy');
            } catch (e) {
                return false;
            }
        }

        Array.prototype.forEach.call(buttons, function (button) {
            button.addEventListener('click', function () {
                var textarea = doc.getElementById(button.getAttribute('data-copy-prompt') || '');
                if (!textarea) {
                    return;
                }

                function copied() {
                    showToast(t('prompt_copied'), 'success', 3000);
                }

                function failed() {
                    if (fallback(textarea)) {
                        copied();
                        return;
                    }
                    showToast(t('prompt_copy_failed'), 'error', 6000);
                }

                if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                    navigator.clipboard.writeText(textarea.value || '').then(copied, failed);
                } else {
                    failed();
                }
            });
        });
    }

    /**
     * Formulário de novo prompt: criação rápida de categoria por AJAX, usando o
     * mesmo endpoint JSON do painel de envio (upload.php) e a mesma marcação
     * das categorias do lote (chips com name="categories[]").
     */
    function initPromptForm() {
        var form = doc.getElementById('prompts-form');
        if (!form) {
            return;
        }

        var newCategoryInput  = doc.getElementById('prompts-new-category');
        var createCategoryBtn = doc.getElementById('prompts-create-category');
        var categoriesEl      = doc.getElementById('prompts-categories');
        var note              = doc.getElementById('prompts-no-categories');
        var csrfInput         = form.querySelector('input[name="csrf"]');

        function ensureCategoryChip(category, checked) {
            if (!categoriesEl || !category) {
                return;
            }
            var existing = categoriesEl.querySelector('input[name="categories[]"][value="' + String(category.id) + '"]');
            if (existing) {
                if (checked !== false) {
                    existing.checked = true;
                }
                return;
            }

            var label = doc.createElement('label');
            label.className = 'chip chip-toggle';

            var input = doc.createElement('input');
            input.type = 'checkbox';
            input.name = 'categories[]';
            input.value = String(category.id);
            input.checked = checked !== false;

            var text = doc.createElement('span');
            text.textContent = category.name;

            label.appendChild(input);
            label.appendChild(text);

            if (note) {
                categoriesEl.insertBefore(label, note);
                note.hidden = true;
            } else {
                categoriesEl.appendChild(label);
            }
        }

        function createCategory() {
            if (!newCategoryInput || !createCategoryBtn) {
                return;
            }
            var name = newCategoryInput.value.trim();
            if (!name) {
                newCategoryInput.focus();
                return;
            }

            createCategoryBtn.disabled = true;

            var body = new FormData();
            body.append('csrf', csrfInput ? csrfInput.value : '');
            body.append('action', 'create_category');
            body.append('name', name);

            fetch('upload.php', { method: 'POST', body: body })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        throw new Error((data && data.error) || t('category_create_failed'));
                    }
                    ensureCategoryChip(data.category, true);
                    newCategoryInput.value = '';
                    showToast(t('category_ready', { name: data.category.name }), 'success', 4000);
                })
                .catch(function (error) {
                    showToast(error && error.message ? error.message : t('category_create_error'), 'error', 6000);
                })
                .then(function () {
                    createCategoryBtn.disabled = false;
                });
        }

        if (createCategoryBtn) {
            createCategoryBtn.addEventListener('click', createCategory);
        }
        if (newCategoryInput) {
            newCategoryInput.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    createCategory();
                }
            });
        }
    }

    /* ------------------------------ Ajuda (?) --------------------------- */

    /**
     * Balões de ajuda dos títulos. O CSS já mostra o balão ao passar o mouse e
     * ao focar o ícone pelo teclado; aqui o clique/toque fixa o balão (telas
     * sem mouse) e o reposicionamento evita que ele saia da janela.
     */
    function initHelpTips() {
        var tips = doc.querySelectorAll('.help-tip');
        if (!tips.length) {
            return;
        }

        function closeAll(except) {
            Array.prototype.forEach.call(tips, function (tip) {
                if (tip !== except) {
                    tip.classList.remove('is-open');
                }
            });
        }

        /* Mantém o balão dentro da janela, voltando ao alinhamento do ícone. */
        function place(tip) {
            var bubble = tip.querySelector('.help-tip-bubble');
            if (!bubble) {
                return;
            }

            bubble.style.left = '';

            var rect  = bubble.getBoundingClientRect();
            if (!rect.width) {
                /* Balão ainda fechado (display: none): nada a medir. */
                return;
            }

            var icon  = tip.getBoundingClientRect();
            var base  = rect.left - icon.left;
            var gap   = 8;
            var shift = 0;

            if (rect.left < gap) {
                shift = gap - rect.left;
            } else if (rect.right > window.innerWidth - gap) {
                shift = (window.innerWidth - gap) - rect.right;
            }

            if (shift) {
                bubble.style.left = (base + shift) + 'px';
            }
        }

        Array.prototype.forEach.call(tips, function (tip) {
            var button = tip.querySelector('.help-tip-btn');
            if (!button) {
                return;
            }

            button.addEventListener('click', function (event) {
                event.preventDefault();
                var open = !tip.classList.contains('is-open');
                closeAll(tip);
                tip.classList.toggle('is-open', open);
                if (open) {
                    place(tip);
                }
            });

            tip.addEventListener('mouseenter', function () {
                place(tip);
            });

            button.addEventListener('focus', function () {
                place(tip);
            });
        });

        /* Fecha o balão fixado ao clicar fora ou ao pressionar Esc. */
        doc.addEventListener('click', function (event) {
            Array.prototype.forEach.call(tips, function (tip) {
                if (tip.classList.contains('is-open') && !tip.contains(event.target)) {
                    tip.classList.remove('is-open');
                }
            });
        });

        doc.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeAll(null);
            }
        });
    }

    /* ------------------------------ Ícone na tela inicial ---------------- */

    /* Pedido feito na caixa "Ícone na tela inicial" da tela de login: fica
       guardado enquanto o visitante escolhe a conta no Google (o localStorage
       continua o mesmo quando o login devolve o visitante para a galeria). */
    var INSTALL_KEY = 'gallery.install';

    /* Convite nativo do navegador (beforeinstallprompt), guardado para ser
       disparado pelo botão "Instalar" do nosso diálogo. */
    var installEvent = null;

    function installStored() {
        return storageGet(INSTALL_KEY, '') === '1';
    }

    function installStore(wanted) {
        try {
            if (wanted) {
                window.localStorage.setItem(INSTALL_KEY, '1');
            } else {
                window.localStorage.removeItem(INSTALL_KEY);
            }
        } catch (e) { /* ignora navegadores sem storage */ }
    }

    /* Já aberta como aplicativo instalado: não há atalho a oferecer. */
    function isStandalone() {
        if (window.navigator.standalone === true) {
            return true;
        }
        return !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
    }

    /* Sistema do visitante, usado para escolher a instrução manual: o Safari
       do iOS não tem convite de instalação. O iPad com iPadOS se apresenta
       como Mac, por isso a checagem de toque. */
    function installPlatform() {
        var ua = window.navigator.userAgent || '';
        var touchMac = window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1;

        if (/iPad|iPhone|iPod/.test(ua) || touchMac) {
            return 'ios';
        }
        return /Android/i.test(ua) ? 'android' : 'desktop';
    }

    /* Caixa da tela de login: marcada, deixa o pedido guardado para depois do
       login; desmarcada (volta do login sem sucesso, por exemplo), descarta
       um pedido antigo. */
    function initInstallCheckbox() {
        var box = doc.getElementById('login-home-icon');
        if (!box) {
            return;
        }

        var link = doc.querySelector('.auth-google');

        function sync() {
            installStore(box.checked);
        }

        box.addEventListener('change', sync);
        if (link) {
            link.addEventListener('click', sync);
        }

        sync();
    }

    /* Mostra no convite só o que o navegador permite: com o evento guardado,
       o botão "Instalar" abre o convite nativo; sem ele (iOS, Firefox...),
       fica a instrução de como adicionar o atalho à mão. */
    function renderInstallDialog(dialog) {
        var canInstall = installEvent !== null;
        var platform = installPlatform();

        Array.prototype.forEach.call(dialog.querySelectorAll('[data-install-tip]'), function (tip) {
            tip.hidden = canInstall || tip.getAttribute('data-install-tip') !== platform;
        });

        var installButton = dialog.querySelector('[data-install-action="install"]');
        if (installButton) {
            installButton.hidden = !canInstall;
        }
    }

    function closeInstallDialog(dialog) {
        if (!dialog) {
            return;
        }
        if (typeof dialog.close === 'function') {
            if (dialog.open) {
                dialog.close();
            }
        } else {
            dialog.removeAttribute('open');
        }
        /* O pedido foi atendido: o convite não se repete nas próximas páginas. */
        installStore(false);
    }

    /* Registra o service worker, guarda o convite nativo do navegador e, se a
       caixa "Ícone na tela inicial" foi marcada no login, abre o diálogo
       #install-dialog perguntando se o atalho pode ser instalado. */
    function initInstallPrompt() {
        /* Service worker mínimo (sw.js): exigido pelo Chrome e pelo Edge para
           oferecer a instalação do atalho no Android, no Windows e no Linux. */
        if (window.navigator.serviceWorker) {
            try {
                window.navigator.serviceWorker.register('sw.js', { scope: './' }).catch(function () {});
            } catch (e) { /* navegador sem service worker */ }
        }

        /* O navegador avisa quando o atalho pode ser instalado; o aviso
           automático é suspenso e o evento fica guardado para o nosso convite. */
        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            installEvent = event;

            var openDialog = doc.getElementById('install-dialog');
            if (openDialog && openDialog.open) {
                renderInstallDialog(openDialog);
            }
        });

        window.addEventListener('appinstalled', function () {
            installEvent = null;
            installStore(false);
            closeInstallDialog(doc.getElementById('install-dialog'));
        });

        var dialog = doc.getElementById('install-dialog');
        if (!dialog) {
            return;
        }

        /* Fechado pelo Esc, pelo botão "Agora não" ou pelo clique fora do
           cartão: o pedido foi atendido, o convite não se repete. */
        dialog.addEventListener('close', function () {
            installStore(false);
        });

        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                closeInstallDialog(dialog);
            }
        });

        var laterButton = dialog.querySelector('[data-install-action="later"]');
        if (laterButton) {
            laterButton.addEventListener('click', function () {
                closeInstallDialog(dialog);
            });
        }

        var installButton = dialog.querySelector('[data-install-action="install"]');
        if (installButton) {
            installButton.addEventListener('click', function () {
                var deferred = installEvent;
                if (!deferred) {
                    return;
                }
                installEvent = null;
                deferred.prompt();
                deferred.userChoice.then(function (choice) {
                    closeInstallDialog(dialog);
                    if (choice && choice.outcome === 'accepted') {
                        showToast(t('install_done'), 'success');
                    }
                }).catch(function () {
                    closeInstallDialog(dialog);
                });
            });
        }

        /* Sem pedido guardado, ou já instalado: nada a perguntar. */
        if (!installStored()) {
            return;
        }
        if (isStandalone()) {
            installStore(false);
            return;
        }

        function show() {
            renderInstallDialog(dialog);
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        }

        /* O iOS nunca dispara beforeinstallprompt: as instruções vão na hora.
           Nos demais, espera um instante pelo evento antes de montar o convite
           (com o evento, aparece o botão "Instalar"; sem ele, a instrução). */
        if (installPlatform() === 'ios' || installEvent) {
            show();
            return;
        }

        var waited = 0;
        var timer = window.setInterval(function () {
            waited += 200;
            if (installEvent || waited >= 2000) {
                window.clearInterval(timer);
                if (installStored()) {
                    show();
                }
            }
        }, 200);
    }

    /* ------------------------------ Inicialização ----------------------- */

    function init() {
        initToasts();
        initConfirmForms();
        initImageFallbacks();
        initNavMenus();
        initNavToggle();
        initHelpTips();
        initViewToggle();
        initLightbox();
        initCarousel();
        initUpload();
        initLinkForm();
        initPromptCopy();
        initPromptForm();
        initInstallCheckbox();
        initInstallPrompt();
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();


