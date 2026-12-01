<?php
// Memuat helper umum dan koneksi SQL Server.
require_once __DIR__ . '/../api/inisialisasi/persiapan_api.php';
// Data master mobil hanya boleh dikelola admin.
requireRole(['admin']);
$method = $_SERVER['REQUEST_METHOD']; // Menentukan operasi dari HTTP method.
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0; // Mengambil ID mobil jika tersedia.

if ($method === 'GET') {
    // JOIN digunakan agar respons juga menampilkan nama cabang seperti halaman admin/mobil.php.
    $sql = 'SELECT m.id_mobil, m.id_cabang, c.nama_cabang, m.nomor_polisi, m.nama_mobil, m.kapasitas, m.status_mobil, m.harga_sewa, m.foto_mobil FROM mobil m JOIN cabang c ON c.id_cabang = m.id_cabang';
    $sql .= $id > 0 ? ' WHERE m.id_mobil = ?' : ' ORDER BY m.id_mobil DESC';
    $result = sqlsrv_query($koneksi, $sql, $id > 0 ? [$id] : []);
    if ($result === false) { sqlErrorResponse(); }
    $rows = [];
    while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) { $rows[] = $row; }
    apiResponse(200, ['success' => true, 'data' => $rows]);
}

if ($method === 'POST') {
    // Membaca data baru dari JSON.
    $data = readJsonInput();
    requireFields($data, ['id_cabang', 'nomor_polisi', 'nama_mobil', 'kapasitas', 'harga_sewa']);
    // Validasi angka mencegah kapasitas/harga negatif atau tidak masuk akal.
    if ((int)$data['id_cabang'] < 1 || (int)$data['kapasitas'] < 1 || (float)$data['harga_sewa'] < 0) {
        apiResponse(422, ['success' => false, 'message' => 'Cabang, kapasitas, atau harga tidak valid.']);
    }
    // Nomor polisi diseragamkan menjadi huruf kapital dan dicek unik oleh database.
    $params = [(int)$data['id_cabang'], strtoupper(trim($data['nomor_polisi'])), trim($data['nama_mobil']), (int)$data['kapasitas'], 'Tersedia', (float)$data['harga_sewa'], $data['foto_mobil'] ?? null];
    $sql = 'INSERT INTO mobil (id_cabang, nomor_polisi, nama_mobil, kapasitas, status_mobil, harga_sewa, foto_mobil) OUTPUT INSERTED.id_mobil VALUES (?, ?, ?, ?, ?, ?, ?)';
    $result = sqlsrv_query($koneksi, $sql, $params);
    if ($result === false) { apiResponse(409, ['success' => false, 'message' => 'Mobil gagal ditambahkan. Periksa cabang dan pastikan nomor polisi belum digunakan.']); }
    $created = fetchOne($result);
    apiResponse(201, ['success' => true, 'message' => 'Mobil berhasil ditambahkan dengan status Tersedia.', 'id_mobil' => $created['id_mobil']]);
}

if ($method === 'PUT') {
    // Memastikan ID dan seluruh data utama tersedia.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'ID mobil wajib diisi.']); }
    $data = readJsonInput();
    requireFields($data, ['id_cabang', 'nama_mobil', 'kapasitas', 'status_mobil', 'harga_sewa']);
    // Hanya status yang sudah dikenal project yang boleh disimpan.
    $allowedStatus = ['Tersedia', 'Dipinjam', 'Maintenance'];
    if (!in_array($data['status_mobil'], $allowedStatus, true) || (int)$data['kapasitas'] < 1 || (float)$data['harga_sewa'] < 0) {
        apiResponse(422, ['success' => false, 'message' => 'Status, kapasitas, atau harga tidak valid.']);
    }
    $sql = 'UPDATE mobil SET id_cabang = ?, nama_mobil = ?, kapasitas = ?, status_mobil = ?, harga_sewa = ?, foto_mobil = COALESCE(?, foto_mobil) WHERE id_mobil = ?';
    $params = [(int)$data['id_cabang'], trim($data['nama_mobil']), (int)$data['kapasitas'], $data['status_mobil'], (float)$data['harga_sewa'], $data['foto_mobil'] ?? null, $id];
    $result = sqlsrv_query($koneksi, $sql, $params);
    if ($result === false) { sqlErrorResponse(); }
    apiResponse(200, ['success' => true, 'message' => 'Data mobil diperbarui.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}

if ($method === 'DELETE') {
    // Database akan menolak penghapusan mobil yang sudah memiliki transaksi peminjaman.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'ID mobil wajib diisi.']); }
    $result = sqlsrv_query($koneksi, 'DELETE FROM mobil WHERE id_mobil = ?', [$id]);
    if ($result === false) { apiResponse(409, ['success' => false, 'message' => 'Mobil tidak dapat dihapus karena mungkin sudah memiliki riwayat peminjaman. Ubah status menjadi Maintenance bila mobil tidak digunakan.']); }
    apiResponse(200, ['success' => true, 'message' => 'Mobil berhasil dihapus.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}
apiResponse(405, ['success' => false, 'message' => 'Method tidak didukung.']);
