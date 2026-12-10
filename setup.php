<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$adminCount = (int) db()->query('SELECT COUNT(*) FROM users WHERE role = "admin"')->fetchColumn();
if ($adminCount > 0) {
    flash('error', 'ระบบมีผู้ดูแลระบบแล้ว กรุณาเข้าสู่ระบบ');
    redirect('login.php');
}
if (current_user() !== null) {
    redirect('admin.php');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim(strtolower((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'กรุณากรอกชื่ออย่างน้อย 2 ตัวอักษร';
    }
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    }
    if (strlen($password) < 12) {
        $errors[] = 'รหัสผ่านผู้ดูแลระบบต้องมีอย่างน้อย 12 ตัวอักษร';
    }
    if ($password !== $confirm) {
        $errors[] = 'รหัสผ่านยืนยันไม่ตรงกัน';
    }

    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->query('SELECT id FROM users WHERE role = "admin" LIMIT 1 FOR UPDATE')->fetch();
            if ($lock !== false) {
                $pdo->rollBack();
                flash('error', 'มีการตั้งค่าผู้ดูแลระบบแล้ว');
                redirect('login.php');
            }
            $insert = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :password_hash, "admin")'
            );
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['user_id'] = $id;
            redirect('admin.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (($exception->errorInfo[0] ?? null) === '23000') {
                $errors[] = 'อีเมลนี้ถูกใช้งานแล้ว';
            } else {
                throw $exception;
            }
        }
    }
}

page_start('ตั้งค่าผู้ดูแลระบบ');
?>
<div class="auth-wrap">
    <a class="brand auth-brand" href="index.php"><img class="brand-logo" src="image/logo.png" alt=""><span>ระบบจองห้องประชุม</span></a>
    <div class="auth-card">
        <div class="auth-heading"><span class="auth-spark"><?= icon('shield') ?></span><p class="eyebrow">FIRST-TIME SETUP</p><h1>สร้างผู้ดูแลระบบ</h1><p class="muted">ทำขั้นตอนนี้ครั้งเดียวหลังติดตั้งฐานข้อมูล</p></div>
        <?php if ($errors !== []): ?><div class="alert alert-error"><ul><?php foreach ($errors as $message): ?><li><?= h($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <label>ชื่อผู้ดูแล<input type="text" name="name" required maxlength="100" value="<?= h($_POST['name'] ?? '') ?>"></label>
            <label>อีเมล<input type="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>"></label>
            <label>รหัสผ่าน <span class="label-hint">อย่างน้อย 12 ตัวอักษร</span><input type="password" name="password" minlength="12" required></label>
            <label>ยืนยันรหัสผ่าน<input type="password" name="confirm_password" minlength="12" required></label>
            <button class="button button-primary button-full" type="submit">สร้างบัญชีผู้ดูแล <?= icon('arrow-right') ?></button>
        </form>
    </div>
    <p class="auth-foot">© <?= date('Y') ?> MeetSpace · ระบบจองห้องประชุม</p>
</div>
<?php page_end(); ?>
