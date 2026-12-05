<?php
// Memuat koneksi dan fungsi respons API.
require_once __DIR__ . '/../api/inisialisasi/persiapan_api.php';
// Hanya admin yang boleh mengelola data member/customer.
requireRole(['admin']);
$method = $_SERVER['REQUEST_METHOD']; // Membaca method request.
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0; // ID member dari URL.

if ($method === 'GET') {
    // Mengambil data member beserta nama cabang.
    $sql = 'SELECT m.id_member, m.nama_member, m.email, m.nomor_telepon, m.alamat, m.tanggal_registrasi, m.id_cabang, c.nama_cabang FROM member m JOIN cabang c ON c.id_cabang = m.id_cabang';
    $sql .= $id > 0 ? ' WHERE m.id_member = ?' : ' ORDER BY m.id_member DESC';
    $result = sqlsrv_query($koneksi, $sql, $id > 0 ? [$id] : []);
    if ($result === false) { sqlErrorResponse(); }
    $rows = [];
    while ($row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) { $rows[] = $row; }
    apiResponse(200, ['success' => true, 'data' => $rows]);
}

if ($method === 'POST') {
    // Membaca data customer baru.
    $data = readJsonInput();
    requireFields($data, ['nama_member', 'email', 'nomor_telepon', 'alamat', 'id_cabang']);
    // Memastikan format email sederhana dan ID cabang valid.
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || (int)$data['id_cabang'] < 1) {
        apiResponse(422, ['success' => false, 'message' => 'Email atau cabang tidak valid.']);
    }
    // KTP dan SIM dapat kosong karena kolom pada skema sumber memperbolehkan NULL.
    $sql = "INSERT INTO member (nama_member, ktp, sim, alamat, nomor_telepon, email, tanggal_registrasi, id_cabang) OUTPUT INSERTED.id_member VALUES (?, ?, ?, ?, ?, ?, CAST(GETDATE() AS DATE), ?)";
    $params = [trim($data['nama_member']), $data['ktp'] ?? null, $data['sim'] ?? null, trim($data['alamat']), trim($data['nomor_telepon']), trim($data['email']), (int)$data['id_cabang']];
    $result = sqlsrv_query($koneksi, $sql, $params);
    if ($result === false) { sqlErrorResponse(); }
    $created = fetchOne($result);
    apiResponse(201, ['success' => true, 'message' => 'Customer berhasil ditambahkan.', 'id_member' => $created['id_member']]);
}

if ($method === 'PUT') {
    // Memeriksa ID member dan field yang wajib diperbarui.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'ID customer wajib diisi.']); }
    $data = readJsonInput();
    requireFields($data, ['nama_member', 'email', 'nomor_telepon', 'alamat', 'id_cabang']);
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || (int)$data['id_cabang'] < 1) {
        apiResponse(422, ['success' => false, 'message' => 'Email atau cabang tidak valid.']);
    }
    $sql = 'UPDATE member SET nama_member = ?, email = ?, nomor_telepon = ?, alamat = ?, id_cabang = ? WHERE id_member = ?';
    $params = [trim($data['nama_member']), trim($data['email']), trim($data['nomor_telepon']), trim($data['alamat']), (int)$data['id_cabang'], $id];
    $result = sqlsrv_query($koneksi, $sql, $params);
    if ($result === false) { sqlErrorResponse(); }
    apiResponse(200, ['success' => true, 'message' => 'Data customer diperbarui.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}

if ($method === 'DELETE') {
    // Menghapus member hanya jika belum dipakai transaksi dan akun users.
    if ($id < 1) { apiResponse(400, ['success' => false, 'message' => 'ID customer wajib diisi.']); }
    $result = sqlsrv_query($koneksi, 'DELETE FROM member WHERE id_member = ?', [$id]);
    if ($result === false) { apiResponse(409, ['success' => false, 'message' => 'Customer tidak dapat dihapus karena masih terhubung dengan akun atau riwayat peminjaman.']); }
    apiResponse(200, ['success' => true, 'message' => 'Customer berhasil dihapus.', 'affected_rows' => sqlsrv_rows_affected($result)]);
}
apiResponse(405, ['success' => false, 'message' => 'Method tidak didukung.']);
