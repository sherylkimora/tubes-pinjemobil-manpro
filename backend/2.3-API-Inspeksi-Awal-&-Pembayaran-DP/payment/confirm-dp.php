<?php
// Memuat helper session dan koneksi.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Konfirmasi DP dilakukan customer yang memiliki transaksi.
requireRole(['customer']);

// Konfirmasi hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { apiResponse(405, ['success' => false, 'message' => 'Gunakan method POST.']); }
// Membaca ID transaksi dari body JSON.
$data = readJsonInput();
requireFields($data, ['id_peminjaman']);
$idPeminjaman = (int) $data['id_peminjaman'];
$idMember = (int) ($_SESSION['id_member'] ?? 0);

// Memastikan transaksi milik customer yang sedang login.
$sql = "SELECT id_peminjaman, pembayaran_dp, status_transaksi FROM peminjaman WHERE id_peminjaman = ? AND id_member = ?";
$result = sqlsrv_query($koneksi, $sql, [$idPeminjaman, $idMember]);
if ($result === false) { sqlErrorResponse(); }
$booking = fetchOne($result);
if (!$booking) { apiResponse(404, ['success' => false, 'message' => 'Transaksi tidak ditemukan.']); }

// Status tetap Menunggu Cek Awal, sama seperti komentar pada proses_bayar_dp.php.
// API ini hanya mencatat bahwa alur pembayaran DP simulasi telah dikonfirmasi.
if ($booking['status_transaksi'] !== 'Menunggu Cek Awal') {
    apiResponse(409, ['success' => false, 'message' => 'Status transaksi tidak sesuai untuk konfirmasi DP.']);
}
apiResponse(200, ['success' => true, 'message' => 'Konfirmasi DP simulasi diterima. Lanjutkan menunggu inspeksi awal pegawai.', 'data' => ['id_peminjaman' => $idPeminjaman, 'pembayaran_dp' => $booking['pembayaran_dp'], 'status_transaksi' => 'Menunggu Cek Awal']]);
