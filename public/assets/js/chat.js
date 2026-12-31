(function () {
    'use strict';

    var app = document.getElementById('chat-app');
    if (!app) {
        return;
    }

    var form = document.getElementById('chat-form');
    var messages = document.getElementById('chat-messages');
    var send = document.getElementById('chat-send');
    var cancel = document.getElementById('chat-cancel');
    var status = document.getElementById('chat-status');
    var statusText = document.getElementById('chat-status-text');
    var contextLabel = document.getElementById('chat-context-label');
    var jump = document.getElementById('chat-jump');
    var sidebar = document.getElementById('chat-sidebar');
    var sidebarOpen = document.getElementById('chat-sidebar-open');
    var sidebarClose = document.getElementById('chat-sidebar-close');
    var sidebarBackdrop = document.getElementById('chat-sidebar-backdrop');
    var historyFilter = document.getElementById('chat-history-filter');
    var controller = null;
    var question = form ? form.querySelector('[name="question"]') : null;
    var stickToBottom = true;

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderMarkdown(source) {
        var text = escapeHtml(source || '');
        var lines = text.split('\n');
        var html = '';
        var inList = null;
        var inCode = false;
        var code = [];
        var table = [];

        function closeList() {
            if (inList) {
                html += inList === 'ol' ? '</ol>' : '</ul>';
                inList = null;
            }
        }

        function flushTable() {
            if (!table.length) {
                return;
            }
            html += '<div class="chat-table-wrap"><table>';
            table.forEach(function (row, index) {
                var cells = row.replace(/^\||\|$/g, '').split('|');
                html += '<tr>';
                cells.forEach(function (cell) {
                    html += (index === 0 ? '<th>' : '<td>') + inline(cell.trim()) + (index === 0 ? '</th>' : '</td>');
                });
                html += '</tr>';
            });
            html += '</table></div>';
            table = [];
        }

        function inline(value) {
            return value
                .replace(/`([^`]+)`/g, '<code>$1</code>')
                .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
                .replace(/\*([^*]+)\*/g, '<em>$1</em>')
                .replace(/\[(\d+(?:\s*,\s*\d+)*)\]/g, function (_, group) {
                    return group.split(',').map(function (part) {
                        var n = part.trim();
                        return '<button type="button" class="chat-cite" data-cite="' + n + '">[' + n + ']</button>';
                    }).join(' ');
                })
                .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]+)\)/g, '<a href="$2">$1</a>');
        }

        lines.forEach(function (line) {
            if (line.indexOf('```') === 0) {
                flushTable();
                closeList();
                if (inCode) {
                    html += '<pre><code>' + code.join('\n') + '</code></pre>';
                    code = [];
                    inCode = false;
                } else {
                    inCode = true;
                }
                return;
            }
            if (inCode) {
                code.push(line);
                return;
            }
            if (/^\|.+\|$/.test(line.trim())) {
                closeList();
                if (!/^\|\s*-+/.test(line.trim())) {
                    table.push(line.trim());
                }
                return;
            }
            flushTable();
            if (/^###\s+/.test(line)) {
                closeList();
                html += '<h4>' + inline(line.replace(/^###\s+/, '')) + '</h4>';
                return;
            }
            if (/^##\s+/.test(line)) {
                closeList();
                html += '<h3>' + inline(line.replace(/^##\s+/, '')) + '</h3>';
                return;
            }
            if (/^#\s+/.test(line)) {
                closeList();
                html += '<h3>' + inline(line.replace(/^#\s+/, '')) + '</h3>';
                return;
            }
            if (/^\s*[-*]\s+/.test(line)) {
                if (inList !== 'ul') {
                    closeList();
                    html += '<ul>';
                    inList = 'ul';
                }
                html += '<li>' + inline(line.replace(/^\s*[-*]\s+/, '')) + '</li>';
                return;
            }
            if (/^\s*\d+\.\s+/.test(line)) {
                if (inList !== 'ol') {
                    closeList();
                    html += '<ol>';
                    inList = 'ol';
                }
                html += '<li>' + inline(line.replace(/^\s*\d+\.\s+/, '')) + '</li>';
                return;
            }
            closeList();
            if (line.trim() === '') {
                return;
            }
            html += '<p>' + inline(line) + '</p>';
        });
        flushTable();
        closeList();
        if (inCode) {
            html += '<pre><code>' + code.join('\n') + '</code></pre>';
        }
        return html || '<p></p>';
    }

    function renderAllMarkdown() {
        document.querySelectorAll('.chat-md').forEach(function (node) {
            node.innerHTML = renderMarkdown(node.getAttribute('data-markdown') || '');
        });
    }

    function nearBottom() {
        if (!messages) {
            return true;
        }
        return messages.scrollHeight - messages.scrollTop - messages.clientHeight < 80;
    }

    function scrollChat(force) {
        if (!messages) {
            return;
        }
        if (force || stickToBottom) {
            messages.scrollTop = messages.scrollHeight;
            if (jump) {
                jump.hidden = true;
            }
        } else if (jump) {
            jump.hidden = false;
        }
    }

    function setStatus(message) {
        if (!status) {
            return;
        }
        status.hidden = !message;
        if (statusText && message) {
            statusText.textContent = message;
        }
    }

    function setSidebar(open) {
        if (!sidebar) {
            return;
        }
        sidebar.classList.toggle('is-open', open);
        if (sidebarBackdrop) {
            sidebarBackdrop.hidden = !open;
        }
    }

    function autoResize() {
        if (!question) {
            return;
        }
        question.style.height = 'auto';
        question.style.height = Math.min(question.scrollHeight, 140) + 'px';
    }

    function sourceCard(source, index, messageId) {
        var article = document.createElement('article');
        article.className = 'chat-source';
        if (messageId) {
            article.id = 'source-' + messageId + '-' + index;
        }
        var head = document.createElement('div');
        head.className = 'chat-source-head';
        var title = document.createElement('strong');
        title.textContent = '[' + index + '] ' + (source.title || 'Dokumen');
        head.appendChild(title);
        if (source.page_number) {
            var page = document.createElement('span');
            page.textContent = 'Hal. ' + source.page_number;
            head.appendChild(page);
        }
        article.appendChild(head);
        if (source.excerpt) {
            var quote = document.createElement('blockquote');
            quote.textContent = source.excerpt;
            article.appendChild(quote);
        }
        var link = document.createElement('a');
        link.className = 'btn btn-outline btn-sm';
        link.href = source.url || ('/documents/' + source.document_id + (source.page_number ? '?page=' + source.page_number : ''));
        link.innerHTML = (window.ArsipPintar && window.ArsipPintar.icon ? window.ArsipPintar.icon('eye') : '') + '<span>Buka halaman</span>';
        article.appendChild(link);
        return article;
    }

    function addSources(article, sources, messageId) {
        if (!sources || !sources.length) {
            return;
        }
        var wrap = article.querySelector('.chat-sources');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.className = 'chat-sources';
            var title = document.createElement('p');
            title.className = 'chat-sources-title';
            title.textContent = 'Sumber dokumen';
            wrap.appendChild(title);
            article.querySelector('.chat-bubble').appendChild(wrap);
        }
        wrap.hidden = true;
        sources.forEach(function (source, index) {
            wrap.appendChild(sourceCard(source, index + 1, messageId));
        });
        var actions = article.querySelector('.chat-actions');
        if (actions && !actions.querySelector('[data-toggle-sources]')) {
            var toggle = document.createElement('button');
            toggle.className = 'chat-action';
            toggle.type = 'button';
            toggle.setAttribute('data-toggle-sources', '1');
            toggle.innerHTML = (window.ArsipPintar && window.ArsipPintar.icon ? window.ArsipPintar.icon('file-search') : '') + '<span>Lihat sumber</span>';
            actions.appendChild(toggle);
        }
    }

    function addAssistantActions(article, messageId, feedbackUrl) {
        var bubble = article.querySelector('.chat-bubble');
        var actions = document.createElement('div');
        actions.className = 'chat-actions';
        document.querySelectorAll('button[data-regenerate]').forEach(function (button) {
            button.remove();
        });
        [['Salin', 'copy', 'copy'], ['Ulangi jawaban', 'regenerate', 'refresh-cw'], ['Membantu', 'up', 'thumbs-up'], ['Kurang tepat', 'down', 'thumbs-down']].forEach(function (item) {
            var button = document.createElement('button');
            button.className = 'chat-action';
            button.type = 'button';
            button.innerHTML = (window.ArsipPintar && window.ArsipPintar.icon ? window.ArsipPintar.icon(item[2]) : '') + '<span>' + item[0] + '</span>';
            if (item[1] === 'copy') {
                button.setAttribute('data-copy', '1');
            } else if (item[1] === 'regenerate') {
                button.setAttribute('data-regenerate', '1');
            } else {
                button.setAttribute('data-feedback', item[1]);
                button.setAttribute('data-feedback-url', feedbackUrl);
            }
            actions.appendChild(button);
        });
        bubble.appendChild(actions);
        if (messageId) {
            article.setAttribute('data-message-id', String(messageId));
        }
    }

    function createMessage(role) {
        var empty = document.getElementById('chat-empty');
        if (empty) {
            empty.remove();
        }
        var article = document.createElement('article');
        article.className = 'chat-message ' + role;
        var avatar = document.createElement('div');
        avatar.className = 'chat-avatar';
        avatar.textContent = role === 'user' ? 'Anda' : 'AI';
        var bubble = document.createElement('div');
        bubble.className = 'chat-bubble';
        if (role === 'assistant') {
            var md = document.createElement('div');
            md.className = 'chat-md';
            md.innerHTML = '<div class="chat-skeleton"><span></span><span></span><span></span></div>';
            bubble.appendChild(md);
        } else {
            var p = document.createElement('p');
            bubble.appendChild(p);
        }
        article.appendChild(avatar);
        article.appendChild(bubble);
        messages.appendChild(article);
        scrollChat(true);
        return article;
    }

    function setBusy(busy) {
        if (send) {
            send.setAttribute('data-loading-label', 'Mengirim...');
            if (window.ArsipPintar && window.ArsipPintar.setButtonLoading) {
                window.ArsipPintar.setButtonLoading(send, busy);
            } else {
                send.disabled = busy;
                send.classList.toggle('is-loading', busy);
                send.setAttribute('aria-busy', busy ? 'true' : 'false');
                var sendLabel = send.querySelector('span');
                if (sendLabel) {
                    sendLabel.textContent = busy ? 'Mengirim...' : 'Kirim';
                }
            }
        }
        if (cancel) {
            cancel.hidden = !busy;
        }
        if (!busy) {
            setStatus('');
        }
    }

    function parseSse(buffer, onEvent) {
        var parts = buffer.split('\n\n');
        var rest = parts.pop();
        parts.forEach(function (block) {
            var event = 'message';
            var data = '';
            block.split('\n').forEach(function (line) {
                if (line.indexOf('event:') === 0) {
                    event = line.slice(6).trim();
                }
                if (line.indexOf('data:') === 0) {
                    data += line.slice(5).trim();
                }
            });
            if (data) {
                try {
                    onEvent(event, JSON.parse(data));
                } catch (error) {
                    onEvent('error', { message: 'Respons streaming tidak valid.' });
                }
            }
        });
        return rest;
    }

    function applyContext(payload) {
        if (contextLabel && payload && payload.label) {
            contextLabel.textContent = payload.label;
        }
    }

    function currentContextLabel() {
        if (!form) {
            return;
        }
        var mode = (form.querySelector('[name="context_mode"]:checked') || {}).value || 'archive';
        var count = form.querySelectorAll('[name="document_ids[]"]:checked').length;
        var picker = form.querySelector('.chat-doc-picker');
        if (picker) {
            picker.hidden = mode !== 'selected';
            if (mode !== 'selected') {
                picker.open = false;
            }
        }
        var summary = form.querySelector('.chat-doc-picker summary');
        if (summary) {
            summary.textContent = count ? ('Pilih dokumen (' + count + ')') : 'Pilih dokumen';
        }
        if (!contextLabel) {
            return;
        }
        if (mode === 'document') {
            var title = form.getAttribute('data-active-title') || '';
            contextLabel.textContent = title ? ('Menganalisis: ' + title) : 'Menganalisis dokumen aktif';
        } else if (mode === 'selected') {
            contextLabel.textContent = 'Mencari di: ' + count + ' dokumen terpilih';
        } else {
            contextLabel.textContent = 'Mencari di: Seluruh Arsip';
        }
    }

    var persistTimer = null;
    function persistContext() {
        if (!form || !form.getAttribute('data-context-url')) {
            return;
        }
        window.clearTimeout(persistTimer);
        persistTimer = window.setTimeout(function () {
            var data = new FormData(form);
            data.delete('question');
            fetch(form.getAttribute('data-context-url'), {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': window.ArsipPintar.csrfToken() },
                body: data
            }).then(function (response) {
                return response.json();
            }).then(function (payload) {
                if (!payload || payload.success === false) {
                    return;
                }
                if (payload.label && contextLabel) {
                    contextLabel.textContent = payload.label;
                }
                if (payload.mode) {
                    var radio = form.querySelector('[name="context_mode"][value="' + payload.mode + '"]');
                    if (radio && !radio.disabled) {
                        radio.checked = true;
                    }
                }
            }).catch(function () {});
        }, 180);
    }

    function copyText(text) {
        function fallback() {
            return new Promise(function (resolve, reject) {
                var area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', 'readonly');
                area.style.position = 'fixed';
                area.style.top = '12px';
                area.style.left = '12px';
                area.style.width = '24px';
                area.style.height = '24px';
                area.style.padding = '0';
                area.style.border = '0';
                area.style.zIndex = '9999';
                document.body.appendChild(area);
                area.focus();
                area.select();
                area.setSelectionRange(0, area.value.length);
                var ok = false;
                try {
                    ok = document.execCommand('copy');
                } catch (error) {
                    ok = false;
                }
                document.body.removeChild(area);
                if (ok) {
                    resolve();
                    return;
                }
                reject(new Error('copy-failed'));
            });
        }

        if (navigator.clipboard && window.isSecureContext && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text).catch(fallback);
        }

        return fallback();
    }

    function readableError(error) {
        var message = (error && error.message) ? String(error.message) : '';
        if (!message || message === 'Failed to fetch' || message === 'NetworkError when attempting to fetch resource.') {
            return 'Koneksi terputus. Silakan coba lagi.';
        }
        return message;
    }

    function startRegenerate() {
        if (!form || (send && send.disabled)) {
            return;
        }
        var data = new FormData(form);
        data.append('_csrf', window.ArsipPintar.csrfToken());
        data.delete('question');
        stream(form.getAttribute('data-regenerate-url'), data, true);
    }

    function stream(url, body, replaceLast) {
        if (!url) {
            return;
        }
        controller = new AbortController();
        setBusy(true);
        setStatus('Memahami pertanyaan…');
        stickToBottom = true;
        var article = createMessage('assistant');
        var target = article.querySelector('.chat-md');
        var raw = '';
        var feedbackUrl = form.getAttribute('action').replace(/\/$/, '') + '/feedback';
        fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'text/event-stream',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': window.ArsipPintar.csrfToken()
            },
            body: body,
            signal: controller.signal
        }).then(function (response) {
            if (!response.ok || !response.body) {
                return response.text().then(function (rawText) {
                    var message = response.status === 429
                        ? 'Terlalu banyak permintaan. Coba lagi nanti.'
                        : 'Streaming gagal.';
                    try {
                        var payload = JSON.parse(rawText);
                        if (payload.message) {
                            message = payload.message;
                        }
                    } catch (error) {
                    }
                    throw new Error(message);
                });
            }
            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer = '';
            function read() {
                return reader.read().then(function (result) {
                    if (result.done) {
                        if (target.querySelector('.chat-skeleton')) {
                            target.innerHTML = renderMarkdown('Koneksi terputus sebelum jawaban selesai. Silakan coba lagi.');
                        }
                        if (!article.querySelector('.chat-actions')) {
                            addAssistantActions(article, null, feedbackUrl);
                        }
                        setBusy(false);
                        return;
                    }
                    buffer += decoder.decode(result.value, { stream: true });
                    buffer = parseSse(buffer, function (event, payload) {
                        if (event === 'status' && payload.message) {
                            setStatus(payload.message);
                        }
                        if (event === 'context') {
                            applyContext(payload);
                        }
                        if (event === 'token') {
                            raw += payload.text || '';
                            target.innerHTML = renderMarkdown(raw);
                            setStatus('Menyusun jawaban…');
                            scrollChat(false);
                        }
                        if (event === 'error') {
                            raw = payload.message || 'Terjadi kesalahan.';
                            target.innerHTML = renderMarkdown(raw);
                            setStatus('Permintaan gagal.');
                        }
                        if (event === 'cancelled') {
                            raw += (raw ? '\n\n' : '') + '_Permintaan dibatalkan._';
                            target.innerHTML = renderMarkdown(raw);
                            setStatus('Permintaan dibatalkan.');
                        }
                        if (event === 'done' || event === 'cancelled') {
                            if (payload.answer) {
                                raw = payload.answer;
                                target.innerHTML = renderMarkdown(raw);
                            }
                            target.setAttribute('data-markdown', raw);
                            addAssistantActions(article, payload.message_id, feedbackUrl);
                            if (payload.sources) {
                                addSources(article, payload.sources, payload.message_id);
                            }
                            applyContext(payload.context || {});
                            if (payload.basis && payload.basis !== 'archive') {
                                var basis = document.createElement('p');
                                basis.className = 'chat-basis';
                                basis.textContent = payload.basis === 'mixed'
                                    ? 'Sebagian jawaban memakai pengetahuan umum, terpisah dari isi arsip.'
                                    : 'Jawaban ini tidak memakai dokumen arsip.';
                                article.querySelector('.chat-bubble').appendChild(basis);
                            }
                            if (replaceLast && event === 'done') {
                                var previous = article.previousElementSibling;
                                if (previous && previous.classList.contains('assistant')) {
                                    previous.remove();
                                }
                            }
                            setStatus(event === 'cancelled' ? 'Permintaan dibatalkan.' : '');
                            scrollChat(false);
                        }
                    });
                    return read();
                });
            }
            return read();
        }).catch(function (error) {
            if (error.name !== 'AbortError') {
                target.innerHTML = renderMarkdown(readableError(error));
                setStatus('Permintaan gagal.');
            } else {
                raw += (raw ? '\n\n' : '') + '_Permintaan dibatalkan._';
                target.innerHTML = renderMarkdown(raw);
                setStatus('Permintaan dibatalkan.');
            }
            if (!article.querySelector('.chat-actions')) {
                addAssistantActions(article, null, feedbackUrl);
            }
            setBusy(false);
        });
    }

    if (messages) {
        messages.addEventListener('scroll', function () {
            stickToBottom = nearBottom();
            if (jump) {
                jump.hidden = stickToBottom;
            }
        });
        messages.addEventListener('click', function (event) {
            var cite = event.target.closest('[data-cite]');
            if (cite) {
                var article = cite.closest('.chat-message');
                var sources = article ? article.querySelector('.chat-sources') : null;
                if (sources) {
                    sources.hidden = false;
                    var target = document.getElementById('source-' + article.getAttribute('data-message-id') + '-' + cite.getAttribute('data-cite'));
                    if (target) {
                        target.scrollIntoView({ block: 'nearest' });
                    }
                }
                return;
            }
            var copy = event.target.closest('[data-copy]');
            if (copy) {
                var bubble = copy.closest('.chat-bubble');
                var markdown = bubble ? bubble.querySelector('.chat-md') : null;
                var text = markdown ? (markdown.getAttribute('data-markdown') || markdown.innerText) : '';
                copyText(text.trim()).then(function () {
                    window.ArsipPintar.toast('Jawaban disalin.', 'success');
                }).catch(function () {
                    if (markdown) {
                        var range = document.createRange();
                        range.selectNodeContents(markdown);
                        var selection = window.getSelection();
                        if (selection) {
                            selection.removeAllRanges();
                            selection.addRange(range);
                        }
                    }
                    window.ArsipPintar.toast('Salin otomatis tidak tersedia. Teks sudah dipilih, tekan Ctrl+C.', 'error');
                });
                return;
            }
            var again = event.target.closest('[data-regenerate]');
            if (again) {
                startRegenerate();
                return;
            }
            var feedback = event.target.closest('[data-feedback]');
            if (feedback) {
                var message = feedback.closest('.chat-message');
                var data = new FormData();
                data.append('_csrf', window.ArsipPintar.csrfToken());
                data.append('message_id', message.getAttribute('data-message-id') || '');
                data.append('feedback', feedback.getAttribute('data-feedback') || '');
                fetch(feedback.getAttribute('data-feedback-url'), {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': window.ArsipPintar.csrfToken() },
                    body: data
                }).then(function (response) {
                    return response.json();
                }).then(function (payload) {
                    if (!payload || payload.success === false) {
                        throw new Error((payload && payload.message) || 'Umpan balik gagal disimpan.');
                    }
                    feedback.parentNode.querySelectorAll('[data-feedback]').forEach(function (button) {
                        button.classList.toggle('is-active', button === feedback);
                        button.setAttribute('aria-pressed', button === feedback ? 'true' : 'false');
                    });
                    window.ArsipPintar.toast('Umpan balik disimpan.', 'success');
                }).catch(function () {
                    window.ArsipPintar.toast('Umpan balik gagal disimpan.', 'error');
                });
                return;
            }
            var toggle = event.target.closest('[data-toggle-sources]');
            if (toggle) {
                var box = toggle.closest('.chat-bubble').querySelector('.chat-sources');
                if (box) {
                    box.hidden = !box.hidden;
                }
            }
        });
    }

    if (form && question) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (send && send.disabled) {
                return;
            }
            var text = question.value.trim();
            if (!text) {
                question.focus();
                return;
            }
            var user = createMessage('user');
            user.querySelector('p').textContent = text;
            var data = new FormData(form);
            question.value = '';
            autoResize();
            var titleInput = document.getElementById('chat-title');
            if (titleInput && titleInput.value === 'Percakapan baru') {
                titleInput.value = text.slice(0, 72);
                var activeItem = document.querySelector('.chat-nav-item.is-active .chat-nav-title');
                if (activeItem) {
                    activeItem.textContent = titleInput.value;
                }
                var activeLink = document.querySelector('.chat-nav-item.is-active');
                if (activeLink) {
                    activeLink.setAttribute('data-history-title', titleInput.value.toLowerCase());
                }
            }
            stream(form.getAttribute('data-stream'), data);
        });

        question.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                form.requestSubmit();
            }
        });
        question.addEventListener('input', autoResize);
        autoResize();
    }

    document.querySelectorAll('[data-prompt]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            if (!question) {
                return;
            }
            question.value = chip.getAttribute('data-prompt') || '';
            autoResize();
            question.focus();
        });
    });

    if (historyFilter) {
        historyFilter.addEventListener('input', function () {
            var needle = historyFilter.value.toLowerCase();
            document.querySelectorAll('[data-history-title]').forEach(function (item) {
                item.hidden = needle !== '' && (item.getAttribute('data-history-title') || '').indexOf(needle) === -1;
            });
        });
    }

    var filter = document.getElementById('context-filter');
    if (filter) {
        filter.addEventListener('input', function () {
            var needle = filter.value.toLowerCase();
            document.querySelectorAll('[data-context-title]').forEach(function (label) {
                label.hidden = needle !== '' && (label.getAttribute('data-context-title') || '').indexOf(needle) === -1;
            });
        });
    }

    if (form) {
        form.querySelectorAll('[name="document_ids[]"]').forEach(function (box) {
            box.addEventListener('change', function () {
                var selected = form.querySelector('[name="context_mode"][value="selected"]');
                if (selected && form.querySelector('[name="document_ids[]"]:checked')) {
                    selected.checked = true;
                }
                currentContextLabel();
                persistContext();
            });
        });
        form.querySelectorAll('[name="context_mode"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                var picker = form.querySelector('.chat-doc-picker');
                if (picker) {
                    picker.hidden = radio.value !== 'selected' || !radio.checked;
                    picker.open = radio.value === 'selected' && radio.checked;
                }
                currentContextLabel();
                persistContext();
            });
        });
        currentContextLabel();
    }

    if (cancel) {
        cancel.addEventListener('click', function () {
            if (controller) {
                controller.abort();
            }
        });
    }

    var titleInput = document.getElementById('chat-title');
    var titleSave = document.getElementById('chat-title-save');
    if (titleInput && titleSave) {
        var syncTitleSave = function () {
            titleSave.hidden = titleInput.value.trim() === (titleInput.getAttribute('data-original-title') || '');
        };
        titleInput.addEventListener('input', syncTitleSave);
        syncTitleSave();
    }

    if (jump) {
        jump.addEventListener('click', function () {
            stickToBottom = true;
            scrollChat(true);
        });
    }
    if (sidebarOpen) {
        sidebarOpen.addEventListener('click', function () { setSidebar(true); });
    }
    if (sidebarClose) {
        sidebarClose.addEventListener('click', function () { setSidebar(false); });
    }
    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener('click', function () { setSidebar(false); });
    }

    renderAllMarkdown();
    scrollChat(true);
    if (question) {
        question.focus();
    }
    var main = document.querySelector('.chat-main');
    if (main) {
        main.scrollTop = 0;
    }
})();
