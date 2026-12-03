<?php
// Memuat koneksi dan helper untuk membaca JSON.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Perhitungan denda diminta petugas yang sedang memproses pengembalian.
requireRole(['pegawai']);

// Endpoint perhitungan hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { apiResponse(405, ['success' => false, 'message' => 'Gunakan method POST.']); }
// Membaca data transaksi, tanggal aktual, dan daftar denda kondisi dari request.
$data = readJsonInput();
requireFields($data, ['id_peminjaman', 'tanggal_kembali']);
$idPeminjaman = (int) $data['id_peminjaman'];

// Mengambil tanggal rencana dan total sewa serta DP dari database, bukan percaya angka dari browser.
$sql = 'SELECT id_peminjaman, rencana_kembali, total_sewa, pembayaran_dp FROM peminjaman WHERE id_peminjaman = ?';
$result = sqlsrv_query($koneksi, $sql, [$idPeminjaman]);
if ($result === false) { sqlErrorResponse(); }
$booking = fetchOne($result);
if (!$booking) { apiResponse(404, ['success' => false, 'message' => 'Transaksi tidak ditemukan.']); }

// Mengubah tanggal dari SQL Server DateTime menjadi objek tanggal PHP.
$tanggalRencana = $booking['rencana_kembali'] instanceof DateTime ? $booking['rencana_kembali'] : new DateTime($booking['rencana_kembali']);
try { $tanggalAktual = new DateTime($data['tanggal_kembali']); } catch (Exception $error) { apiResponse(422, ['success' => false, 'message' => 'Tanggal kembali tidak valid.']); }

// Menghitung jumlah hari keterlambatan; jika tidak terlambat nilainya nol.
$keterlambatan = $tanggalAktual > $tanggalRencana ? (int)$tanggalRencana->diff($tanggalAktual)->days : 0;
// Tarif mengikuti implementasi upload_kondisi_akhir.php pada project sumber.
$tarifPerHari = 50000;
// Menghitung denda keterlambatan berdasarkan jumlah hari.
$dendaTerlambat = $keterlambatan * $tarifPerHari;

// Menghitung denda kondisi yang dikirim petugas; nominal harus angka non-negatif.
$totalDendaKondisi = 0;
$detailDenda = [];
$items = $data['denda_kondisi'] ?? [];
// Daftar tarif mengikuti tiga opsi checkbox pada pegawai/upload_kondisi_akhir.php.
$tarifKerusakan = ['Light Damage' => 50000, 'Medium Damage' => 150000, 'Heavy Damage' => 300000];
if (!is_array($items)) { apiResponse(422, ['success' => false, 'message' => 'denda_kondisi harus berupa array.']); }
foreach ($items as $item) {
    // Client hanya boleh mengirim nama jenis kerusakan; nominal ditentukan server.
    if (!isset($item['nama_denda']) || !isset($tarifKerusakan[$item['nama_denda']])) {
        apiResponse(422, ['success' => false, 'message' => 'Jenis denda kondisi tidak dikenal.']);
    }
    $namaDenda = $item['nama_denda'];
    $nominal = $tarifKerusakan[$namaDenda];
    $totalDendaKondisi += $nominal;
    $detailDenda[] = ['nama_denda' => $namaDenda, 'nominal_denda' => $nominal];
}

// Menjumlahkan denda, total tagihan, lalu mengurangi DP yang sudah tercatat.
$totalDenda = $dendaTerlambat + $totalDendaKondisi;
$totalBayarSewa = (float)$booking['total_sewa'] + $totalDenda;
$sisaBayar = max(0, $totalBayarSewa - (float)$booking['pembayaran_dp']);

// Mengirim rincian agar UI menampilkan hasil perhitungan sebelum disimpan.
apiResponse(200, ['success' => true, 'data' => ['keterlambatan_hari' => $keterlambatan, 'tarif_denda_per_hari' => $tarifPerHari, 'denda_keterlambatan' => $dendaTerlambat, 'denda_kondisi' => $detailDenda, 'total_denda' => $totalDenda, 'total_bayar_sewa' => $totalBayarSewa, 'dp_dibayar' => (float)$booking['pembayaran_dp'], 'sisa_bayar' => $sisaBayar]]);
