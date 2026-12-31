<div class="chat-app" id="chat-app">
    <aside class="chat-sidebar" id="chat-sidebar">
        <div class="chat-sidebar-head">
            <div>
                <p class="chat-kicker">Riwayat</p>
                <h2>Percakapan</h2>
            </div>
            <button class="icon-btn chat-sidebar-close" type="button" id="chat-sidebar-close" aria-label="Tutup daftar percakapan" data-tooltip="Tutup daftar percakapan">
                <?= icon('x') ?>
            </button>
        </div>
        <form method="post" action="<?= e(url('/ai/chat')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="title" value="Percakapan baru">
            <button class="btn btn-primary chat-new" type="submit">
                <?= icon('plus') ?>
                <span>Percakapan baru</span>
            </button>
        </form>
        <label class="chat-search">
            <?= icon('search') ?>
            <input type="search" id="chat-history-filter" placeholder="Cari percakapan" autocomplete="off">
        </label>
        <nav class="chat-nav" id="chat-nav" aria-label="Daftar percakapan">
            <?php if ($conversations === []): ?>
                <p class="muted chat-nav-empty">Belum ada percakapan.</p>
            <?php endif; ?>
            <?php foreach ($conversations as $conversation): ?>
                <a href="<?= e(url('/ai/chat/' . $conversation['id'])) ?>"
                   class="chat-nav-item<?= ($current['id'] ?? null) == $conversation['id'] ? ' is-active' : '' ?>"
                   data-history-title="<?= e(mb_strtolower((string) $conversation['title'])) ?>">
                    <span class="chat-nav-title"><?= e($conversation['title']) ?></span>
                    <span class="chat-nav-meta"><?= e(date('d M H:i', strtotime((string) $conversation['updated_at']))) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <div class="chat-sidebar-backdrop" id="chat-sidebar-backdrop" hidden></div>

    <section class="chat-main">
        <?php if ($current === null): ?>
            <header class="chat-header">
                <button class="icon-btn" type="button" id="chat-sidebar-open" aria-label="Buka daftar percakapan" data-tooltip="Buka daftar percakapan">
                    <?= icon('messages-square') ?>
                </button>
                <div class="chat-identity">
                    <p class="chat-kicker">Arsip Pintar AI</p>
                    <h1 class="chat-blank-title">Asisten analisis dokumen</h1>
                </div>
            </header>
            <div class="chat-blank">
                <?= icon('sparkles') ?>
                <h1>Arsip Pintar AI</h1>
                <p>Asisten analisis dokumen. Buat percakapan untuk bertanya berdasarkan arsip yang dapat Anda akses.</p>
                <form method="post" action="<?= e(url('/ai/chat')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="title" value="Percakapan baru">
                    <button class="btn btn-primary" type="submit"><?= icon('plus') ?><span>Mulai percakapan</span></button>
                </form>
            </div>
        <?php else: ?>
            <header class="chat-header">
                <button class="icon-btn" type="button" id="chat-sidebar-open" aria-label="Buka daftar percakapan" data-tooltip="Buka daftar percakapan">
                    <?= icon('messages-square') ?>
                </button>
                <div class="chat-identity">
                    <p class="chat-kicker">Arsip Pintar AI</p>
                    <form class="chat-title-form" method="post" action="<?= e(url('/ai/chat/' . $current['id'] . '/rename')) ?>">
                        <?= csrf_field() ?>
                        <input type="text" name="title" id="chat-title" value="<?= e($current['title']) ?>" aria-label="Judul percakapan" data-original-title="<?= e($current['title']) ?>">
                        <button class="btn btn-secondary btn-sm" type="submit" id="chat-title-save" hidden data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan perubahan</span></button>
                    </form>
                </div>
                <div class="chat-header-actions">
                    <details class="action-menu">
                        <summary class="btn btn-ghost btn-sm" aria-label="Tindakan percakapan"><?= icon('more-horizontal') ?><span>Tindakan lain</span></summary>
                        <div class="action-menu-panel">
                            <form method="post" action="<?= e(url('/ai/chat/' . $current['id'] . '/clear')) ?>" data-confirm="Kosongkan percakapan ini?">
                                <?= csrf_field() ?>
                                <button class="btn btn-ghost btn-sm" type="submit">Kosongkan</button>
                            </form>
                            <form method="post" action="<?= e(url('/ai/chat/' . $current['id'] . '/delete')) ?>" data-confirm="Hapus percakapan ini?">
                                <?= csrf_field() ?>
                                <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash-2') ?><span>Hapus percakapan</span></button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <div class="chat-context" id="chat-context">
                <?= icon('shield') ?>
                <span id="chat-context-label"><?= e((string) ($scope['label'] ?? 'Mencari di: Seluruh Arsip')) ?></span>
            </div>

            <div class="chat-messages" id="chat-messages">
                <?php if ($messages === []): ?>
                    <div class="chat-empty" id="chat-empty">
                        <h3>Siap membantu menelaah arsip</h3>
                        <p>Pilih konteks, lalu ajukan pertanyaan. Jawaban memakai sumber halaman jika tersedia.</p>
                        <div class="chip-row">
                            <button class="chip" type="button" data-prompt="Ringkas dokumen ini">Ringkas dokumen ini</button>
                            <button class="chip" type="button" data-prompt="Sebutkan nomor dan tanggal dokumen">Nomor dan tanggal</button>
                            <button class="chip" type="button" data-prompt="Cari informasi penting di seluruh arsip">Cari di seluruh arsip</button>
                        </div>
                    </div>
                <?php endif; ?>
                <?php
                $lastAssistantId = 0;
                foreach ($messages as $historyMessage) {
                    if (($historyMessage['role'] ?? '') === 'assistant') {
                        $lastAssistantId = (int) $historyMessage['id'];
                    }
                }
                ?>
                <?php foreach ($messages as $message): ?>
                    <article class="chat-message <?= e($message['role']) ?>" data-message-id="<?= (int) $message['id'] ?>">
                        <div class="chat-avatar" aria-hidden="true"><?= $message['role'] === 'user' ? 'Anda' : 'AI' ?></div>
                        <div class="chat-bubble">
                            <?php if ($message['role'] === 'assistant'): ?>
                                <div class="chat-md" data-markdown="<?= e((string) $message['content']) ?>"></div>
                            <?php else: ?>
                                <p><?= nl2br(e((string) $message['content'])) ?></p>
                            <?php endif; ?>
                            <?php if ($message['role'] === 'assistant'): ?>
                                <div class="chat-actions">
                                    <button class="chat-action" type="button" data-copy><?= icon('copy') ?><span>Salin</span></button>
                                    <?php if ((int) $message['id'] === $lastAssistantId): ?>
                                        <button class="chat-action" type="button" data-regenerate><?= icon('refresh-cw') ?><span>Ulangi jawaban</span></button>
                                    <?php endif; ?>
                                    <button class="chat-action" type="button" data-feedback="up" data-feedback-url="<?= e(url('/ai/chat/' . $current['id'] . '/feedback')) ?>"><?= icon('thumbs-up') ?><span>Membantu</span></button>
                                    <button class="chat-action" type="button" data-feedback="down" data-feedback-url="<?= e(url('/ai/chat/' . $current['id'] . '/feedback')) ?>"><?= icon('thumbs-down') ?><span>Kurang tepat</span></button>
                                    <?php if (!empty($message['sources'])): ?>
                                        <button class="chat-action" type="button" data-toggle-sources><?= icon('file-search') ?><span>Lihat sumber</span></button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($message['sources'])): ?>
                                <div class="chat-sources" hidden>
                                    <p class="chat-sources-title">Sumber dokumen</p>
                                    <?php foreach ($message['sources'] as $index => $source): ?>
                                        <article class="chat-source" id="source-<?= (int) $message['id'] ?>-<?= $index + 1 ?>">
                                            <div class="chat-source-head">
                                                <strong>[<?= $index + 1 ?>] <?= e($source['title']) ?></strong>
                                                <?php if (!empty($source['page_number'])): ?>
                                                    <span>Hal. <?= (int) $source['page_number'] ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($source['excerpt'])): ?>
                                                <blockquote><?= e($source['excerpt']) ?></blockquote>
                                            <?php endif; ?>
                                            <a class="btn btn-outline btn-sm" href="<?= e($source['url'] ?? url('/documents/' . $source['document_id'] . (!empty($source['page_number']) ? '?page=' . (int) $source['page_number'] : ''))) ?>"><?= icon('eye') ?><span>Buka halaman</span></a>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <button class="chat-jump" type="button" id="chat-jump" hidden>Pesan terbaru</button>

            <div id="chat-status" class="chat-status" hidden>
                <span class="typing-indicator" aria-hidden="true"><span></span><span></span><span></span></span>
                <span id="chat-status-text">Memahami pertanyaan…</span>
            </div>

            <form method="post" action="<?= e(url('/ai/chat/' . $current['id'])) ?>" class="chat-composer" id="chat-form" data-stream="<?= e(url('/api/ai/chat/' . $current['id'] . '/stream')) ?>" data-regenerate-url="<?= e(url('/api/ai/chat/' . $current['id'] . '/regenerate')) ?>" data-context-url="<?= e(url('/ai/chat/' . $current['id'] . '/context')) ?>" data-active-title="<?= e((string) ($scope['active_document']['title'] ?? '')) ?>" data-no-loading>
                <?= csrf_field() ?>
                <div class="chat-context-picker">
                    <div class="context-modes" role="radiogroup" aria-label="Konteks pencarian">
                        <label class="context-chip"><input type="radio" name="context_mode" value="document" <?= ($scope['mode'] ?? '') === 'document' ? 'checked' : '' ?> <?= empty($scope['active_document']) ? 'disabled' : '' ?>> Dokumen aktif</label>
                        <label class="context-chip"><input type="radio" name="context_mode" value="archive" <?= ($scope['mode'] ?? 'archive') === 'archive' ? 'checked' : '' ?>> Seluruh arsip</label>
                        <label class="context-chip"><input type="radio" name="context_mode" value="selected" <?= ($scope['mode'] ?? '') === 'selected' ? 'checked' : '' ?>> Dokumen terpilih</label>
                    </div>
                    <input type="hidden" name="active_document_id" value="<?= (int) ($scope['active_document']['id'] ?? 0) ?>">
                    <?php $selectedCount = count($scope['document_ids'] ?? []); ?>
                    <details class="disclose chat-doc-picker" <?= ($scope['mode'] ?? '') === 'selected' ? '' : 'hidden' ?>>
                        <summary>Pilih dokumen<?= $selectedCount > 0 && ($scope['mode'] ?? '') === 'selected' ? ' (' . $selectedCount . ')' : '' ?></summary>
                        <input type="search" id="context-filter" placeholder="Saring judul dokumen">
                        <div class="context-list" id="context-list">
                            <?php foreach ($documents as $document): ?>
                                <?php $checked = in_array((int) $document['id'], $scope['document_ids'] ?? [], true); ?>
                                <label class="check" data-context-title="<?= e(mb_strtolower((string) $document['title'])) ?>">
                                    <input type="checkbox" name="document_ids[]" value="<?= (int) $document['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                    <?= e($document['title']) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>
                </div>
                <?php if ($messages === []): ?>
                <div class="chip-row chat-suggestions">
                    <button class="chip" type="button" data-prompt="Ringkas dokumen ini">Ringkas</button>
                    <button class="chip" type="button" data-prompt="Cari nomor surat dalam dokumen">Nomor surat</button>
                    <button class="chip" type="button" data-prompt="Bandingkan dua dokumen">Bandingkan</button>
                </div>
                <?php endif; ?>
                <div class="chat-composer-row">
                    <label class="sr-only" for="chat-question">Pertanyaan</label>
                    <textarea id="chat-question" name="question" rows="1" required placeholder="Tulis pertanyaan tentang arsip Anda"></textarea>
                    <button class="btn btn-ghost" type="button" id="chat-cancel" hidden>Batalkan</button>
                    <button class="btn btn-primary" type="submit" id="chat-send"><?= icon('send') ?><span>Kirim</span></button>
                </div>
                <p class="chat-composer-hint">Enter untuk kirim · Shift + Enter untuk baris baru</p>
            </form>
        <?php endif; ?>
    </section>
</div>
