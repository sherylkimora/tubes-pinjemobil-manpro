<?php
// Memulai session agar API dapat membaca akun yang login melalui aplikasi utama.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Memuat koneksi SQL Server yang sudah digunakan oleh project Pinjemobil.
require_once __DIR__ . '/../../koneksi.php';

// Mengatur respons default sebagai JSON agar mudah dibaca frontend/Postman.
header('Content-Type: application/json; charset=utf-8');

// Mengirim respons JSON lalu menghentikan proses agar kode berikutnya tidak ikut berjalan.
function apiResponse($statusCode, $payload)
{
    http_response_code($statusCode); // Menetapkan HTTP status, misalnya 200 atau 400.
    echo json_encode($payload, JSON_UNESCAPED_UNICODE); // Mengubah array PHP menjadi JSON.
    exit; // Menghentikan eksekusi setelah respons dikirim.
}

// Memastikan hanya role yang diperbolehkan yang dapat memakai endpoint.
function requireRole($allowedRoles)
{
    $currentRole = $_SESSION['role'] ?? ''; // Mengambil role dari session; string kosong jika belum login.
    if (!in_array($currentRole, $allowedRoles, true)) { // Memeriksa role secara ketat.
        apiResponse(403, ['success' => false, 'message' => 'Akses ditolak. Silakan login dengan role yang sesuai.']);
    }
}

// Membaca body JSON pada request POST/PUT/PATCH.
function readJsonInput()
{
    $rawBody = file_get_contents('php://input'); // Membaca isi request yang dikirim client.
    $decoded = json_decode($rawBody, true); // Mengubah JSON menjadi associative array.
    if (!is_array($decoded)) { // Memastikan body benar-benar JSON object/array.
        apiResponse(400, ['success' => false, 'message' => 'Body JSON tidak valid.']);
    }
    return $decoded; // Mengembalikan data agar dapat divalidasi endpoint.
}

// Memastikan nilai wajib tidak kosong.
function requireFields($data, $fields)
{
    foreach ($fields as $field) { // Memeriksa setiap nama kolom yang diwajibkan.
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') { // Menolak nilai kosong.
            apiResponse(422, ['success' => false, 'message' => "Field {$field} wajib diisi."]);
        }
    }
}

// Menangani error SQL dengan pesan generik agar detail database tidak bocor ke pengguna.
function sqlErrorResponse()
{
    error_log(print_r(sqlsrv_errors(), true)); // Menyimpan detail error di log server untuk developer.
    apiResponse(500, ['success' => false, 'message' => 'Terjadi kesalahan database. Periksa log server.']);
}

// Mengambil satu baris hasil query sebagai associative array.
function fetchOne($statement)
{
    $row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC); // Membaca satu record dari hasil SQL.
    return $row ?: null; // Mengembalikan null bila record tidak ditemukan.
}
