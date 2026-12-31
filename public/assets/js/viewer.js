(function () {
    'use strict';

    var stage = document.getElementById('preview-stage');
    if (!stage) {
        return;
    }

    var kind = stage.getAttribute('data-kind') || stage.getAttribute('data-ext') || '';
    var src = stage.getAttribute('data-src') || '';
    var scale = 1;
    var fitMode = '';
    var rotation = 0;
    var pageNumber = parseInt(stage.getAttribute('data-page') || '1', 10) || 1;
    var pageCount = parseInt(stage.getAttribute('data-pages') || '1', 10) || 1;
    var target = document.getElementById('pdf-canvas') || document.getElementById('image-preview') || document.getElementById('model-canvas');
    var pageLabel = document.getElementById('viewer-page');
    var pdfDoc = null;
    var searchHits = [];

    function applyTransform() {
        if (!target) {
            return;
        }
        var used = fitMode ? 1 : scale;
        target.style.transform = 'scale(' + used + ') rotate(' + rotation + 'deg)';
        if (fitMode === 'width') {
            target.style.width = '100%';
            target.style.height = 'auto';
        } else if (fitMode === 'page') {
            target.style.maxHeight = Math.max(320, stage.clientHeight - 24) + 'px';
            target.style.width = 'auto';
        } else {
            target.style.width = '';
            target.style.maxHeight = '';
        }
    }

    function setPageLabel() {
        if (pageLabel) {
            pageLabel.textContent = String(pageNumber) + ' / ' + String(pdfDoc ? pdfDoc.numPages : pageCount);
        }
    }

    function showError(message) {
        var error = document.getElementById('preview-error');
        if (error) {
            error.hidden = false;
            error.textContent = message;
            return;
        }
        stage.insertAdjacentHTML('beforeend', '<p class="muted">' + message + '</p>');
    }

    document.querySelectorAll('[data-zoom]').forEach(function (button) {
        button.addEventListener('click', function () {
            fitMode = '';
            scale += button.getAttribute('data-zoom') === 'in' ? 0.1 : -0.1;
            scale = Math.max(0.4, Math.min(scale, 3));
            applyTransform();
        });
    });

    document.querySelectorAll('[data-fit]').forEach(function (button) {
        button.addEventListener('click', function () {
            fitMode = button.getAttribute('data-fit') || '';
            scale = 1;
            applyTransform();
            if (kind === 'pdf' && pdfDoc) {
                renderPdf(pageNumber);
            }
        });
    });

    var rotate = document.querySelector('[data-rotate]');
    if (rotate) {
        rotate.addEventListener('click', function () {
            rotation = (rotation + 90) % 360;
            applyTransform();
        });
    }

    var fullscreen = document.querySelector('[data-fullscreen]');
    if (fullscreen) {
        fullscreen.addEventListener('click', function () {
            if (stage.requestFullscreen) {
                stage.requestFullscreen();
            }
        });
    }

    var requestedPage = parseInt(new URLSearchParams(window.location.search).get('page') || '0', 10);
    if (requestedPage > 0) {
        pageNumber = requestedPage;
        var cited = document.getElementById('page-' + requestedPage);
        if (cited) {
            var details = cited.closest('details');
            if (details) {
                details.open = true;
            }
            cited.scrollIntoView({ block: 'center' });
        }
    }

    var image = document.getElementById('image-preview');
    if (image) {
        image.addEventListener('error', function () {
            showError('Gambar tidak dapat ditampilkan. Berkas mungkin rusak atau tidak ditemukan.');
        });
        if (kind === 'tiff') {
            image.src = src + (src.indexOf('?') >= 0 ? '&' : '?') + 'page=' + pageNumber;
        }
    }

    function go(delta) {
        var total = pdfDoc ? pdfDoc.numPages : pageCount;
        var next = Math.min(Math.max(pageNumber + delta, 1), total);
        if (next === pageNumber) {
            return;
        }
        pageNumber = next;
        setPageLabel();
        if (kind === 'pdf' && pdfDoc) {
            renderPdf(pageNumber);
        }
        if (kind === 'tiff' && image) {
            image.src = src + (src.indexOf('?') >= 0 ? '&' : '?') + 'page=' + pageNumber;
        }
        var cited = document.getElementById('page-' + pageNumber);
        if (cited) {
            cited.scrollIntoView({ block: 'center' });
        }
    }

    var prev = document.getElementById('viewer-prev') || document.getElementById('pdf-prev');
    var next = document.getElementById('viewer-next') || document.getElementById('pdf-next');
    if (prev) {
        prev.addEventListener('click', function () { go(-1); });
    }
    if (next) {
        next.addEventListener('click', function () { go(1); });
    }

    function pdfScale(page) {
        var viewport = page.getViewport({ scale: 1 });
        if (fitMode === 'width') {
            return Math.max(0.4, (stage.clientWidth - 32) / viewport.width);
        }
        if (fitMode === 'page') {
            return Math.max(0.4, Math.min((stage.clientWidth - 32) / viewport.width, (stage.clientHeight - 32) / viewport.height));
        }
        return 1.2 * scale;
    }

    function renderPdf(number) {
        pdfDoc.getPage(number).then(function (page) {
            var viewport = page.getViewport({ scale: pdfScale(page) });
            var canvas = document.getElementById('pdf-canvas');
            var context = canvas.getContext('2d');
            canvas.height = viewport.height;
            canvas.width = viewport.width;
            page.render({ canvasContext: context, viewport: viewport });
            pageNumber = number;
            pageCount = pdfDoc.numPages;
            setPageLabel();
        });
    }

    function searchPdf(query) {
        searchHits = [];
        if (!pdfDoc || !query) {
            return;
        }
        var pending = [];
        for (var i = 1; i <= pdfDoc.numPages; i++) {
            pending.push(pdfDoc.getPage(i).then(function (page) {
                return page.getTextContent().then(function (content) {
                    var text = content.items.map(function (item) { return item.str; }).join(' ').toLowerCase();
                    if (text.indexOf(query) !== -1) {
                        searchHits.push(page.pageNumber);
                    }
                });
            }));
        }
        Promise.all(pending).then(function () {
            searchHits.sort(function (a, b) { return a - b; });
            if (searchHits.length === 0) {
                if (window.ArsipPintar) {
                    window.ArsipPintar.toast('Teks tidak ditemukan di PDF.', 'error');
                }
                return;
            }
            pageNumber = searchHits[0];
            renderPdf(pageNumber);
            if (window.ArsipPintar) {
                window.ArsipPintar.toast('Ditemukan di halaman ' + searchHits.join(', '), 'success');
            }
        });
    }

    if (kind === 'pdf' && typeof pdfjsLib !== 'undefined') {
        var scripts = document.querySelectorAll('script[src*="pdf.min.js"]');
        if (scripts[0]) {
            pdfjsLib.GlobalWorkerOptions.workerSrc = scripts[0].src.replace('pdf.min.js', 'pdf.worker.min.js');
        }
        pdfjsLib.getDocument({ url: src, withCredentials: true }).promise.then(function (pdf) {
            pdfDoc = pdf;
            pageCount = pdf.numPages;
            pageNumber = Math.min(Math.max(pageNumber, 1), pdf.numPages);
            renderPdf(pageNumber);
        }).catch(function () {
            showError('PDF tidak dapat ditampilkan. Berkas mungkin rusak. Unduh berkas asli.');
        });
        var search = document.getElementById('pdf-search');
        if (search) {
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    searchPdf(search.value.trim().toLowerCase());
                }
            });
        }
    }

    if (kind === 'model') {
        renderModel();
    }

    function renderModel() {
        var canvas = document.getElementById('model-canvas');
        if (!canvas) {
            return;
        }
        fetch(src, { credentials: 'same-origin' }).then(function (response) {
            if (!response.ok) {
                throw new Error('missing');
            }
            return response.arrayBuffer();
        }).then(function (buffer) {
            var ext = stage.getAttribute('data-ext');
            var triangles = ext === 'obj' ? parseObj(new TextDecoder().decode(buffer)) : parseStl(buffer);
            if (!triangles.length) {
                throw new Error('empty');
            }
            drawTriangles(canvas, triangles);
        }).catch(function () {
            showError('Model tidak dapat digambar. Unduh berkas asli.');
        });
    }

    function parseObj(text) {
        var vertices = [];
        var triangles = [];
        text.split(/\n/).forEach(function (line) {
            var parts = line.trim().split(/\s+/);
            if (parts[0] === 'v' && parts.length >= 4) {
                vertices.push([parseFloat(parts[1]), parseFloat(parts[2]), parseFloat(parts[3])]);
            }
            if (parts[0] === 'f' && parts.length >= 4) {
                var idx = parts.slice(1, 4).map(function (item) { return parseInt(item, 10) - 1; });
                if (vertices[idx[0]] && vertices[idx[1]] && vertices[idx[2]]) {
                    triangles.push([vertices[idx[0]], vertices[idx[1]], vertices[idx[2]]]);
                }
            }
        });
        return triangles.slice(0, 8000);
    }

    function parseStl(buffer) {
        var bytes = new Uint8Array(buffer);
        var text = new TextDecoder().decode(bytes.slice(0, 80));
        if (text.indexOf('solid') === 0 && new TextDecoder().decode(bytes).indexOf('facet') !== -1) {
            return parseAsciiStl(new TextDecoder().decode(bytes));
        }
        if (bytes.length < 84) {
            return [];
        }
        var view = new DataView(buffer);
        var count = view.getUint32(80, true);
        var triangles = [];
        var offset = 84;
        for (var i = 0; i < count && offset + 50 <= bytes.length && i < 8000; i++) {
            offset += 12;
            var tri = [];
            for (var v = 0; v < 3; v++) {
                tri.push([view.getFloat32(offset, true), view.getFloat32(offset + 4, true), view.getFloat32(offset + 8, true)]);
                offset += 12;
            }
            offset += 2;
            triangles.push(tri);
        }
        return triangles;
    }

    function parseAsciiStl(text) {
        var triangles = [];
        var current = [];
        text.split(/\n/).forEach(function (line) {
            var parts = line.trim().split(/\s+/);
            if (parts[0] === 'vertex') {
                current.push([parseFloat(parts[1]), parseFloat(parts[2]), parseFloat(parts[3])]);
                if (current.length === 3) {
                    triangles.push(current);
                    current = [];
                }
            }
        });
        return triangles.slice(0, 8000);
    }

    function drawTriangles(canvas, triangles) {
        var context = canvas.getContext('2d');
        var points = [];
        triangles.forEach(function (tri) {
            tri.forEach(function (p) { points.push(p); });
        });
        var xs = points.map(function (p) { return p[0] - p[2] * 0.4; });
        var ys = points.map(function (p) { return -p[1] + p[2] * 0.3; });
        var minX = Math.min.apply(null, xs);
        var maxX = Math.max.apply(null, xs);
        var minY = Math.min.apply(null, ys);
        var maxY = Math.max.apply(null, ys);
        var spanX = Math.max(0.0001, maxX - minX);
        var spanY = Math.max(0.0001, maxY - minY);
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#F8FAFC';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.strokeStyle = '#1D4ED8';
        triangles.forEach(function (tri) {
            context.beginPath();
            tri.forEach(function (p, index) {
                var x = 20 + ((p[0] - p[2] * 0.4 - minX) / spanX) * (canvas.width - 40);
                var y = 20 + ((-p[1] + p[2] * 0.3 - minY) / spanY) * (canvas.height - 40);
                if (index === 0) {
                    context.moveTo(x, y);
                } else {
                    context.lineTo(x, y);
                }
            });
            context.closePath();
            context.stroke();
        });
    }
})();
