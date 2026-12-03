<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
 * BASE_URL: alamat dasar proyek, mis. "/TugasBesar/".
 * Akar web proyek adalah folder frontend/ (berisi index.php, halaman, dan aset);
 * backend/ hanya berisi logika server dan tidak boleh diakses langsung dari browser.
 * Nilainya dihitung dari alamat skrip yang sedang berjalan (SCRIPT_NAME) dikurangi posisi
 * skrip itu di dalam folder frontend/, sehingga tetap benar walaupun folder proyek berupa
 * junction/symlink ke lokasi lain (mis. OneDrive) atau dipasang di subfolder hosting.
 */
$akar_web = str_replace("\\", "/", (string) realpath(__DIR__ . "/../../frontend"));
$skrip    = str_replace("\\", "/", (string) realpath($_SERVER["SCRIPT_FILENAME"] ?? ""));
$nama     = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
$base     = "/";

if ($akar_web !== "" && $skrip !== "" && stripos($skrip, $akar_web) === 0) {
    $relatif = substr($skrip, strlen($akar_web)); // mis. "/index.php" atau "/auth/login.php"
    if ($relatif !== "" && substr($nama, -strlen($relatif)) === $relatif) {
        $base = substr($nama, 0, strlen($nama) - strlen($relatif)) . "/";
    }
}
// Cadangan: frontend/ berada langsung di dalam DOCUMENT_ROOT
if ($base === "/") {
    $docroot = str_replace("\\", "/", (string) realpath($_SERVER["DOCUMENT_ROOT"] ?? ""));
    if ($docroot !== "" && stripos($akar_web, $docroot) === 0) {
        $base = substr($akar_web, strlen($docroot)) . "/";
    }
}
define("BASE_URL", $base);

function sudah_login() {
    return isset($_SESSION["user_id"]);
}

function cek_login() {
    if (!sudah_login()) {
        header("Location: " . BASE_URL . "auth/login.php");
        exit;
    }
}

function cek_admin() {
    cek_login();
    if ($_SESSION["role"] !== "admin") {
        header("Location: " . BASE_URL . "index.php");
        exit;
    }
}

require_once __DIR__ . "/fungsi.php";