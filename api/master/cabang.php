<?php
// Memuat helper session, koneksi, dan respons JSON.
require_once __DIR__ . '/../api/inisialisasi/persiapan_api.php';
// Endpoint cabang hanya boleh dipakai admin.
requireRole(['admin']);

// Menentukan HTTP method yang dikirim client.
$method = $_SERVER['REQUEST_METHOD'];
// Mengambil ID cabang dari query string untuk operasi detail, ubah, atau hapus.
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($method === 'GET') {
    // Mengambil semua cabang atau satu cabang jika parameter id diberikan.
    $sql = $id > 0 ? 'SELECT id_cabang, nama_cabang, alamat FROM cabang WHERE id_cabang = ?' : 'SELECT id_cabang, nama_cabang, alamat FROM cabang ORDER BY nama_cabang';
    $params = $id > 0 ? [$id] : [];
    $result = sqlsrv_query($koneksi, $sql, $params);
    if ($result === false) { sqlErrorResponse(); }
    $rows = [];
    while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) { $rows[] = $row; }
    apiResponse(200, ['success' => true, 'data' => $rows]);
}

if ($method === 'POST') {
    // Membaca dan memvalidasi data cabang baru.
    $data = readJsonInput();
    requireFields($data, ['nama_cabang', 'alamat']);
    $result = sqlsrv_query($koneksi, 'INSERT INTO cabang (nama_cabang, alamat) OUTPUT INSERTED.id_cabang VALUES (?, ?)', [trim($data['nama_cabang']), trim($data['alamat'])]);
    if ($result === false) { sqlErrorResponse(); }
    $created = fetchOne($result);
    apiResponse(201, ['success' => true, 'message' => 'Cabang berhasil ditambahkan.', 'id_cabang' => $created['id_cabang']]);
}

if ($method === 'PUT') {
    // Memastikan ID tersedia sebelum menjalankan UPDATE.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'Parameter id cabang wajib berupa angka positif.']); }
    $data = readJsonInput();
    requireFields($data, ['nama_cabang', 'alamat']);
    $result = sqlsrv_query($koneksi, 'UPDATE cabang SET nama_cabang = ?, alamat = ? WHERE id_cabang = ?', [trim($data['nama_cabang']), trim($data['alamat']), $id]);
    if ($result === false) { sqlErrorResponse(); }
    apiResponse(200, ['success' => true, 'message' => 'Data cabang diperbarui.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}

if ($method === 'DELETE') {
    // Menghapus cabang hanya jika tidak sedang dipakai tabel lain.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'Parameter id cabang wajib berupa angka positif.']); }
    $result = sqlsrv_query($koneksi, 'DELETE FROM cabang WHERE id_cabang = ?', [$id]);
    if ($result === false) { apiResponse(409, ['success' => false, 'message' => 'Cabang tidak dapat dihapus karena mungkin masih dipakai pegawai, member, atau mobil.']); }
    apiResponse(200, ['success' => true, 'message' => 'Cabang berhasil dihapus jika tidak memiliki relasi.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}

// Menolak method selain GET, POST, PUT, dan DELETE.
apiResponse(405, ['success' => false, 'message' => 'Method tidak didukung.']);
