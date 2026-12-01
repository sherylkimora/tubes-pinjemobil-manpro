<?php
// Memuat koneksi dan helper respons dari API bersama.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Katalog mobil hanya dapat dilihat customer yang sudah login.
requireRole(['customer']);

// Mengambil cabang asal member agar katalog sesuai aturan halaman daftar_mobil.php.
$idMember = (int) ($_SESSION['id_member'] ?? 0);
$memberResult = sqlsrv_query($koneksi, 'SELECT id_cabang FROM member WHERE id_member = ?', [$idMember]);
if ($memberResult === false) { sqlErrorResponse(); }
$member = fetchOne($memberResult);
if (!$member) { apiResponse(404, ['success' => false, 'message' => 'Data member tidak ditemukan.']); }

// Menyiapkan filter katalog dari query string.
$jenis = trim($_GET['jenis'] ?? ''); // Jenis/model mobil yang dicari.
$minHarga = isset($_GET['min_harga']) ? (float) $_GET['min_harga'] : null; // Harga minimum.
$maxHarga = isset($_GET['max_harga']) ? (float) $_GET['max_harga'] : null; // Harga maksimum.

// Memulai query dengan aturan: mobil tersedia di cabang customer.
$sql = "SELECT m.id_mobil, m.nama_mobil, m.nomor_polisi, m.kapasitas, m.harga_sewa, m.foto_mobil, c.nama_cabang
        FROM mobil m JOIN cabang c ON c.id_cabang = m.id_cabang
        WHERE m.status_mobil = 'Tersedia' AND m.id_cabang = ?";
$params = [(int) $member['id_cabang']];

// Menambahkan filter nama mobil bila customer mengisi parameter jenis.
if ($jenis !== '') { $sql .= ' AND m.nama_mobil LIKE ?'; $params[] = '%' . $jenis . '%'; }
// Menambahkan filter harga minimum bila parameter dikirim.
if ($minHarga !== null) { $sql .= ' AND m.harga_sewa >= ?'; $params[] = $minHarga; }
// Menambahkan filter harga maksimum bila parameter dikirim.
if ($maxHarga !== null) { $sql .= ' AND m.harga_sewa <= ?'; $params[] = $maxHarga; }
// Mengurutkan mobil terbaru lebih dahulu.
$sql .= ' ORDER BY m.id_mobil DESC';

// Menjalankan query dengan parameter untuk menghindari SQL injection.
$result = sqlsrv_query($koneksi, $sql, $params);
if ($result === false) { sqlErrorResponse(); }
$rows = [];
while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) { $rows[] = $row; }

// Mengirim katalog dalam bentuk JSON.
apiResponse(200, ['success' => true, 'data' => $rows]);
