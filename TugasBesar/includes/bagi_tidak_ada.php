<?php
/* Halaman 404 tautan berbagi yang tidak valid, sudah dimatikan, atau kedaluwarsa.
   Wajib: $judul, $pesan_tidak_ada. */
http_response_code(404);
require_once __DIR__ . "/header.php";
?>
<div class="wadah">
    <div class="halaman-isi">
        <div class="panel">
            <h1>Tautan tidak ditemukan</h1>
            <p><?php echo e($pesan_tidak_ada); ?></p>
            <p><a class="tombol" href="<?php echo BASE_URL; ?>index.php">Ke Beranda</a></p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . "/footer.php"; ?>
