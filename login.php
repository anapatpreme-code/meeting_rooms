<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
if (current_user() !== null) {
    redirect('admin.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim(strtolower((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $statement = db()->prepare('SELECT id, password_hash, role, is_active FROM users WHERE email = :email LIMIT 1');
    $statement->execute(['email' => $email]);
    $account = $statement->fetch();

    if ($account !== false && $account['role'] === 'admin'
        && (int) $account['is_active'] === 1 && password_verify($password, $account['password_hash'])) {
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['user_id'] = (int) $account['id'];
        redirect('admin.php');
    }

    $error = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
}

page_start('เข้าสู่ระบบ', 'auth');
?>
<main class="auth-page">
<div class="auth-wrap">
    <a class="brand auth-brand" href="index.php"><img class="brand-logo" src="image/logo.png" alt=""><span>ระบบจองห้องประชุม</span></a>
    <div class="auth-card">
        <div class="auth-heading"><span class="auth-spark"><?= icon('shield') ?></span><p class="eyebrow">ADMIN ACCESS</p><h1>สำหรับผู้ดูแลระบบ</h1><p class="muted">เข้าสู่ระบบเพื่อจัดการห้องและอนุมัติคำขอจอง</p></div>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
        <?php if (($message = flash('error')) !== null): ?><div class="alert alert-error"><?= h($message) ?></div><?php endif; ?>
        <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <label>อีเมล<input type="email" name="email" autocomplete="email" placeholder="name@company.com" required value="<?= h($_POST['email'] ?? '') ?>"></label>
            <label>รหัสผ่าน<input type="password" name="password" autocomplete="current-password" placeholder="กรอกรหัสผ่าน" required></label>
            <button class="button button-primary button-full" type="submit">เข้าสู่ระบบ <?= icon('arrow-right') ?></button>
        </form>
        <p class="auth-switch"><a href="setup.php">ตั้งค่าผู้ดูแลระบบครั้งแรก</a></p>
        <p class="auth-switch"><a href="index.php">กลับไปหน้าปฏิทินห้องประชุม</a></p>
    </div>
    <p class="auth-foot">© <?= date('Y') ?> MeetSpace · ระบบจองห้องประชุม</p>
</div>
</main>
<?php page_end(); ?>
