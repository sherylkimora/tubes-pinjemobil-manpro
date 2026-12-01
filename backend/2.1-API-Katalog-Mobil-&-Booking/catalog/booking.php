<?php
// Memuat session, koneksi, dan helper API.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Booking dibuat oleh customer/member yang login.
requireRole(['customer']);

// Endpoint booking hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { apiResponse(405, ['success' => false, 'message' => 'Gunakan method POST.']); }

// Membaca data booking yang dikirim frontend sebagai JSON.
$data = readJsonInput();
// Memastikan mobil dan kedua tanggal tersedia.
requireFields($data, ['id_mobil', 'tanggal_pinjam', 'rencana_kembali']);

// Mengambil identitas member dari session, bukan dari body agar tidak bisa booking atas nama orang lain.
$idMember = (int) ($_SESSION['id_member'] ?? 0);
// Mengubah ID mobil menjadi integer sebelum digunakan dalam query.
$idMobil = (int) $data['id_mobil'];
// Memvalidasi format tanggal dengan DateTime.
try {
    $tanggalPinjam = new DateTime($data['tanggal_pinjam']);
    $rencanaKembali = new DateTime($data['rencana_kembali']);
} catch (Exception $error) {
    apiResponse(422, ['success' => false, 'message' => 'Format tanggal tidak valid.']);
}

// Memastikan tanggal kembali berada setelah tanggal pinjam.
$lamaSewa = (int) $tanggalPinjam->diff($rencanaKembali)->days;
if ($rencanaKembali <= $tanggalPinjam || $lamaSewa < 1) {
    apiResponse(422, ['success' => false, 'message' => 'Tanggal kembali harus setelah tanggal pinjam.']);
}

// Mengambil harga dan status mobil; hanya mobil Tersedia yang dapat dipesan.
$sqlMobil = "SELECT id_mobil, id_cabang, harga_sewa, status_mobil FROM mobil WHERE id_mobil = ?";
$resultMobil = sqlsrv_query($koneksi, $sqlMobil, [$idMobil]);
if ($resultMobil === false) { sqlErrorResponse(); }
$mobil = fetchOne($resultMobil);
if (!$mobil || $mobil['status_mobil'] !== 'Tersedia') {
    apiResponse(409, ['success' => false, 'message' => 'Mobil tidak ditemukan atau sedang tidak tersedia.']);
}

// Memastikan member valid dan memesan mobil dari cabang member sendiri.
$resultMember = sqlsrv_query($koneksi, 'SELECT id_cabang FROM member WHERE id_member = ?', [$idMember]);
if ($resultMember === false) { sqlErrorResponse(); }
$member = fetchOne($resultMember);
if (!$member || (int)$member['id_cabang'] !== (int)$mobil['id_cabang']) {
    apiResponse(403, ['success' => false, 'message' => 'Mobil harus berasal dari cabang member.']);
}

// Menghitung total sewa dan DP 50% sesuai perhitungan halaman customer/pinjam_mobil.php.
$totalSewa = (float) $mobil['harga_sewa'] * $lamaSewa;
$dp = $totalSewa * 0.5;

// Memulai transaksi agar insert peminjaman dan update status mobil terjadi bersama-sama.
if (!sqlsrv_begin_transaction($koneksi)) { sqlErrorResponse(); }

// Memasukkan transaksi dengan status Menunggu Cek Awal, sama dengan aplikasi sumber.
$sqlInsert = "INSERT INTO peminjaman (id_member, id_mobil, tanggal_pinjam, rencana_kembali, lama_sewa, total_sewa, status_transaksi, pembayaran_dp)
              OUTPUT INSERTED.id_peminjaman
              VALUES (?, ?, ?, ?, ?, ?, 'Menunggu Cek Awal', ?)";
$paramsInsert = [$idMember, $idMobil, $tanggalPinjam->format('Y-m-d'), $rencanaKembali->format('Y-m-d'), $lamaSewa, $totalSewa, $dp];
$insert = sqlsrv_query($koneksi, $sqlInsert, $paramsInsert);
if ($insert === false) {
    sqlsrv_rollback($koneksi); // Membatalkan transaksi jika insert gagal.
    sqlErrorResponse();
}
$newRow = fetchOne($insert);
$idPeminjaman = (int) ($newRow['id_peminjaman'] ?? 0);

// Mengunci status mobil menjadi Dipinjam agar booking berikutnya tidak memilih mobil yang sama.
$update = sqlsrv_query($koneksi, "UPDATE mobil SET status_mobil = 'Dipinjam' WHERE id_mobil = ? AND status_mobil = 'Tersedia'", [$idMobil]);
if ($update === false || sqlsrv_rows_affected($update) !== 1 || $idPeminjaman < 1) {
    sqlsrv_rollback($koneksi); // Membatalkan insert jika mobil sudah diambil proses lain.
    apiResponse(409, ['success' => false, 'message' => 'Mobil baru saja dipesan oleh pengguna lain. Silakan pilih mobil lain.']);
}

// Menyimpan kedua perubahan ke database setelah semuanya berhasil.
if (!sqlsrv_commit($koneksi)) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Mengembalikan ringkasan booking dan nilai DP untuk alur pembayaran QRIS simulasi.
apiResponse(201, ['success' => true, 'message' => 'Booking berhasil dibuat. Lanjutkan ke pembayaran DP.', 'data' => ['id_peminjaman' => $idPeminjaman, 'lama_sewa' => $lamaSewa, 'total_sewa' => $totalSewa, 'pembayaran_dp' => $dp, 'status_transaksi' => 'Menunggu Cek Awal']]);
