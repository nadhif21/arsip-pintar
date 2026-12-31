(function () {
    'use strict';

    var MAX_SIDE = 1600;
    var MIN_NATIVE_CHARS = 16;
    var PAGE_RETRY = 2;
    var MAX_FILE_BYTES = 25 * 1024 * 1024;

    function csrfHeaders() {
        var headers = {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        };
        var token = window.ArsipPintar && window.ArsipPintar.csrfToken ? window.ArsipPintar.csrfToken() : '';
        if (token) {
            headers['X-CSRF-TOKEN'] = token;
        }
        return headers;
    }

    function requestJson(url, options) {
        options = options || {};
        options.credentials = 'same-origin';
        options.headers = Object.assign(csrfHeaders(), options.headers || {});
        return fetch(url, options).then(function (response) {
            return response.json().then(function (payload) {
                if (!response.ok || payload.success === false) {
                    var error = new Error(payload.message || 'Permintaan OCR gagal.');
                    error.status = response.status;
                    throw error;
                }
                return payload.data !== undefined ? payload.data : payload;
            });
        });
    }

    function fetchBlob(url) {
        return fetch(url, { credentials: 'same-origin' }).then(function (response) {
            if (!response.ok) {
                throw new Error('Dokumen tidak dapat diambil untuk OCR.');
            }
            return response.blob();
        });
    }

    function loadImageFromBlob(blob) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(blob);
            var image = new Image();
            image.onload = function () {
                URL.revokeObjectURL(url);
                resolve(image);
            };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('Gambar tidak dapat dibaca di peramban.'));
            };
            image.src = url;
        });
    }

    function fitSize(width, height) {
        var longest = Math.max(width, height);
        if (longest <= MAX_SIDE) {
            return { width: width, height: height };
        }
        var scale = MAX_SIDE / longest;
        return {
            width: Math.max(1, Math.round(width * scale)),
            height: Math.max(1, Math.round(height * scale))
        };
    }

    function drawToCanvas(source, width, height) {
        var size = fitSize(width, height);
        var canvas = document.createElement('canvas');
        canvas.width = size.width;
        canvas.height = size.height;
        var context = canvas.getContext('2d', { alpha: false });
        if (!context) {
            throw new Error('Canvas tidak tersedia di peramban ini.');
        }
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, size.width, size.height);
        context.drawImage(source, 0, 0, size.width, size.height);
        return canvas;
    }

    function canvasToBlob(canvas) {
        return new Promise(function (resolve, reject) {
            if (!canvas.toBlob) {
                try {
                    var data = canvas.toDataURL('image/png');
                    resolve(data);
                } catch (error) {
                    reject(error);
                }
                return;
            }
            canvas.toBlob(function (blob) {
                if (!blob) {
                    reject(new Error('Halaman tidak dapat disiapkan untuk OCR.'));
                    return;
                }
                resolve(blob);
            }, 'image/png');
        });
    }

    function usefulText(text) {
        return String(text || '').replace(/\s+/g, ' ').trim();
    }

    function BrowserOcr(options) {
        this.options = options || {};
        this.worker = null;
        this.pdf = null;
        this.cancelled = false;
        this.running = false;
        this.heartbeatTimer = null;
    }

    BrowserOcr.prototype.report = function (detail) {
        if (typeof this.options.onProgress === 'function') {
            this.options.onProgress(detail);
        }
    };

    BrowserOcr.prototype.startHeartbeat = function (task) {
        var self = this;
        this.stopHeartbeat();
        this.heartbeatTimer = window.setInterval(function () {
            if (self.cancelled) {
                return;
            }
            requestJson(task.heartbeat_url, {
                method: 'POST',
                body: JSON.stringify({ job_id: task.job_id })
            }).catch(function () {});
        }, 15000);
    };

    BrowserOcr.prototype.stopHeartbeat = function () {
        if (this.heartbeatTimer) {
            window.clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
        }
    };

    BrowserOcr.prototype.ensureWorker = function (task) {
        var self = this;
        if (this.worker) {
            return Promise.resolve(this.worker);
        }
        if (!window.Tesseract || typeof window.Tesseract.createWorker !== 'function') {
            return Promise.reject(new Error('Pustaka Tesseract.js tidak berhasil dimuat.'));
        }
        this.report({ message: 'Menyiapkan mesin OCR.', percent: 8, pagesDone: 0, pagesTotal: task.pages_total });
        return window.Tesseract.createWorker(task.language || 'ind+eng', 1, {
            workerPath: task.assets.worker,
            corePath: task.assets.core,
            langPath: task.assets.lang,
            workerBlobURL: false,
            gzip: false,
            cacheMethod: 'write',
            logger: function (entry) {
                if (!entry || self.cancelled) {
                    return;
                }
                if (entry.status === 'recognizing text' && typeof entry.progress === 'number') {
                    self.report({
                        message: self.currentMessage || 'Membaca teks.',
                        pageProgress: entry.progress
                    });
                }
            }
        }).then(function (worker) {
            self.worker = worker;
            return worker;
        }).catch(function () {
            throw new Error('Worker OCR gagal dimuat. Periksa aset Tesseract.js lokal.');
        });
    };

    BrowserOcr.prototype.recognizeCanvas = function (canvas) {
        var self = this;
        return canvasToBlob(canvas).then(function (image) {
            return self.worker.recognize(image);
        }).then(function (result) {
            var data = result && result.data ? result.data : {};
            return {
                text: usefulText(data.text || ''),
                confidence: typeof data.confidence === 'number' ? data.confidence : null
            };
        });
    };

    BrowserOcr.prototype.openPdf = function (task, blob) {
        var self = this;
        if (!window.pdfjsLib) {
            return Promise.reject(new Error('PDF.js tidak berhasil dimuat.'));
        }
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = task.assets.pdf_worker;
        return blob.arrayBuffer().then(function (buffer) {
            return window.pdfjsLib.getDocument({ data: buffer }).promise;
        }).then(function (pdf) {
            self.pdf = pdf;
            return pdf;
        }).catch(function () {
            throw new Error('PDF rusak atau tidak dapat dibuka.');
        });
    };

    BrowserOcr.prototype.pdfPageText = function (page) {
        return page.getTextContent().then(function (content) {
            var parts = [];
            (content.items || []).forEach(function (item) {
                if (item && item.str) {
                    parts.push(item.str);
                }
            });
            return usefulText(parts.join(' '));
        });
    };

    BrowserOcr.prototype.renderPdfPage = function (page) {
        var viewport = page.getViewport({ scale: 1 });
        var longest = Math.max(viewport.width, viewport.height);
        var scale = longest > 0 ? Math.min(2, MAX_SIDE / longest) : 1;
        if (longest * scale < 1200 && longest > 0) {
            scale = Math.min(2.5, 1200 / longest);
        }
        var scaled = page.getViewport({ scale: scale });
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(scaled.width));
        canvas.height = Math.max(1, Math.round(scaled.height));
        var context = canvas.getContext('2d', { alpha: false });
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        return page.render({ canvasContext: context, viewport: scaled }).promise.then(function () {
            return canvas;
        });
    };

    BrowserOcr.prototype.processImageBlob = function (blob) {
        var self = this;
        return loadImageFromBlob(blob).then(function (image) {
            var canvas = drawToCanvas(image, image.naturalWidth || image.width, image.naturalHeight || image.height);
            return self.recognizeCanvas(canvas).then(function (result) {
                canvas.width = 0;
                canvas.height = 0;
                return result;
            });
        });
    };

    BrowserOcr.prototype.savePage = function (task, payload) {
        payload.job_id = task.job_id;
        return requestJson(task.page_url, {
            method: 'POST',
            body: JSON.stringify(payload)
        });
    };

    BrowserOcr.prototype.processOnePage = function (task, pageNumber, blob) {
        var self = this;
        var extension = String(task.extension || '').toLowerCase();
        var total = task.pages_total || 1;
        this.currentMessage = 'Membaca halaman ' + pageNumber + ' dari ' + total + '.';
        this.report({
            message: this.currentMessage,
            pagesDone: pageNumber - 1,
            pagesTotal: total,
            percent: Math.round(((pageNumber - 1) / total) * 70) + 15
        });

        var work;
        if (extension === 'pdf') {
            work = this.pdf.getPage(pageNumber).then(function (page) {
                return self.pdfPageText(page).then(function (text) {
                    if (text.length >= MIN_NATIVE_CHARS) {
                        if (typeof page.cleanup === 'function') {
                            page.cleanup();
                        }
                        return { text: text, confidence: null, source: 'native' };
                    }
                    return self.ensureWorker(task).then(function () {
                        return self.renderPdfPage(page);
                    }).then(function (canvas) {
                        return self.recognizeCanvas(canvas).then(function (result) {
                            canvas.width = 0;
                            canvas.height = 0;
                            if (typeof page.cleanup === 'function') {
                                page.cleanup();
                            }
                            result.source = 'ocr';
                            return result;
                        });
                    });
                });
            });
        } else if (extension === 'tif' || extension === 'tiff') {
            work = this.ensureWorker(task).then(function () {
                return fetchBlob(task.raster_url + '/' + pageNumber);
            }).then(function (pageBlob) {
                return self.processImageBlob(pageBlob);
            }).then(function (result) {
                result.source = 'ocr';
                return result;
            });
        } else {
            work = this.ensureWorker(task).then(function () {
                return self.processImageBlob(blob);
            }).then(function (result) {
                result.source = 'ocr';
                return result;
            });
        }

        return work.then(function (result) {
            self.report({
                message: 'Menyimpan hasil OCR halaman ' + pageNumber + '.',
                pagesDone: pageNumber - 1,
                pagesTotal: total
            });
            return self.savePage(task, {
                page_number: pageNumber,
                text: result.text || '',
                confidence: result.confidence,
                source: result.source || 'ocr'
            });
        }).then(function () {
            self.report({
                message: 'OCR halaman ' + pageNumber + ' selesai.',
                pagesDone: pageNumber,
                pagesTotal: total,
                percent: Math.round((pageNumber / total) * 70) + 15
            });
        });
    };

    BrowserOcr.prototype.runPageWithRetry = function (task, pageNumber, blob) {
        var self = this;
        var attempt = 0;
        function attemptOnce() {
            if (self.cancelled) {
                return Promise.reject(new Error('OCR dibatalkan.'));
            }
            attempt += 1;
            return self.processOnePage(task, pageNumber, blob).catch(function (error) {
                if (self.cancelled) {
                    throw error;
                }
                if (attempt <= PAGE_RETRY) {
                    self.report({
                        message: 'Mencoba ulang halaman ' + pageNumber + ' (' + attempt + '/' + PAGE_RETRY + ').',
                        pagesTotal: task.pages_total
                    });
                    return attemptOnce();
                }
                return self.savePage(task, {
                    page_number: pageNumber,
                    text: '',
                    failed: true,
                    retry: true
                }).then(function () {
                    throw error;
                });
            });
        }
        return attemptOnce();
    };

    BrowserOcr.prototype.release = function () {
        var self = this;
        this.stopHeartbeat();
        var tasks = [];
        if (this.worker) {
            tasks.push(this.worker.terminate().catch(function () {}));
            this.worker = null;
        }
        if (this.pdf) {
            tasks.push(this.pdf.destroy().catch(function () {}));
            this.pdf = null;
        }
        return Promise.all(tasks).then(function () {
            self.running = false;
        });
    };

    BrowserOcr.prototype.cancel = function () {
        this.cancelled = true;
        return this.release();
    };

    BrowserOcr.prototype.run = function (task) {
        var self = this;
        if (this.running) {
            return Promise.resolve();
        }
        if (!task || !task.needed || !task.can_run) {
            return Promise.resolve();
        }
        this.cancelled = false;
        this.running = true;
        this.startHeartbeat(task);
        this.report({ message: 'Menyiapkan dokumen.', percent: 10, pagesDone: task.pages_done, pagesTotal: task.pages_total });

        return fetchBlob(task.file_url).then(function (blob) {
            if (blob.size > MAX_FILE_BYTES) {
                throw new Error('Dokumen terlalu besar untuk OCR di peramban.');
            }
            var extension = String(task.extension || '').toLowerCase();
            var ready = Promise.resolve(task);
            if (extension === 'pdf') {
                ready = self.openPdf(task, blob).then(function (pdf) {
                    return requestJson(task.prepare_url, {
                        method: 'POST',
                        body: JSON.stringify({ job_id: task.job_id, page_count: pdf.numPages })
                    });
                });
            } else if (extension === 'tif' || extension === 'tiff') {
                ready = Promise.resolve(task);
            }
            return ready.then(function (prepared) {
                task = prepared.pages_pending ? prepared : task;
                var pending = (task.pages_pending || []).slice();
                var chain = Promise.resolve();
                pending.forEach(function (pageNumber) {
                    chain = chain.then(function () {
                        return self.runPageWithRetry(task, pageNumber, blob);
                    });
                });
                return chain.then(function () {
                    if (self.cancelled) {
                        throw new Error('OCR dibatalkan.');
                    }
                    self.report({ message: 'Menyimpan hasil OCR.', percent: 88, pagesDone: task.pages_total, pagesTotal: task.pages_total });
                    return requestJson(task.complete_url, {
                        method: 'POST',
                        body: JSON.stringify({ job_id: task.job_id })
                    });
                });
            });
        }).then(function (result) {
            return self.release().then(function () {
                return result;
            });
        }).catch(function (error) {
            return self.release().then(function () {
                throw error;
            });
        });
    };

    window.ArsipPintar = window.ArsipPintar || {};
    window.ArsipPintar.BrowserOcr = BrowserOcr;
})();
