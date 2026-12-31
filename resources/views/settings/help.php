<div class="page-header">
    <div>
        <h1>Bantuan</h1>
        <p class="muted">Panduan singkat memakai Arsip Pintar di pekerjaan sehari-hari.</p>
    </div>
</div>
<div class="help-grid">
    <article class="card">
        <h2>Mengunggah dokumen</h2>
        <p>Buka <a href="<?= e(url('/documents/create')) ?>">Unggah Dokumen</a>, pilih berkas, lalu kirim. Sistem memeriksa berkas, mengambil teks, membaca pindaian bila perlu, lalu menyiapkan info untuk diperiksa. Tidak perlu membuka menu pindaian terpisah.</p>
    </article>
    <article class="card">
        <h2>Memeriksa hasil</h2>
        <p>Setelah pemrosesan selesai, buka <a href="<?= e(url('/processing')) ?>">Pemrosesan</a> atau tombol Tinjau hasil. Perbaiki info yang kurang tepat, lalu simpan. Setelah tersimpan, metadata tampil sebagai informasi. Perubahan berikutnya dilakukan lewat tombol Edit metadata. Perubahan manual tidak ditimpa analisis ulang.</p>
    </article>
    <article class="card">
        <h2>Mencari arsip</h2>
        <p>Gunakan kolom pencarian di atas, atau buka <a href="<?= e(url('/search')) ?>">Pencarian Pintar</a>. Hasil menampilkan cuplikan dan tautan ke halaman dokumen jika tersedia.</p>
    </article>
    <article class="card">
        <h2>Bertanya ke AI</h2>
        <p>Buka <a href="<?= e(url('/ai/chat')) ?>">Arsip Pintar AI</a>, pilih dokumen sebagai konteks bila perlu, lalu ajukan pertanyaan. Jawaban menampilkan sumber yang dapat dibuka.</p>
    </article>
    <article class="card">
        <h2>Folder dan kategori</h2>
        <p>Buka <a href="<?= e(url('/folders')) ?>">Folder</a> untuk menjelajah arsip seperti penjelajah berkas: pilih folder di pohon kiri atau daftar isi, naik satu tingkat, lalu buka dokumen di dalamnya. <a href="<?= e(url('/categories')) ?>">Kategori</a> menandai jenis isi dokumen untuk penyaringan dan laporan.</p>
    </article>
    <article class="card">
        <h2>Jika proses gagal</h2>
        <p>Buka halaman proses dokumen, baca status, lalu pilih Proses ulang. Sistem akan melanjutkan dari tahap terakhir yang berhasil. Hasil pindaian, riwayat versi, dan analisis ulang ada di halaman dokumen. Jika tetap gagal, periksa format berkas dan ketersediaan layanan pindaian atau AI di pengaturan.</p>
    </article>
</div>
