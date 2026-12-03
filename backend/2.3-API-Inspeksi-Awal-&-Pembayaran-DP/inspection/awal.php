<?php
// Memuat session, koneksi SQL Server, dan helper JSON.
require_once __DIR__ . '/../_shared/bootstrap.php';
// Inspeksi awal hanya dilakukan petugas pegawai.
requireRole(['pegawai']);

// Endpoint ini menerima form multipart karena ada lima file foto.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { apiResponse(405, ['success' => false, 'message' => 'Gunakan method POST.']); }

// Mengambil ID transaksi dari form.
$idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
// Mengambil ID pegawai dari session agar tidak bisa dipalsukan client.
$idPegawai = (int) ($_SESSION['id_pegawai'] ?? 0);
// Mengambil keterangan kondisi yang ditulis petugas.
$keterangan = trim($_POST['keterangan_kondisi'] ?? '');

// Memastikan ID transaksi dan keterangan diisi.
if ($idPeminjaman < 1 || $keterangan === '') { apiResponse(422, ['success' => false, 'message' => 'ID peminjaman dan keterangan kondisi wajib diisi.']); }

// Memeriksa transaksi dan memastikan statusnya memang menunggu inspeksi awal.
$query = "SELECT id_peminjaman, status_transaksi FROM peminjaman WHERE id_peminjaman = ?";
$result = sqlsrv_query($koneksi, $query, [$idPeminjaman]);
if ($result === false) { sqlErrorResponse(); }
$booking = fetchOne($result);
if (!$booking || $booking['status_transaksi'] !== 'Menunggu Cek Awal') {
    apiResponse(409, ['success' => false, 'message' => 'Transaksi tidak ditemukan atau tidak sedang menunggu inspeksi awal.']);
}

// Daftar lima foto yang diwajibkan oleh halaman pegawai/upload_kondisi_awal.php.
$requiredPhotos = ['foto_depan', 'foto_belakang', 'foto_kiri', 'foto_kanan', 'foto_interior'];
$storedPaths = [];

// Memastikan folder upload tersedia sebelum menyimpan file.
$uploadDirectory = __DIR__ . '/../../uploads/kondisi/';
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0775, true)) {
    apiResponse(500, ['success' => false, 'message' => 'Folder upload kondisi tidak dapat dibuat.']);
}

// Memvalidasi tipe file, ukuran, lalu memindahkan foto ke folder uploads/kondisi.
foreach ($requiredPhotos as $field) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        apiResponse(422, ['success' => false, 'message' => "Foto {$field} wajib diunggah."]);
    }
    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        apiResponse(422, ['success' => false, 'message' => "Ukuran {$field} melebihi 5 MB."]);
    }
    $mime = mime_content_type($_FILES[$field]['tmp_name']); // Membaca MIME sebenarnya dari file.
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        apiResponse(422, ['success' => false, 'message' => "Format {$field} harus JPG, PNG, atau WEBP."]);
    }
    $extension = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg'); // Menentukan ekstensi aman.
    $fileName = bin2hex(random_bytes(12)) . '_awal_' . $field . '.' . $extension; // Nama acak menghindari bentrok.
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDirectory . $fileName)) {
        apiResponse(500, ['success' => false, 'message' => "Gagal menyimpan {$field}."]);
    }
    $storedPaths[$field] = 'uploads/kondisi/' . $fileName; // Menyimpan path relatif untuk database.
}

// Memulai transaksi untuk menyimpan inspeksi dan memperbarui status booking secara konsisten.
if (!sqlsrv_begin_transaction($koneksi)) { sqlErrorResponse(); }
$sqlInsert = "INSERT INTO kondisi_mobil (id_peminjaman, id_pegawai, jenis_kondisi, foto_depan, foto_belakang, foto_kiri, foto_kanan, foto_interior, keterangan_kondisi, tanggal_upload)
              VALUES (?, ?, 'Awal', ?, ?, ?, ?, ?, ?, CAST(GETDATE() AS DATE))";
$params = [$idPeminjaman, $idPegawai, $storedPaths['foto_depan'], $storedPaths['foto_belakang'], $storedPaths['foto_kiri'], $storedPaths['foto_kanan'], $storedPaths['foto_interior'], $keterangan];
$insert = sqlsrv_query($koneksi, $sqlInsert, $params);
if ($insert === false) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Setelah inspeksi awal tersimpan, transaksi berubah menjadi Sedang Dipinjam.
$update = sqlsrv_query($koneksi, "UPDATE peminjaman SET status_transaksi = 'Sedang Dipinjam' WHERE id_peminjaman = ?", [$idPeminjaman]);
if ($update === false) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }

// Menyimpan transaksi database dan mengirim hasil.
if (!sqlsrv_commit($koneksi)) { sqlsrv_rollback($koneksi); sqlErrorResponse(); }
apiResponse(201, ['success' => true, 'message' => 'Inspeksi awal tersimpan. Status transaksi menjadi Sedang Dipinjam.', 'foto' => $storedPaths]);
