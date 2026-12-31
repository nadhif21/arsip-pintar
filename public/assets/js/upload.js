(function () {
    'use strict';

    var form = document.getElementById('upload-form');
    if (!form) {
        return;
    }

    var wrap = document.getElementById('upload-progress-wrap');
    var progress = document.getElementById('upload-progress');
    var fill = document.getElementById('upload-progress-fill');
    var busy = false;

    function resetSubmit(submit) {
        busy = false;
        if (submit && window.ArsipPintar && window.ArsipPintar.setButtonLoading) {
            window.ArsipPintar.setButtonLoading(submit, false);
        } else if (submit) {
            submit.classList.remove('is-loading');
            submit.disabled = false;
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) {
            return;
        }
        var submit = form.querySelector('[type="submit"]');
        busy = true;
        if (submit && window.ArsipPintar && window.ArsipPintar.setButtonLoading) {
            window.ArsipPintar.setButtonLoading(submit, true);
        } else if (submit) {
            submit.classList.add('is-loading');
            submit.disabled = true;
        }
        var data = new FormData(form);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.timeout = 180000;
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('Accept', 'application/json');
        if (window.ArsipPintar && window.ArsipPintar.csrfToken) {
            xhr.setRequestHeader('X-CSRF-TOKEN', window.ArsipPintar.csrfToken());
        }
        xhr.upload.addEventListener('progress', function (evt) {
            if (!evt.lengthComputable) {
                return;
            }
            var pct = Math.round((evt.loaded / evt.total) * 100);
            if (wrap) {
                wrap.hidden = false;
            }
            if (progress) {
                progress.textContent = 'Mengunggah ' + pct + '%';
            }
            if (fill) {
                fill.style.width = pct + '%';
            }
        });
        xhr.onload = function () {
            var payload = null;
            try {
                payload = JSON.parse(xhr.responseText);
            } catch (error) {
                payload = null;
            }
            if (payload && payload.redirect) {
                if (progress) {
                    progress.textContent = 'Berkas tersimpan. Menyiapkan pemrosesan…';
                }
                window.location.href = payload.redirect;
                return;
            }
            var text = (payload && payload.message) ? payload.message : 'Unggahan gagal. Periksa format dan ukuran berkas.';
            if (window.ArsipPintar) {
                window.ArsipPintar.toast(text, 'error');
            }
            if (progress) {
                progress.textContent = text;
            }
            resetSubmit(submit);
        };
        function connectionIssue() {
            var text = 'Koneksi terputus atau habis waktu. Jangan unggah ulang sebelum memeriksa daftar pemrosesan, karena berkas mungkin sudah tersimpan.';
            if (window.ArsipPintar) {
                window.ArsipPintar.toast(text, 'error');
            }
            if (progress) {
                progress.textContent = text;
            }
            if (wrap) {
                wrap.hidden = false;
            }
            resetSubmit(submit);
        }
        xhr.onerror = connectionIssue;
        xhr.ontimeout = connectionIssue;
        xhr.send(data);
    });
})();
