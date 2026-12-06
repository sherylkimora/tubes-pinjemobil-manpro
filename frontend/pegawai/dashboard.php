<?php
session_start();
include '../koneksi.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'pegawai') {
    header("Location: ../login.php");
    exit;
}

function hitung($koneksi, $status)
{
    $q = sqlsrv_query($koneksi, "SELECT COUNT(*) AS total FROM peminjaman WHERE status_transaksi = ?", [$status]);
    $r = $q ? sqlsrv_fetch_array($q, SQLSRV_FETCH_ASSOC) : null;
    return $r ? $r['total'] : 0;
}

$menunggu_awal  = hitung($koneksi, 'Menunggu Cek Awal');
$menunggu_akhir = hitung($koneksi, 'Menunggu Cek Akhir');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Pegawai - Pinjem Mobil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="sidebar">
        <div class="logo">Pinjem Mobil<span>Pegawai</span></div>
        <div class="menu">
            <a href="dashboard.php" class="active">Dashboard</a>
            <a href="cek_awal.php">Cek Kondisi Awal</a>
            <a href="cek_akhir.php">Cek Kondisi Akhir</a>
            <a href="../logout.php">Logout</a>
        </div>
    </div>

    <div class="main">
        <div class="topbar">
            <div class="page-title">
                <h1>Dashboard Pegawai</h1>
                <p>Halo, <?= htmlspecialchars($_SESSION['nama']); ?>.</p>
            </div>
        </div>

        <div class="stats">
            <div class="stat-card">
                <h3>Menunggu Cek Awal</h3>
                <h2><?= $menunggu_awal; ?></h2>
            </div>
            <div class="stat-card">
                <h3>Menunggu Cek Akhir</h3>
                <h2><?= $menunggu_akhir; ?></h2>
            </div>
        </div>
    </div>
</body>
</html>