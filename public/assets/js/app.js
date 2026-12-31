(function () {
    'use strict';

    window.ArsipPintar = window.ArsipPintar || {};

    window.ArsipPintar.csrfToken = function () {
        var field = document.querySelector('input[name="_csrf"]');
        return field ? field.value : '';
    };

    window.ArsipPintar.request = function (url, options) {
        options = options || {};
        options.headers = options.headers || {};
        options.headers['X-Requested-With'] = 'XMLHttpRequest';
        options.headers['Accept'] = 'application/json';
        var token = window.ArsipPintar.csrfToken();
        if (token) {
            options.headers['X-CSRF-TOKEN'] = token;
        }
        return fetch(url, options);
    };

    var iconPaths = {
        copy: '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'refresh-cw': '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'thumbs-up': '<path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/>',
        'thumbs-down': '<path d="M17 14V2"/><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"/>',
        'file-search': '<path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M4.268 21a2 2 0 0 0 1.727 1H18a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v3"/><path d="m9 18-1.5-1.5"/><circle cx="5" cy="14" r="3"/>',
        eye: '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'clipboard-check': '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'x-circle': '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'chevron-down': '<path d="m6 9 6 6 6-6"/>',
        'chevron-right': '<path d="m9 18 6-6-6-6"/>'
    };
    window.ArsipPintar.icon = function (name) {
        var inner = iconPaths[name] || '';
        return '<svg class="icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>';
    };

    function loadingLabel(button) {
        if (button.getAttribute('data-loading-label')) {
            return button.getAttribute('data-loading-label');
        }
        var text = (button.textContent || '').trim();
        if (/^simpan/i.test(text) || /menyimpan/i.test(text)) return 'Menyimpan...';
        if (/unggah/i.test(text)) return 'Mengunggah...';
        if (/proses ulang|analisis|pemindaian|memproses/i.test(text)) return 'Memproses...';
        if (/pulihkan/i.test(text)) return 'Memulihkan...';
        if (/cari/i.test(text)) return 'Mencari...';
        if (/masuk/i.test(text)) return 'Memeriksa...';
        if (/batal/i.test(text)) return 'Membatalkan...';
        return text ? text + '...' : 'Memproses...';
    }

    window.ArsipPintar.setButtonLoading = function (button, loading) {
        if (!button) {
            return;
        }
        if (loading) {
            if (!button.getAttribute('data-original-html')) {
                button.setAttribute('data-original-html', button.innerHTML);
            }
            var originalWidth = button.getBoundingClientRect().width;
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
            button.disabled = true;
            var label = loadingLabel(button);
            if (button.querySelector('span')) {
                button.querySelector('span').textContent = label;
            } else if (!button.classList.contains('icon-btn')) {
                button.textContent = label;
            }
            button.style.minWidth = Math.ceil(Math.max(originalWidth, button.getBoundingClientRect().width)) + 'px';
            return;
        }
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
        button.disabled = false;
        button.style.minWidth = '';
        if (button.getAttribute('data-original-html')) {
            button.innerHTML = button.getAttribute('data-original-html');
            button.removeAttribute('data-original-html');
        }
    };

    window.ArsipPintar.toast = function (message, type) {
        var toast = document.getElementById('toast');
        if (!toast || !message) {
            return;
        }
        toast.hidden = false;
        toast.className = 'toast' + (type ? ' toast-' + type : '');
        toast.textContent = message;
        window.clearTimeout(window.ArsipPintar._toastTimer);
        window.ArsipPintar._toastTimer = window.setTimeout(function () {
            toast.hidden = true;
        }, 3200);
    };

    var shell = document.getElementById('app-shell');
    var toggle = document.getElementById('sidebar-toggle');
    var collapse = document.getElementById('sidebar-collapse');
    if (shell && window.localStorage.getItem('ap-sidebar-collapsed') === '1') {
        shell.classList.add('sidebar-collapsed');
    }
    if (toggle && shell) {
        toggle.addEventListener('click', function () {
            shell.classList.toggle('sidebar-open');
        });
    }
    var backdrop = document.getElementById('sidebar-backdrop');
    if (backdrop && shell) {
        backdrop.addEventListener('click', function () {
            shell.classList.remove('sidebar-open');
        });
    }
    if (collapse && shell) {
        collapse.addEventListener('click', function () {
            shell.classList.toggle('sidebar-collapsed');
            window.localStorage.setItem('ap-sidebar-collapsed', shell.classList.contains('sidebar-collapsed') ? '1' : '0');
        });
    }

    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!input) {
                return;
            }
            var visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            button.setAttribute('data-tooltip', visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        });
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        if (form.getAttribute('data-submitting') === '1') {
            event.preventDefault();
            return;
        }
        if (form.hasAttribute('data-confirm') && form.getAttribute('data-confirmed') !== '1') {
            return;
        }
        var submitter = event.submitter || form.querySelector('[type="submit"]');
        if (submitter && !form.hasAttribute('data-no-loading')) {
            form.setAttribute('data-submitting', '1');
            window.ArsipPintar.setButtonLoading(submitter, true);
        }
    });

    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
            form.removeAttribute('data-submitting');
            var submitter = form.querySelector('[type="submit"]');
            window.ArsipPintar.setButtonLoading(submitter, false);
        });
    });

    var dialog = document.getElementById('confirm-dialog');
    var confirmMessage = document.getElementById('confirm-message');
    var pendingForm = null;
    function closeDialog() {
        if (dialog) {
            dialog.hidden = true;
        }
        pendingForm = null;
    }
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
            return;
        }
        if (form.getAttribute('data-confirmed') === '1') {
            return;
        }
        event.preventDefault();
        pendingForm = form;
        if (confirmMessage) {
            confirmMessage.textContent = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
        }
        if (okBtn) {
            var danger = !!form.querySelector('.btn-danger');
            okBtn.className = danger ? 'btn btn-danger' : 'btn btn-primary';
            okBtn.textContent = danger ? 'Ya, lanjutkan' : 'Ya';
        }
        if (dialog) {
            dialog.hidden = false;
        }
    });
    var cancelBtn = document.getElementById('confirm-cancel');
    var okBtn = document.getElementById('confirm-ok');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', closeDialog);
    }
    if (okBtn) {
        okBtn.addEventListener('click', function () {
            if (!pendingForm) {
                return;
            }
            pendingForm.setAttribute('data-confirmed', '1');
            if (typeof pendingForm.requestSubmit === 'function') {
                pendingForm.requestSubmit();
            } else {
                pendingForm.submit();
            }
        });
    }
    if (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                closeDialog();
            }
        });
    }

    document.querySelectorAll('.alert-success').forEach(function (alert) {
        window.ArsipPintar.toast(alert.textContent.trim(), 'success');
        alert.hidden = true;
    });
    document.querySelectorAll('.alert-error').forEach(function (alert) {
        window.ArsipPintar.toast(alert.textContent.trim(), 'error');
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDialog();
            if (shell) {
                shell.classList.remove('sidebar-open');
            }
        }
    });

    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('[data-count]').forEach(function (node) {
        var target = parseInt(node.getAttribute('data-count') || '0', 10);
        if (reduce || Number.isNaN(target)) {
            node.textContent = String(target);
            return;
        }
        var start = 0;
        var started = performance.now();
        function tick(now) {
            var progress = Math.min((now - started) / 400, 1);
            node.textContent = String(Math.round(start + (target - start) * progress));
            if (progress < 1) {
                requestAnimationFrame(tick);
            }
        }
        requestAnimationFrame(tick);
    });

    document.querySelectorAll('[data-bar]').forEach(function (bar) {
        var value = bar.getAttribute('data-bar') || '0';
        requestAnimationFrame(function () {
            bar.style.width = value + '%';
        });
    });

    var dropzone = document.getElementById('dropzone');
    var fileInput = document.getElementById('file-input');
    var queue = document.getElementById('upload-queue');
    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                dropzone.classList.add('is-active');
            });
        });
        ['dragleave', 'drop'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                dropzone.classList.remove('is-active');
            });
        });
        dropzone.addEventListener('drop', function (event) {
            fileInput.files = event.dataTransfer.files;
            renderQueue();
        });
        dropzone.addEventListener('click', function (event) {
            if (event.target.closest('button') || event.target.closest('input')) {
                return;
            }
            fileInput.click();
        });
        fileInput.addEventListener('change', renderQueue);
        var pick = document.getElementById('pick-file');
        if (pick) {
            pick.addEventListener('click', function () {
                fileInput.click();
            });
        }
    }

    function renderQueue() {
        if (!queue || !fileInput) {
            return;
        }
        queue.innerHTML = '';
        Array.prototype.forEach.call(fileInput.files, function (file) {
            var item = document.createElement('div');
            item.className = 'upload-file';
            var name = document.createElement('strong');
            name.textContent = file.name;
            var size = document.createElement('span');
            size.className = 'muted';
            size.textContent = (file.size / 1024).toFixed(1).replace('.', ',') + ' KB';
            item.appendChild(name);
            item.appendChild(size);
            queue.appendChild(item);
        });
    }

    var bulkBar = document.getElementById('bulk-bar');
    var bulkCount = document.getElementById('bulk-count');
    var selectAll = document.getElementById('select-all');
    function selectedItems() {
        return Array.prototype.filter.call(document.querySelectorAll('[data-select-item]'), function (input) {
            return input.checked;
        });
    }
    function syncBulk() {
        if (!bulkBar) {
            return;
        }
        var count = selectedItems().length;
        bulkBar.hidden = count === 0;
        if (bulkCount) {
            bulkCount.textContent = count + ' dipilih';
        }
    }
    document.querySelectorAll('[data-select-item]').forEach(function (input) {
        input.addEventListener('change', syncBulk);
    });
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('[data-select-item]').forEach(function (input) {
                input.checked = selectAll.checked;
            });
            syncBulk();
        });
    }
    syncBulk();

    document.querySelectorAll('.file-picker input[type="file"]').forEach(function (input) {
        input.addEventListener('change', function () {
            var label = input.parentElement && input.parentElement.querySelector('[data-file-name]');
            if (!label) {
                return;
            }
            label.textContent = input.files && input.files[0] ? input.files[0].name : 'Belum ada berkas';
        });
    });

    var contextFilter = document.getElementById('context-filter');
    if (contextFilter) {
        contextFilter.addEventListener('input', function () {
            var query = contextFilter.value.trim().toLowerCase();
            document.querySelectorAll('[data-context-title]').forEach(function (label) {
                var title = label.getAttribute('data-context-title') || '';
                label.hidden = query !== '' && title.indexOf(query) === -1;
            });
        });
    }
})();
