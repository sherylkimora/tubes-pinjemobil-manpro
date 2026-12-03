<?php
// Memuat session dan koneksi yang sama dengan aplikasi Pinjemobil.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Pelunasan dilakukan customer yang sedang login.
requireRole(['customer']);

// Endpoint hanya menerima POST JSON.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { apiResponse(405, ['success' => false, 'message' => 'Gunakan method POST.']); }
// Membaca ID peminjaman dari body.
$data = readJsonInput();
requireFields($data, ['id_peminjaman']);
$idPeminjaman = (int) $data['id_peminjaman'];
$idMember = (int) ($_SESSION['id_member'] ?? 0);

// Memastikan transaksi adalah milik customer dan sudah memiliki data pengembalian.
$sql = "SELECT p.id_peminjaman, p.id_mobil, p.status_transaksi, r.id_pengembalian, r.status_pembayaran
        FROM peminjaman p
        JOIN pengembalian r ON r.id_peminjaman = p.id_peminjaman
        WHERE p.id_peminjaman = ? AND p.id_member = ?";
$result = sqlsrv_query($koneksi, $sql, [$idPeminjaman, $idMember]);
if ($result === false) { sqlErrorResponse(); }
$transaction = fetchOne($result);
if (!$transaction) { apiResponse(404, ['success' => false, 'message' => 'Transaksi atau data pengembalian tidak ditemukan.']); }

// Mencegah transaksi yang belum masuk tahap pelunasan dibayar.
if ($transaction['status_transaksi'] !== 'Menunggu Pelunasan' || $transaction['status_pembayaran'] === 'Lunas') {
    apiResponse(409, ['success' => false, 'message' => 'Transaksi tidak sedang menunggu pelunasan.']);
}

// Memulai transaksi database agar status pembayaran, transaksi, dan mobil berubah bersama-sama.
if (!sqlsrv_begin_transaction($koneksi)) { sqlErrorResponse(); }

// Mengubah status pembayaran menjadi Lunas dan menyimpan tanggal pelunasan.
$pay = sqlsrv_query($koneksi, "UPDATE pengembalian SET status_pembayaran = 'Lunas', tanggal_pelunasan = CAST(GETDATE() AS DATE), sisa_bayar = 0 WHERE id_pengembalian = ?", [(int)$transaction['id_pengembalian']]);
if ($pay === false) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Mengubah status transaksi menjadi Selesai setelah pelunasan.
$booking = sqlsrv_query($koneksi, "UPDATE peminjaman SET status_transaksi = 'Selesai' WHERE id_peminjaman = ?", [$idPeminjaman]);
if ($booking === false) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Mengembalikan status kendaraan menjadi Tersedia.
$car = sqlsrv_query($koneksi, "UPDATE mobil SET status_mobil = 'Tersedia' WHERE id_mobil = ?", [(int)$transaction['id_mobil']]);
if ($car === false) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Menyimpan seluruh perubahan sekaligus.
if (!sqlsrv_commit($koneksi)) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Memberi tahu frontend bahwa transaksi selesai.
apiResponse(200, ['success' => true, 'message' => 'Pelunasan berhasil dikonfirmasi. Transaksi selesai dan mobil tersedia kembali.', 'data' => ['id_peminjaman' => $idPeminjaman, 'status_pembayaran' => 'Lunas', 'status_transaksi' => 'Selesai', 'status_mobil' => 'Tersedia']]);
