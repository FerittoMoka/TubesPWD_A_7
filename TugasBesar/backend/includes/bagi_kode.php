<?php
/* Gerbang kode akses tautan berbagi, dipakai halaman publik dan mode perjalanan.
   Wajib: $pesan_kode, $kode_eyebrow, $kode_aksi, $kode_tombol, $kode_keterangan.
   Opsional: $kode_tautan (alamat tautan "Lihat rencana lengkap"). */
?>
<div class="wadah">
    <div class="halaman-isi">
        <div class="bagi-kepala">
            <p class="eyebrow"><?php echo e($kode_eyebrow); ?></p>
            <h1>Kode akses diperlukan</h1>
            <p class="kecil">Pemilik rencana memasang kode akses untuk tautan ini.</p>
        </div>
        <div class="panel">
            <?php if ($pesan_kode !== "") { ?><p class="error"><?php echo e($pesan_kode); ?></p><?php } ?>
            <form method="post" action="<?php echo e($kode_aksi); ?>" class="bagi-kode bagi-kode-lebar">
                <?php echo csrf_field(); ?>
                <label for="kode-akses">Kode akses</label>
                <input type="text" id="kode-akses" name="kode" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" required="required" />
                <button type="submit" class="tombol"><?php echo e($kode_tombol); ?></button>
            </form>
            <p class="kecil">Minta kode 4&ndash;6 angka kepada pemilik rencana<?php echo e($kode_keterangan); ?>
                <?php if (!empty($kode_tautan)) { ?><a href="<?php echo e($kode_tautan); ?>">Lihat rencana lengkap</a><?php } ?></p>
        </div>
    </div>
</div>
