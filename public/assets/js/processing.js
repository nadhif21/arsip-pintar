(function () {
    'use strict';

    var panel = document.getElementById('processing-panel');
    if (!panel) {
        return;
    }

    var message = document.getElementById('processing-message');
    var hint = document.getElementById('processing-hint');
    var fill = document.getElementById('processing-progress');
    var statusBox = document.getElementById('processing-status');
    var actions = document.getElementById('processing-actions');
    var recovery = document.getElementById('processing-recovery');
    var retry = document.getElementById('processing-retry');
    var order = ['uploaded', 'validating', 'extracting', 'ocr_processing', 'analyzing', 'metadata_generated', 'indexing', 'completed'];
    var failures = 0;
    var stopped = false;

    function csrfField() {
        var token = window.ArsipPintar && window.ArsipPintar.csrfToken ? window.ArsipPintar.csrfToken() : '';
        return '<input type="hidden" name="_csrf" value="' + token.replace(/"/g, '&quot;') + '">';
    }

    function paint(status) {
        var current = order.indexOf(status);
        panel.querySelectorAll('[data-stage]').forEach(function (item) {
            var index = order.indexOf(item.getAttribute('data-stage'));
            item.classList.toggle('is-done', current > index || status === 'completed');
            item.classList.toggle('is-active', item.getAttribute('data-stage') === status);
        });
        if (fill) {
            var pct = status === 'failed' || status === 'cancelled' ? 100 : Math.max(8, Math.round(((Math.max(current, 0) + 1) / order.length) * 100));
            fill.style.width = pct + '%';
        }
        panel.setAttribute('data-status', status);
    }

    function icon(name) {
        return window.ArsipPintar && window.ArsipPintar.icon ? window.ArsipPintar.icon(name) : '';
    }

    function renderActions(ui) {
        if (!actions || !ui) {
            return;
        }
        var documentUrl = panel.getAttribute('data-document-url');
        var reviewUrl = panel.getAttribute('data-review-url');
        var html = '';
        if (ui.condition === 'review') {
            html = '<a class="btn btn-primary" href="' + reviewUrl + '">' + icon('clipboard-check') + '<span>Tinjau hasil</span></a>'
                + '<a class="btn btn-outline" href="' + documentUrl + '">' + icon('eye') + '<span>Lihat dokumen</span></a>';
        } else if (ui.condition === 'done') {
            html = '<a class="btn btn-primary" href="' + documentUrl + '">' + icon('eye') + '<span>Lihat dokumen</span></a>';
        } else if (ui.condition === 'reprocess') {
            html = '<form method="post" action="' + panel.getAttribute('data-resume-url') + '">'
                + csrfField()
                + '<button class="btn btn-primary" type="submit" data-loading-label="Memproses...">' + icon('refresh-cw') + '<span>Proses ulang</span></button></form>'
                + '<a class="btn btn-outline" href="' + documentUrl + '">' + icon('eye') + '<span>Lihat dokumen</span></a>';
        } else {
            html = '<a class="btn btn-outline" href="' + documentUrl + '">' + icon('eye') + '<span>Lihat dokumen</span></a>';
            if (ui.can_cancel) {
                html += '<form method="post" action="' + panel.getAttribute('data-cancel-url') + '" data-confirm="Batalkan proses dokumen ini?">'
                    + csrfField()
                    + '<button class="btn btn-danger" type="submit" data-loading-label="Membatalkan...">' + icon('x-circle') + '<span>Batalkan proses</span></button></form>';
            }
        }
        actions.innerHTML = html;
        panel.setAttribute('data-condition', ui.condition || '');
    }

    function applyUi(ui, backendStatus) {
        if (!ui) {
            return;
        }
        if (statusBox) {
            var badgeClass = ui.condition === 'done' ? 'badge-success' : (ui.condition === 'review' ? 'badge-warning' : (ui.condition === 'reprocess' ? 'badge-error' : 'badge-info'));
            statusBox.innerHTML = '<span class="badge ' + badgeClass + '">' + (ui.status_label || '') + '</span>';
        }
        if (message) {
            message.textContent = ui.message || '';
        }
        if (hint) {
            hint.hidden = !ui.hint;
            hint.textContent = ui.hint || '';
        }
        paint(backendStatus || 'uploaded');
        renderActions(ui);
    }

    function finishIfSettled(ui) {
        if (!ui) {
            return false;
        }
        if (ui.condition === 'done' || ui.condition === 'review' || ui.condition === 'reprocess') {
            stopped = true;
            if (recovery) {
                recovery.hidden = true;
            }
            return true;
        }
        return false;
    }

    function poll() {
        if (stopped) {
            return;
        }
        var controller = window.AbortController ? new AbortController() : null;
        var timer = window.setTimeout(function () {
            if (controller) {
                controller.abort();
            }
        }, 15000);
        fetch(panel.getAttribute('data-status-url'), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: controller ? controller.signal : undefined
        }).then(function (response) {
            return response.json();
        }).then(function (payload) {
            window.clearTimeout(timer);
            failures = 0;
            if (recovery) {
                recovery.hidden = true;
            }
            var data = payload.data || {};
            applyUi(data.ui || null, data.status || 'uploaded');
            if (finishIfSettled(data.ui)) {
                if (window.ArsipPintar && data.ui && data.ui.condition === 'review') {
                    window.ArsipPintar.toast('Hasil analisis siap diperiksa.', 'success');
                }
                return;
            }
            window.setTimeout(poll, 2000);
        }).catch(function () {
            window.clearTimeout(timer);
            failures += 1;
            if (failures >= 4 && recovery) {
                recovery.hidden = false;
            }
            window.setTimeout(poll, 3000);
        });
    }

    if (retry) {
        retry.addEventListener('click', function () {
            failures = 0;
            if (recovery) {
                recovery.hidden = true;
            }
            poll();
        });
    }

    var initial = panel.getAttribute('data-status') || 'uploaded';
    paint(initial);
    var condition = panel.getAttribute('data-condition') || 'waiting';
    if (condition === 'done' || condition === 'review' || condition === 'reprocess') {
        return;
    }
    poll();
})();
