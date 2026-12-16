<?php
require_once 'db.php';

// Proses Simpan Data Baru atau Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'tambah') {
        $codename = trim($_POST['codename']);
        $class = $_POST['class'];
        $elite = (int)$_POST['elite_level'];

        $sql = "INSERT INTO operators (codename, class, elite_level) VALUES (?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("ssi", $codename, $class, $elite);
        $stmt->execute();
    } 
    elseif ($aksi === 'ubah') {
        $id = (int)$_POST['id'];
        $codename = trim($_POST['codename']);
        $class = $_POST['class'];
        $elite = (int)$_POST['elite_level'];

        $sql = "UPDATE operators SET codename = ?, class = ?, elite_level = ? WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("ssii", $codename, $class, $elite, $id);
        $stmt->execute();
    } 
    elseif ($aksi === 'hapus') {
        $id = (int)$_POST['id'];
        $sql = "DELETE FROM operators WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
    }

    header('Location: index.php');
    exit;
}

// Cek apakah sedang mode edit
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM operators WHERE id = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $res = $stmt->get_result();
    $edit_data = $res->fetch_assoc();
}

// Ambil semua data operator
$query = "SELECT * FROM operators ORDER BY id DESC";
$result = $db->query($query);
$operators = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$classList = ['Vanguard', 'Guard', 'Sniper', 'Caster', 'Defender', 'Medic', 'Supporter', 'Specialist'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rhodes Island - Operator Roster</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background-color: #f4f6f8;
            color: #212529;
        }

        /* Top Navbar */
        .navbar {
            background-color: #212529;
            color: #ffffff;
            padding: 14px 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .navbar-content {
            max-width: 1140px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .navbar-brand {
            font-size: 19px;
            font-weight: 700;
            color: #ffffff;
            text-decoration: none;
        }

        .navbar-subtitle {
            font-size: 13px;
            color: #adb5bd;
        }

        /* Container & Grid Layout (2 Kolom) */
        .container {
            max-width: 1140px;
            margin: 25px auto;
            padding: 0 15px;
        }

        .row {
            display: flex;
            gap: 24px;
            align-items: flex-start;
        }

        .col-form {
            flex: 0 0 360px;
        }

        .col-table {
            flex: 1;
            min-width: 0;
        }

        @media (max-width: 850px) {
            .row {
                flex-direction: column;
            }
            .col-form, .col-table {
                width: 100%;
                flex: none;
            }
        }

        /* Card Component */
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            overflow: hidden;
        }

        .card-header {
            padding: 14px 18px;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-body {
            padding: 20px;
        }

        /* Form Controls */
        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 6px;
        }

        .form-control,
        .form-select {
            width: 100%;
            padding: 8px 12px;
            font-size: 14px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background-color: #ffffff;
            color: #334155;
            outline: none;
            transition: border-color 0.15s ease-in-out;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #0d6efd;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.15);
        }

        .btn-group {
            display: flex;
            gap: 10px;
            margin-top: 18px;
        }

        .btn-primary {
            width: 100%;
            padding: 9px 16px;
            background-color: #0d6efd;
            border: 1px solid #0d6efd;
            color: #ffffff;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-align: center;
        }

        .btn-primary:hover {
            background-color: #0b5ed7;
        }

        .btn-cancel {
            padding: 9px 16px;
            background-color: transparent;
            border: 1px solid #6c757d;
            color: #6c757d;
            border-radius: 6px;
            font-size: 14px;
            text-decoration: none;
            text-align: center;
        }

        .btn-cancel:hover {
            background-color: #6c757d;
            color: #ffffff;
        }

        /* Table Component */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            background: #f8fafc;
            padding: 12px 16px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            font-weight: 600;
            border-bottom: 1px solid #e2e8f0;
        }

        td {
            padding: 13px 16px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 14px;
            color: #334155;
            vertical-align: middle;
        }

        tbody tr:hover {
            background-color: #f8fafc;
        }

        .text-end {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .empty-row {
            padding: 30px;
            color: #64748b;
            font-size: 13px;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 3px 8px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 4px;
            line-height: 1.3;
        }

        .badge-class {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #334155;
        }

        .badge-count {
            background-color: #6c757d;
            color: #ffffff;
            font-size: 12px;
            font-weight: 500;
        }

        .badge-e0 {
            background-color: #6c757d;
            color: #ffffff;
        }

        .badge-e1 {
            background-color: #0dcaf0;
            color: #000000;
        }

        .badge-e2 {
            background-color: #ffc107;
            color: #000000;
        }

        /* Action Buttons */
        .btn-action-edit {
            display: inline-block;
            padding: 3px 9px;
            font-size: 12px;
            color: #0d6efd;
            border: 1px solid #0d6efd;
            border-radius: 4px;
            text-decoration: none;
            background: transparent;
            margin-right: 4px;
        }

        .btn-action-edit:hover {
            background-color: #0d6efd;
            color: #ffffff;
        }

        .btn-action-delete {
            padding: 3px 9px;
            font-size: 12px;
            color: #dc3545;
            border: 1px solid #dc3545;
            border-radius: 4px;
            background: transparent;
            cursor: pointer;
        }

        .btn-action-delete:hover {
            background-color: #dc3545;
            color: #ffffff;
        }
    </style>
</head>
<body>

<nav class="navbar">
    <div class="navbar-content">
        <a href="index.php" class="navbar-brand">Rhodes Island</a>
        <span class="navbar-subtitle">Personnel Management System</span>
    </div>
</nav>

<div class="container">
    <div class="row">
        <!-- Kolom Kiri: Form -->
        <div class="col-form">
            <div class="card">
                <div class="card-header">
                    <?= $edit_data ? 'Edit Data Operator' : 'Perekrutan Operator' ?>
                </div>
                <div class="card-body">
                    <form action="index.php" method="POST">
                        <input type="hidden" name="aksi" value="<?= $edit_data ? 'ubah' : 'tambah' ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id" value="<?= (int)$edit_data['id'] ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label class="form-label" for="codename">Codename</label>
                            <input type="text" id="codename" name="codename" class="form-control" 
                                   required placeholder="Contoh: Amiya, SilverAsh"
                                   value="<?= $edit_data ? htmlspecialchars($edit_data['codename']) : '' ?>">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="class">Class / Role</label>
                            <select id="class" name="class" class="form-select" required>
                                <option value="">-- Pilih Class --</option>
                                <?php foreach ($classList as $c): ?>
                                    <option value="<?= $c ?>" <?= ($edit_data && $edit_data['class'] === $c) ? 'selected' : '' ?>>
                                        <?= $c ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="elite_level">Elite Level</label>
                            <select id="elite_level" name="elite_level" class="form-select">
                                <option value="0" <?= ($edit_data && $edit_data['elite_level'] == 0) ? 'selected' : '' ?>>Elite 0 (Dasar)</option>
                                <option value="1" <?= ($edit_data && $edit_data['elite_level'] == 1) ? 'selected' : '' ?>>Elite 1</option>
                                <option value="2" <?= ($edit_data && $edit_data['elite_level'] == 2) ? 'selected' : '' ?>>Elite 2 (Maksimal)</option>
                            </select>
                        </div>

                        <div class="btn-group">
                            <button type="submit" class="btn-primary">
                                <?= $edit_data ? 'Simpan Perubahan' : 'Rekrut Operator' ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="index.php" class="btn-cancel">Batal</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Roster Tabel -->
        <div class="col-table">
            <div class="card">
                <div class="card-header">
                    <span>Roster Operator</span>
                    <span class="badge badge-count"><?= count($operators) ?> Operator</span>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Codename</th>
                                <th>Class</th>
                                <th>Promosi</th>
                                <th style="width: 140px;" class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($operators)): ?>
                                <tr>
                                    <td colspan="5" class="text-center empty-row">
                                        Belum ada operator terdaftar. Silakan rekrut operator baru melalui formulir.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($operators as $op): ?>
                                    <tr>
                                        <td style="color: #64748b; font-size: 13px;"><?= $no++ ?></td>
                                        <td style="font-weight: 600; color: #1e293b;"><?= htmlspecialchars($op['codename']) ?></td>
                                        <td>
                                            <span class="badge badge-class">
                                                <?= htmlspecialchars($op['class']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ((int)$op['elite_level'] === 2): ?>
                                                <span class="badge badge-e2">Elite 2</span>
                                            <?php elseif ((int)$op['elite_level'] === 1): ?>
                                                <span class="badge badge-e1">Elite 1</span>
                                            <?php else: ?>
                                                <span class="badge badge-e0">Elite 0</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="index.php?edit=<?= (int)$op['id'] ?>" class="btn-action-edit">Edit</a>
                                            <form action="index.php" method="POST" style="display: inline-block;" onsubmit="return confirm('Berhentikan operator <?= htmlspecialchars($op['codename']) ?> dari roster?');">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="id" value="<?= (int)$op['id'] ?>">
                                                <button type="submit" class="btn-action-delete">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
