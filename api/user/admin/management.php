<?php

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../auth/session.php';
require_once __DIR__ . '/../../../config/UsernameIdHelper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

requireRole('Admin');

$respond = static function (int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $subjects = $pdo->query("SELECT id_mapel, kode_mapel, nama_mapel, status FROM mapel ORDER BY nama_mapel")
            ->fetchAll(PDO::FETCH_ASSOC);
        $users = $pdo->query("SELECT id_user, username_id, nama, jabatan, role, status FROM `user` ORDER BY nama")
            ->fetchAll(PDO::FETCH_ASSOC);
        $classes = $pdo->query("SELECT k.id_kelas, k.id_user, k.kode_kelas, k.status, u.nama AS nama_user FROM kelas k LEFT JOIN `user` u ON u.id_user = k.id_user ORDER BY k.kode_kelas, u.nama")
            ->fetchAll(PDO::FETCH_ASSOC);
        $students = $pdo->query("SELECT s.id_siswa, s.nosis, s.nama, s.gender, s.id_kelas, k.kode_kelas, s.status FROM siswa s JOIN kelas k ON k.id_kelas = s.id_kelas ORDER BY s.nama")
            ->fetchAll(PDO::FETCH_ASSOC);
        $classOptions = $pdo->query("SELECT k.id_kelas, k.kode_kelas, k.status, u.nama AS nama_user FROM kelas k LEFT JOIN `user` u ON u.id_user = k.id_user ORDER BY k.kode_kelas, u.nama")
            ->fetchAll(PDO::FETCH_ASSOC);
        $userOptions = $pdo->query("SELECT id_user, username_id, nama, jabatan, role, status FROM `user` ORDER BY nama")
            ->fetchAll(PDO::FETCH_ASSOC);
        $teachingAssignments = $pdo->query("SELECT m.id_mengajar, m.id_mapel, m.id_user, m.id_kelas, m.status, mp.nama_mapel, u.nama AS nama_guru, k.kode_kelas FROM mengajar m JOIN mapel mp ON mp.id_mapel = m.id_mapel JOIN `user` u ON u.id_user = m.id_user JOIN kelas k ON k.id_kelas = m.id_kelas ORDER BY mp.nama_mapel, u.nama, k.kode_kelas")
            ->fetchAll(PDO::FETCH_ASSOC);
        $schedules = $pdo->query("SELECT j.id_jadwal, j.hari, j.durasi, m.id_mapel, m.id_user, m.id_kelas, m.status, mp.nama_mapel, u.nama AS nama_guru, k.kode_kelas FROM jadwal j JOIN mengajar m ON m.id_mengajar = j.id_mengajar JOIN mapel mp ON mp.id_mapel = m.id_mapel JOIN `user` u ON u.id_user = m.id_user JOIN kelas k ON k.id_kelas = m.id_kelas ORDER BY FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'), k.kode_kelas, mp.nama_mapel")
            ->fetchAll(PDO::FETCH_ASSOC);

        $respond(200, [
            'success' => true,
            'data' => [
                'mapel' => $subjects,
                'mengajar' => $teachingAssignments,
                'user' => $users,
                'siswa' => $students,
                'kelas' => $classes,
                'jadwal' => $schedules,
                'classes' => $classOptions,
                'users' => $userOptions,
                'teachingAssignments' => $teachingAssignments,
            ],
        ]);
    } catch (PDOException $error) {
        $respond(500, ['success' => false, 'message' => 'Data pengaturan gagal dimuat.']);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respond(405, ['success' => false, 'message' => 'Metode permintaan tidak didukung.']);
}

$request = json_decode(file_get_contents('php://input'), true);
if (!is_array($request)) {
    $respond(400, ['success' => false, 'message' => 'Format permintaan tidak valid.']);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $request['csrf_token'] ?? '';
if (!is_string($csrfToken) || !isset($_SESSION['settings_csrf_token'])
    || !hash_equals($_SESSION['settings_csrf_token'], $csrfToken)) {
    $respond(403, ['success' => false, 'message' => 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.']);
}

$type = $request['type'] ?? '';
$action = $request['action'] ?? '';
$allowedTypes = ['mapel', 'mengajar', 'user', 'siswa', 'kelas', 'jadwal'];
if (!in_array($type, $allowedTypes, true) || !in_array($action, ['create', 'update', 'delete', 'bulk_create', 'promote_all', 'bulk_disable', 'bulk_enable', 'bulk_delete', 'reset_password'], true)) {
    $respond(400, ['success' => false, 'message' => 'Jenis data atau aksi tidak valid.']);
}

$tableByType = ['mapel' => 'mapel', 'mengajar' => 'mengajar', 'user' => '`user`', 'siswa' => 'siswa', 'kelas' => 'kelas', 'jadwal' => 'jadwal'];
$idColumnByType = ['mapel' => 'id_mapel', 'mengajar' => 'id_mengajar', 'user' => 'id_user', 'siswa' => 'id_siswa', 'kelas' => 'id_kelas', 'jadwal' => 'id_jadwal'];
$idColumn = $idColumnByType[$type];
$id = filter_var($request['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

if (in_array($action, ['bulk_disable', 'bulk_enable', 'bulk_delete'], true)) {
    $statusEntities = ['mapel', 'mengajar', 'user', 'siswa', 'kelas'];
    $statusAction = in_array($action, ['bulk_disable', 'bulk_enable'], true);
    if (($statusAction && !in_array($type, $statusEntities, true)) || ($action === 'bulk_delete' && $type !== 'user')) {
        $respond(422, ['success' => false, 'message' => 'Aksi ini tidak tersedia untuk jenis data tersebut.']);
    }
    $requestedIds = $request['ids'] ?? null;
    if (!is_array($requestedIds) || count($requestedIds) < 1 || count($requestedIds) > 200) {
        $respond(422, ['success' => false, 'message' => 'Pilih 1 sampai 200 data.']);
    }
    $recordIds = [];
    foreach ($requestedIds as $requestedId) {
        $validId = filter_var($requestedId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($validId === false) {
            $respond(422, ['success' => false, 'message' => 'Pilihan data tidak valid.']);
        }
        $recordIds[] = (int) $validId;
    }
    $recordIds = array_values(array_unique($recordIds));
    if ($type === 'user' && in_array((int) $_SESSION['user_id'], $recordIds, true)) {
        $respond(422, ['success' => false, 'message' => 'Akun yang sedang digunakan tidak dapat dinonaktifkan atau dihapus.']);
    }
    $entityLabel = ['mapel' => 'mata pelajaran', 'mengajar' => 'pengampu', 'user' => 'pengguna', 'siswa' => 'siswa', 'kelas' => 'kelas'][$type];
    $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
    try {
        $countRecords = $pdo->prepare("SELECT COUNT(*) FROM {$tableByType[$type]} WHERE {$idColumn} IN ({$placeholders})");
        $countRecords->execute($recordIds);
        if ((int) $countRecords->fetchColumn() !== count($recordIds)) {
            $respond(404, ['success' => false, 'message' => 'Sebagian data yang dipilih tidak ditemukan. Muat ulang data lalu coba lagi.']);
        }

        if ($statusAction) {
            $newStatus = $action === 'bulk_enable' ? 'Aktif' : 'Nonaktif';
            $currentStatus = $action === 'bulk_enable' ? 'Nonaktif' : 'Aktif';
            $stmt = $pdo->prepare("UPDATE {$tableByType[$type]} SET status = ? WHERE {$idColumn} IN ({$placeholders}) AND status = ?");
            $stmt->execute([$newStatus, ...$recordIds, $currentStatus]);
            $statusVerb = $action === 'bulk_enable' ? 'diaktifkan' : 'dinonaktifkan';
            $respond(200, ['success' => true, 'message' => $stmt->rowCount() . ' ' . $entityLabel . ' berhasil ' . $statusVerb . '.']);
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("DELETE FROM `user` WHERE id_user IN ({$placeholders})");
        $stmt->execute($recordIds);
        $pdo->commit();
        $respond(200, ['success' => true, 'message' => count($recordIds) . ' pengguna berhasil dihapus.']);
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error->getCode() === '23000') {
            $respond(409, ['success' => false, 'message' => 'Sebagian pengguna masih terhubung dengan data lain dan tidak dapat dihapus.']);
        }
        $respond(500, ['success' => false, 'message' => 'Aksi ' . $entityLabel . ' gagal diproses.']);
    }
}

if ($action === 'reset_password') {
    if (!in_array($type, ['user', 'siswa'], true) || !$id) {
        $respond(422, ['success' => false, 'message' => 'Pengguna yang akan direset tidak valid.']);
    }
    $defaultPasswords = [
        'Admin' => 'admin@smkdental',
        'Guru' => 'guru@smkdental',
        'Staff' => 'staff@smkdental',
        'Siswa' => 'siswa@smkdental',
    ];
    try {
        if ($type === 'user') {
            $stmt = $pdo->prepare('SELECT role FROM `user` WHERE id_user = ?');
            $stmt->execute([$id]);
            $role = $stmt->fetchColumn();
        } else {
            $stmt = $pdo->prepare('SELECT 1 FROM siswa WHERE id_siswa = ?');
            $stmt->execute([$id]);
            $role = $stmt->fetchColumn() ? 'Siswa' : null;
        }
        if (!is_string($role) || !isset($defaultPasswords[$role])) {
            $respond(404, ['success' => false, 'message' => 'Pengguna tidak ditemukan atau role tidak valid.']);
        }
        $table = $type === 'user' ? '`user`' : 'siswa';
        $idColumn = $type === 'user' ? 'id_user' : 'id_siswa';
        $stmt = $pdo->prepare("UPDATE {$table} SET password = ? WHERE {$idColumn} = ?");
        $stmt->execute([password_hash($defaultPasswords[$role], PASSWORD_DEFAULT), $id]);
        $respond(200, ['success' => true, 'message' => "Kata sandi berhasil diatur ulang menjadi: {$defaultPasswords[$role]}"]);
    } catch (PDOException $error) {
        $respond(500, ['success' => false, 'message' => 'Kata sandi gagal diatur ulang.']);
    }
}

if ($action === 'bulk_create') {
    if ($type !== 'siswa') {
        $respond(422, ['success' => false, 'message' => 'Impor Excel hanya tersedia untuk data siswa.']);
    }
    $rows = $request['rows'] ?? null;
    if (!is_array($rows) || count($rows) < 1 || count($rows) > 500) {
        $respond(422, ['success' => false, 'message' => 'File harus berisi 1 sampai 500 baris siswa.']);
    }

    $rowNumber = 1;
    $seenNosis = [];
    try {
        $pdo->beginTransaction();
        foreach ($rows as $fields) {
            $rowNumber++;
            if (!is_array($fields)) throw new InvalidArgumentException('Format baris tidak valid.');
            $text = static function (string $key, string $label, int $max) use ($fields): string {
                $value = $fields[$key] ?? '';
                if (!is_string($value)) throw new InvalidArgumentException("Kolom {$label} tidak valid.");
                $value = trim($value);
                if ($value === '' || mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException("Kolom {$label} wajib diisi dan maksimal {$max} karakter.");
                return $value;
            };
            $enumValue = static function (string $key, string $label, array $options) use ($fields): string {
                $value = $fields[$key] ?? null;
                if (!is_string($value) || !in_array($value, $options, true)) throw new InvalidArgumentException("Pilihan pada kolom {$label} tidak valid.");
                return $value;
            };

            $nosis = $text('nosis', 'Nomor Siswa', 30);
            $nama = $text('nama', 'Nama Siswa', 255);
            $gender = $enumValue('gender', 'Jenis Kelamin', ['Laki-Laki', 'Perempuan']);
            $kodeKelas = $enumValue('kode_kelas', 'Kode Kelas', ['XA', 'XB', 'XIA', 'XIB', 'XII']);
            $status = $enumValue('status', 'Status Siswa', ['Aktif', 'Nonaktif']);
            $uniqueKey = mb_strtolower($nosis, 'UTF-8');
            if (isset($seenNosis[$uniqueKey])) throw new InvalidArgumentException("Nomor Siswa {$nosis} muncul lebih dari sekali di file.");
            $duplicate = $pdo->prepare('SELECT 1 FROM siswa WHERE nosis = ? LIMIT 1');
            $duplicate->execute([$nosis]);
            if ($duplicate->fetchColumn()) throw new InvalidArgumentException("Nomor Siswa {$nosis} sudah terdaftar.");

            $classLookup = $pdo->prepare('SELECT id_kelas FROM kelas WHERE kode_kelas = ? ORDER BY id_kelas');
            $classLookup->execute([$kodeKelas]);
            $classIds = $classLookup->fetchAll(PDO::FETCH_COLUMN);
            if (count($classIds) === 0) throw new InvalidArgumentException("Kode Kelas {$kodeKelas} tidak ditemukan.");
            if (count($classIds) > 1) throw new InvalidArgumentException("Kode Kelas {$kodeKelas} dipakai oleh beberapa kelas. Gunakan input manual agar dapat memilih penanggung jawab.");

            $insert = $pdo->prepare('INSERT INTO siswa (nosis, nama, gender, password, id_kelas, status) VALUES (?, ?, ?, ?, ?, ?)');
            $insert->execute([$nosis, $nama, $gender, password_hash('siswa@smkdental', PASSWORD_DEFAULT), (int) $classIds[0], $status]);
            $seenNosis[$uniqueKey] = true;
        }
        $pdo->commit();
        $respond(200, ['success' => true, 'message' => count($rows) . ' siswa berhasil diimpor. Kata sandi bawaan siswa telah diterapkan.']);
    } catch (InvalidArgumentException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $respond(422, ['success' => false, 'message' => "Baris {$rowNumber}: {$error->getMessage()} Tidak ada data yang disimpan."]);
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $error->getCode() === '23000' ? 'relasi data tidak valid atau nomor siswa sudah terdaftar.' : 'gagal disimpan ke database.';
        $respond($error->getCode() === '23000' ? 409 : 500, ['success' => false, 'message' => "Baris {$rowNumber}: {$message} Tidak ada data yang disimpan."]);
    }
}

try {
    if ($action === 'promote_all') {
        if ($type !== 'siswa') $respond(422, ['success' => false, 'message' => 'Aksi kenaikan kelas hanya berlaku untuk siswa.']);

        $promotionTargets = ['XA' => 'XIA', 'XB' => 'XIB', 'XIA' => 'XII', 'XIB' => 'XII'];
        $pdo->beginTransaction();
        $classes = $pdo->query("SELECT id_kelas, kode_kelas FROM kelas WHERE status = 'Aktif' ORDER BY id_kelas FOR UPDATE")
            ->fetchAll(PDO::FETCH_ASSOC);
        $classIdsByCode = [];
        $studentIdsByClass = [];
        foreach ($classes as $class) {
            $classId = (int) $class['id_kelas'];
            $code = (string) $class['kode_kelas'];
            $classIdsByCode[$code][] = $classId;
            $studentsQuery = $pdo->prepare('SELECT id_siswa FROM siswa WHERE id_kelas = ? FOR UPDATE');
            $studentsQuery->execute([$classId]);
            $studentIdsByClass[$classId] = $studentsQuery->fetchAll(PDO::FETCH_COLUMN);
        }

        $studentCount = array_sum(array_map('count', $studentIdsByClass));
        if ($studentCount === 0) throw new InvalidArgumentException('Tidak ada siswa di kelas aktif untuk diproses.');

        foreach ($promotionTargets as $sourceCode => $targetCode) {
            $sourceCount = 0;
            foreach ($classIdsByCode[$sourceCode] ?? [] as $classId) {
                $sourceCount += count($studentIdsByClass[$classId]);
            }
            if ($sourceCount > 0 && count($classIdsByCode[$targetCode] ?? []) !== 1) {
                throw new InvalidArgumentException("Kelas tujuan {$targetCode} harus memiliki tepat satu kelas aktif.");
            }
        }

        $graduatedCount = 0;
        $deletedAttendanceCount = 0;
        foreach ($classIdsByCode['XII'] ?? [] as $classId) {
            $classStudentCount = count($studentIdsByClass[$classId]);
            if ($classStudentCount === 0) continue;
            $deleteAttendance = $pdo->prepare('DELETE FROM absen WHERE id_siswa IN (SELECT id_siswa FROM siswa WHERE id_kelas = ?)');
            $deleteAttendance->execute([$classId]);
            $deletedAttendanceCount += $deleteAttendance->rowCount();
            $deleteStudents = $pdo->prepare('DELETE FROM siswa WHERE id_kelas = ?');
            $deleteStudents->execute([$classId]);
            $graduatedCount += $deleteStudents->rowCount();
        }

        $promotedCount = 0;
        foreach (['XIA', 'XIB', 'XA', 'XB'] as $sourceCode) {
            $targetCode = $promotionTargets[$sourceCode];
            $targetIds = $classIdsByCode[$targetCode] ?? [];
            if (!$targetIds) continue;
            foreach ($classIdsByCode[$sourceCode] ?? [] as $classId) {
                $deleteAttendance = $pdo->prepare('DELETE FROM absen WHERE id_siswa IN (SELECT id_siswa FROM siswa WHERE id_kelas = ?)');
                $deleteAttendance->execute([$classId]);
                $deletedAttendanceCount += $deleteAttendance->rowCount();
                $moveStudents = $pdo->prepare('UPDATE siswa SET id_kelas = ? WHERE id_kelas = ?');
                $moveStudents->execute([(int) $targetIds[0], $classId]);
                $promotedCount += $moveStudents->rowCount();
            }
        }

        $pdo->commit();
        $respond(200, [
            'success' => true,
            'message' => "{$promotedCount} siswa naik kelas; {$graduatedCount} siswa kelas XII lulus dan dihapus bersama {$deletedAttendanceCount} riwayat absensi.",
        ]);
    }

    if ($action === 'delete') {
        if (!$id) $respond(422, ['success' => false, 'message' => 'Data yang akan dihapus tidak valid.']);
        if ($type === 'user' && $id === (int) $_SESSION['user_id']) {
            $respond(422, ['success' => false, 'message' => 'Akun yang sedang digunakan tidak dapat dihapus.']);
        }
        $stmt = $pdo->prepare("DELETE FROM {$tableByType[$type]} WHERE {$idColumn} = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) $respond(404, ['success' => false, 'message' => 'Data tidak ditemukan.']);
        $respond(200, ['success' => true, 'message' => 'Data berhasil dihapus.']);
    }

    if ($action === 'update') {
        if (!$id) $respond(422, ['success' => false, 'message' => 'Data yang akan diubah tidak valid.']);
        $exists = $pdo->prepare("SELECT 1 FROM {$tableByType[$type]} WHERE {$idColumn} = ?");
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) $respond(404, ['success' => false, 'message' => 'Data tidak ditemukan.']);
    }

    $fields = $request['fields'] ?? null;
    if (!is_array($fields)) $respond(422, ['success' => false, 'message' => 'Data formulir tidak valid.']);
    $text = static function (string $key, int $max, bool $required = true) use ($fields): ?string {
        $value = $fields[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException("Kolom {$key} tidak valid.");
        $value = trim($value);
        if ($value === '' && !$required) return null;
        if ($value === '' || mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException("Kolom {$key} wajib diisi dan maksimal {$max} karakter.");
        return $value;
    };
    $enum = static function (string $key, array $allowed) use ($fields): string {
        $value = $fields[$key] ?? null;
        if (!is_string($value) || !in_array($value, $allowed, true)) throw new InvalidArgumentException("Pilihan {$key} tidak valid.");
        return $value;
    };
    $positiveId = static function (string $key) use ($fields): int {
        $value = filter_var($fields[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$value) throw new InvalidArgumentException("Pilihan {$key} tidak valid.");
        return $value;
    };
    $passwordHash = static function (bool $required) use ($fields): ?string {
        $password = $fields['password'] ?? '';
        if (!is_string($password)) throw new InvalidArgumentException('Kata sandi tidak valid.');
        if ($password === '' && !$required) return null;
        if (mb_strlen($password, 'UTF-8') < 8) throw new InvalidArgumentException('Kata sandi minimal 8 karakter.');
        return password_hash($password, PASSWORD_DEFAULT);
    };
    $ensureUnique = static function (string $column, string $value, string $keyColumn) use ($pdo, $tableByType, $type, $id, $action): void {
        $sql = "SELECT 1 FROM {$tableByType[$type]} WHERE {$column} = ?";
        $params = [$value];
        if ($action === 'update') {
            $sql .= " AND {$keyColumn} <> ?";
            $params[] = $id;
        }
        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        if ($stmt->fetchColumn()) throw new InvalidArgumentException('Nilai tersebut sudah digunakan.');
    };

    if ($type === 'user') {
        $nama = $text('nama', 255);
        $jabatan = $text('jabatan', 150);
        $role = $enum('role', ['Admin', 'Staff', 'Guru']);
        $status = $enum('status', ['Aktif', 'Nonaktif']);
        $defaultPasswords = [
            'Admin' => 'admin@smkdental',
            'Guru' => 'guru@smkdental',
            'Staff' => 'staff@smkdental',
        ];
        $password = $action === 'create'
            ? password_hash($defaultPasswords[$role], PASSWORD_DEFAULT)
            : null;
        if ($action === 'create') {
            $usernameId = UsernameIdHelper::generate($pdo, $role);
            $stmt = $pdo->prepare("INSERT INTO `user` (username_id, nama, password, jabatan, role, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$usernameId, $nama, $password, $jabatan, $role, $status]);
            $respond(200, ['success' => true, 'message' => "Pengguna berhasil dibuat. ID: {$usernameId}. Kata sandi bawaan: {$defaultPasswords[$role]}"]);
        } else {
            $currentUser = $pdo->prepare('SELECT role FROM `user` WHERE id_user = ?');
            $currentUser->execute([$id]);
            $currentRole = $currentUser->fetchColumn();
            if ($currentRole === false) $respond(404, ['success' => false, 'message' => 'Data tidak ditemukan.']);

            $sql = 'UPDATE `user` SET nama = ?, jabatan = ?, role = ?, status = ?';
            $params = [$nama, $jabatan, $role, $status];
            if ($currentRole !== $role) {
                $sql = 'UPDATE `user` SET username_id = ?, nama = ?, jabatan = ?, role = ?, status = ?';
                array_unshift($params, UsernameIdHelper::generate($pdo, $role));
            }
            if ($password !== null) { $sql .= ', password = ?'; $params[] = $password; }
            $params[] = $id;
            $stmt = $pdo->prepare($sql . ' WHERE id_user = ?');
            $stmt->execute($params);
        }
    } elseif ($type === 'siswa') {
        $nosis = $text('nosis', 30);
        $nama = $text('nama', 255);
        $gender = $enum('gender', ['Laki-Laki', 'Perempuan']);
        $idKelas = $positiveId('id_kelas');
        $status = $enum('status', ['Aktif', 'Nonaktif']);
        $password = $action === 'create' ? password_hash('siswa@smkdental', PASSWORD_DEFAULT) : $passwordHash(false);
        $ensureUnique('nosis', $nosis, 'id_siswa');
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO siswa (nosis, nama, gender, password, id_kelas, status) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$nosis, $nama, $gender, $password, $idKelas, $status]);
            $respond(200, ['success' => true, 'message' => 'Siswa berhasil dibuat. Kata sandi bawaan: siswa@smkdental']);
        } else {
            $sql = 'UPDATE siswa SET nosis = ?, nama = ?, gender = ?, id_kelas = ?, status = ?';
            $params = [$nosis, $nama, $gender, $idKelas, $status];
            if ($password !== null) { $sql .= ', password = ?'; $params[] = $password; }
            $params[] = $id;
            $stmt = $pdo->prepare($sql . ' WHERE id_siswa = ?');
            $stmt->execute($params);
        }
    } elseif ($type === 'mapel') {
        $kodeMapel = $text('kode_mapel', 50);
        $namaMapel = $text('nama_mapel', 255);
        $status = $enum('status', ['Aktif', 'Nonaktif']);
        $ensureUnique('kode_mapel', $kodeMapel, 'id_mapel');
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO mapel (kode_mapel, nama_mapel, status) VALUES (?, ?, ?)');
            $stmt->execute([$kodeMapel, $namaMapel, $status]);
        } else {
            $stmt = $pdo->prepare('UPDATE mapel SET kode_mapel = ?, nama_mapel = ?, status = ? WHERE id_mapel = ?');
            $stmt->execute([$kodeMapel, $namaMapel, $status, $id]);
        }
    } elseif ($type === 'mengajar') {
        $idMapel = $positiveId('id_mapel');
        $idUser = $positiveId('id_user');
        $idKelas = $positiveId('id_kelas');
        $status = $enum('status', ['Aktif', 'Nonaktif']);
        $teacher = $pdo->prepare("SELECT 1 FROM `user` WHERE id_user = ? AND role = 'Guru'");
        $teacher->execute([$idUser]);
        if (!$teacher->fetchColumn()) throw new InvalidArgumentException('Pengampu harus memilih user dengan role Guru.');
        $duplicateSql = 'SELECT 1 FROM mengajar WHERE id_mapel = ? AND id_user = ? AND id_kelas = ?';
        $duplicateParams = [$idMapel, $idUser, $idKelas];
        if ($action === 'update') {
            $duplicateSql .= ' AND id_mengajar <> ?';
            $duplicateParams[] = $id;
        }
        $duplicate = $pdo->prepare($duplicateSql . ' LIMIT 1');
        $duplicate->execute($duplicateParams);
        if ($duplicate->fetchColumn()) throw new InvalidArgumentException('Guru pengampu untuk mata pelajaran dan kelas tersebut sudah terdaftar.');
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO mengajar (id_mapel, id_user, id_kelas, status) VALUES (?, ?, ?, ?)');
            $stmt->execute([$idMapel, $idUser, $idKelas, $status]);
        } else {
            $stmt = $pdo->prepare('UPDATE mengajar SET id_mapel = ?, id_user = ?, id_kelas = ?, status = ? WHERE id_mengajar = ?');
            $stmt->execute([$idMapel, $idUser, $idKelas, $status, $id]);
        }
    } elseif ($type === 'jadwal') {
        $idMapel = $positiveId('id_mapel');
        $idUser = $positiveId('id_user');
        $idKelas = $positiveId('id_kelas');
        $hari = $enum('hari', ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']);
        $durasi = filter_var($fields['durasi'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 600]]);
        if ($durasi === false) throw new InvalidArgumentException('Durasi harus berupa bilangan bulat antara 1 sampai 600 menit.');
        $teacher = $pdo->prepare("SELECT 1 FROM `user` WHERE id_user = ? AND role = 'Guru'");
        $teacher->execute([$idUser]);
        if (!$teacher->fetchColumn()) throw new InvalidArgumentException('Pengampu harus memilih user dengan role Guru.');
        $assignment = $pdo->prepare('SELECT id_mengajar FROM mengajar WHERE id_mapel = ? AND id_user = ? AND id_kelas = ? ORDER BY id_mengajar LIMIT 1');
        $assignment->execute([$idMapel, $idUser, $idKelas]);
        $idMengajar = $assignment->fetchColumn();
        if (!$idMengajar) {
            $insertAssignment = $pdo->prepare("INSERT INTO mengajar (id_mapel, id_user, id_kelas, status) VALUES (?, ?, ?, 'Aktif')");
            $insertAssignment->execute([$idMapel, $idUser, $idKelas]);
            $idMengajar = (int) $pdo->lastInsertId();
        } else {
            $activateAssignment = $pdo->prepare("UPDATE mengajar SET status = 'Aktif' WHERE id_mengajar = ? AND status <> 'Aktif'");
            $activateAssignment->execute([$idMengajar]);
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO jadwal (id_mengajar, hari, durasi) VALUES (?, ?, ?)');
            $stmt->execute([$idMengajar, $hari, $durasi]);
        } else {
            $stmt = $pdo->prepare('UPDATE jadwal SET id_mengajar = ?, hari = ?, durasi = ? WHERE id_jadwal = ?');
            $stmt->execute([$idMengajar, $hari, $durasi, $id]);
        }
    } else {
        $kodeKelas = $enum('kode_kelas', ['XA', 'XB', 'XIA', 'XIB', 'XII']);
        $idUser = $positiveId('id_user');
        $status = $enum('status', ['Aktif', 'Nonaktif']);
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO kelas (id_user, kode_kelas, status) VALUES (?, ?, ?)');
            $stmt->execute([$idUser, $kodeKelas, $status]);
        } else {
            $stmt = $pdo->prepare('UPDATE kelas SET id_user = ?, kode_kelas = ?, status = ? WHERE id_kelas = ?');
            $stmt->execute([$idUser, $kodeKelas, $status, $id]);
        }
    }

    $respond(200, ['success' => true, 'message' => 'Data berhasil disimpan.']);
} catch (InvalidArgumentException $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $respond(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (PDOException $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($error->getCode() === '23000') {
        $respond(409, ['success' => false, 'message' => 'Data tidak dapat dihapus atau disimpan karena masih terhubung dengan data lain. Periksa relasi atau ubah status menjadi Nonaktif.']);
    }
    $respond(500, ['success' => false, 'message' => 'Perubahan data gagal diproses.']);
}
