(function () {
    'use strict';

    var root = document.getElementById('processing-batch');
    if (!root) {
        return;
    }

    var order = { uploaded: 12, validating: 25, extracting: 38, ocr_processing: 50, analyzing: 62, metadata_generated: 75, indexing: 88, completed: 100, failed: 100, cancelled: 0 };

    function paint(row, data) {
        var ui = data.ui || {};
        var statusCell = row.querySelector('.js-status');
        var message = row.querySelector('.js-message');
        var bar = row.querySelector('.js-bar');
        var actions = row.querySelector('.js-actions');
        if (statusCell) {
            var badgeClass = ui.condition === 'done' ? 'badge-success' : (ui.condition === 'review' ? 'badge-warning' : (ui.condition === 'reprocess' ? 'badge-error' : 'badge-info'));
            statusCell.innerHTML = '<span class="badge ' + badgeClass + '"></span>';
            statusCell.firstChild.textContent = ui.status_label || data.status || '';
        }
        if (message) {
            message.textContent = ui.message || data.message || '';
        }
        if (bar) {
            bar.style.width = (order[data.status] || 8) + '%';
        }
        if (actions && ui.condition) {
            var documentUrl = (row.querySelector('.doc-title') || {}).href || '';
            var href = documentUrl;
            var label = 'Lihat dokumen';
            var primary = false;
            if (ui.condition === 'review') {
                href = documentUrl + '/review';
                label = 'Tinjau hasil';
                primary = true;
            } else if (ui.condition === 'reprocess' || ui.condition === 'waiting' || ui.condition === 'processing') {
                href = documentUrl + '/processing';
                label = ui.condition === 'reprocess' ? 'Proses ulang' : 'Lihat proses';
                primary = ui.condition === 'reprocess';
            }
            var iconName = label === 'Tinjau hasil' ? 'clipboard-check' : (label === 'Proses ulang' || label === 'Lihat proses' ? 'refresh-cw' : 'eye');
            var iconHtml = window.ArsipPintar && window.ArsipPintar.icon ? window.ArsipPintar.icon(iconName) : '';
            actions.innerHTML = '<a class="btn btn-sm' + (primary ? ' btn-primary' : ' btn-outline') + '" href="' + href + '">' + iconHtml + '<span>' + label + '</span></a>';
        }
    }

    function pollRow(row) {
        var url = row.getAttribute('data-status-url');
        if (!url) {
            return Promise.resolve(true);
        }
        return fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        }).then(function (payload) {
            var data = payload.data || {};
            paint(row, data);
            var condition = (data.ui && data.ui.condition) || '';
            return condition === 'done' || condition === 'review' || condition === 'reprocess';
        }).catch(function () {
            return false;
        });
    }

    function tick() {
        var rows = Array.prototype.slice.call(root.querySelectorAll('[data-status-url]'));
        Promise.all(rows.map(pollRow)).then(function (states) {
            var pending = states.some(function (done) { return !done; });
            if (pending) {
                window.setTimeout(tick, 2500);
            }
        });
    }

    tick();
})();
