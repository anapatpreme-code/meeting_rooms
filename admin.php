<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle_phone_calendar') {
        $enabled = $_POST['enabled'] ?? null;
        if (!is_string($enabled) || !in_array($enabled, ['0', '1'], true)) {
            flash('error', 'สถานะการเพิ่มลงปฏิทินไม่ถูกต้อง');
            redirect('admin.php#settings');
        }

        $statement = $pdo->prepare(
            'INSERT INTO app_settings (setting_key, setting_value)
             VALUES ("phone_calendar_enabled", :insert_value)
             ON DUPLICATE KEY UPDATE setting_value = :update_value'
        );
        $statement->execute(['insert_value' => $enabled, 'update_value' => $enabled]);
        flash('success', $enabled === '1' ? 'เปิดการเพิ่มลงปฏิทินแล้ว' : 'ปิดการเพิ่มลงปฏิทินแล้ว');
        redirect('admin.php#settings');
    }

    if ($action === 'review_booking') {
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string) ($_POST['decision'] ?? '');
        $note = trim((string) ($_POST['review_note'] ?? ''));
        if ($bookingId === false || $bookingId < 1 || !in_array($decision, ['approved', 'rejected'], true)) {
            flash('error', 'ข้อมูลการพิจารณาไม่ถูกต้อง');
            redirect('admin.php#requests');
        }

        $pdo->beginTransaction();
        try {
            $bookingQuery = $pdo->prepare(
                'SELECT id, room_id, starts_at, ends_at, status FROM bookings WHERE id = :id FOR UPDATE'
            );
            $bookingQuery->execute(['id' => $bookingId]);
            $booking = $bookingQuery->fetch();
            if ($booking === false || $booking['status'] !== 'pending') {
                $pdo->rollBack();
                flash('error', 'รายการนี้ได้รับการพิจารณาไปแล้ว');
                redirect('admin.php#requests');
            }
            if ($decision === 'approved') {
                $roomLock = $pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE');
                $roomLock->execute(['id' => $booking['room_id']]);
                $conflict = $pdo->prepare(
                    'SELECT id FROM bookings
                     WHERE room_id = :room_id AND id <> :id
                       AND status IN ("pending", "approved")
                       AND starts_at < :ends_at AND ends_at > :starts_at
                     LIMIT 1'
                );
                $conflict->execute([
                    'room_id' => $booking['room_id'],
                    'id' => $bookingId,
                    'starts_at' => $booking['starts_at'],
                    'ends_at' => $booking['ends_at'],
                ]);
                if ($conflict->fetch() !== false) {
                    $pdo->rollBack();
                    flash('error', 'อนุมัติไม่ได้ เนื่องจากช่วงเวลานี้มีรายการจองอื่นแล้ว');
                    redirect('admin.php#requests');
                }
            }
            $update = $pdo->prepare(
                'UPDATE bookings SET status = :status, review_note = :review_note, reviewed_by = :reviewed_by, reviewed_at = :reviewed_at
                 WHERE id = :id'
            );
            $update->execute([
                'status' => $decision,
                'review_note' => $note !== '' ? mb_substr($note, 0, 500) : null,
                'reviewed_by' => $admin['id'],
                'reviewed_at' => date('Y-m-d H:i:s'),
                'id' => $bookingId,
            ]);
            $pdo->commit();
            flash('success', $decision === 'approved' ? 'อนุมัติการจองแล้ว' : 'ปฏิเสธคำขอจองแล้ว');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        redirect('admin.php#requests');
    }

    if ($action === 'edit_booking') {
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
        $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['requester_name'] ?? ''));
        $groupName = trim((string) ($_POST['group_name'] ?? ''));
        $phone = trim((string) ($_POST['requester_phone'] ?? ''));
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $attendees = filter_var($_POST['attendees'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        $reviewNote = trim((string) ($_POST['review_note'] ?? ''));
        $startInput = (string) ($_POST['starts_at'] ?? '');
        $endInput = (string) ($_POST['ends_at'] ?? '');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $startInput);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endInput);
        $startErrors = DateTimeImmutable::getLastErrors();
        $endErrors = DateTimeImmutable::getLastErrors();
        $invalidStart = $start === false;
        $invalidEnd = $end === false;
        if ($startErrors !== false) {
            $invalidStart = $invalidStart || $startErrors['warning_count'] > 0 || $startErrors['error_count'] > 0;
        }
        if ($endErrors !== false) {
            $invalidEnd = $invalidEnd || $endErrors['warning_count'] > 0 || $endErrors['error_count'] > 0;
        }

        $errors = [];
        if ($bookingId === false || $bookingId < 1 || $roomId === false || $roomId < 1) {
            $errors[] = 'รายการจองหรือห้องประชุมไม่ถูกต้อง';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'ชื่อผู้จองต้องมีความยาว 2 ถึง 100 ตัวอักษร';
        }
        if ($groupName === '' || mb_strlen($groupName) > 100) {
            $errors[] = 'กรุณากรอกกลุ่มไม่เกิน 100 ตัวอักษร';
        }
        if ($phone === '' || mb_strlen($phone) > 30) {
            $errors[] = 'กรุณากรอกเบอร์โทรศัพท์ภายในไม่เกิน 30 ตัวอักษร';
        }
        if ($title === '' || mb_strlen($title) > 160) {
            $errors[] = 'กรุณากรอกหัวข้อการประชุมไม่เกิน 160 ตัวอักษร';
        }
        if (mb_strlen($description) > 1000) {
            $errors[] = 'รายละเอียดเพิ่มเติมต้องไม่เกิน 1,000 ตัวอักษร';
        }
        if ($attendees === false || $attendees < 1 || $attendees > 300) {
            $errors[] = 'จำนวนผู้เข้าร่วมต้องอยู่ระหว่าง 1 ถึง 300 คน';
        }
        if (!in_array($status, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
            $errors[] = 'สถานะการจองไม่ถูกต้อง';
        }
        if (mb_strlen($reviewNote) > 500) {
            $errors[] = 'หมายเหตุต้องไม่เกิน 500 ตัวอักษร';
        }
        if ($invalidStart || $invalidEnd) {
            $errors[] = 'กรุณาระบุวันและเวลาให้ถูกต้อง';
        } elseif ($end <= $start) {
            $errors[] = 'เวลาสิ้นสุดต้องอยู่หลังเวลาเริ่ม';
        } elseif ($end->getTimestamp() - $start->getTimestamp() > 12 * 60 * 60) {
            $errors[] = 'การจองหนึ่งครั้งมีระยะเวลาได้ไม่เกิน 12 ชั่วโมง';
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect('admin.php#bookings');
        }

        $pdo->beginTransaction();
        try {
            $bookingQuery = $pdo->prepare(
                'SELECT id, room_id, status, review_note, reviewed_by, reviewed_at
                 FROM bookings WHERE id = :id FOR UPDATE'
            );
            $bookingQuery->execute(['id' => $bookingId]);
            $booking = $bookingQuery->fetch();
            if ($booking === false) {
                $pdo->rollBack();
                flash('error', 'ไม่พบรายการจองที่ต้องการแก้ไข');
                redirect('admin.php#bookings');
            }

            $roomQuery = $pdo->prepare('SELECT id, capacity, is_active FROM rooms WHERE id = :id FOR UPDATE');
            $roomQuery->execute(['id' => $roomId]);
            $room = $roomQuery->fetch();
            if ($room === false || ((int) $room['is_active'] !== 1 && (int) $room['id'] !== (int) $booking['room_id'])) {
                $pdo->rollBack();
                flash('error', 'ห้องที่เลือกไม่พร้อมให้จอง');
                redirect('admin.php#bookings');
            }
            if ($attendees > (int) $room['capacity']) {
                $pdo->rollBack();
                flash('error', 'จำนวนผู้เข้าร่วมเกินความจุของห้อง');
                redirect('admin.php#bookings');
            }

            if (in_array($status, ['pending', 'approved'], true)) {
                $conflict = $pdo->prepare(
                    'SELECT id FROM bookings
                     WHERE room_id = :room_id AND id <> :id
                       AND status IN ("pending", "approved")
                       AND starts_at < :ends_at AND ends_at > :starts_at
                     LIMIT 1'
                );
                $conflict->execute([
                    'room_id' => $roomId,
                    'id' => $bookingId,
                    'starts_at' => $start->format('Y-m-d H:i:s'),
                    'ends_at' => $end->format('Y-m-d H:i:s'),
                ]);
                if ($conflict->fetch() !== false) {
                    $pdo->rollBack();
                    flash('error', 'บันทึกไม่ได้ เนื่องจากช่วงเวลานี้มีรายการจองอื่นแล้ว');
                    redirect('admin.php#bookings');
                }
            }

            $statusChanged = $status !== $booking['status'];
            $reviewedBy = $booking['reviewed_by'];
            $reviewedAt = $booking['reviewed_at'];
            if ($statusChanged) {
                if (in_array($status, ['approved', 'rejected'], true)) {
                    $reviewedBy = $admin['id'];
                    $reviewedAt = date('Y-m-d H:i:s');
                } else {
                    $reviewedBy = null;
                    $reviewedAt = null;
                }
            }
            $reviewNoteToSave = $booking['review_note'];
            if ($status === 'rejected') {
                $reviewNoteToSave = $reviewNote !== '' ? mb_substr($reviewNote, 0, 500) : null;
            } elseif ($booking['status'] === 'rejected') {
                $reviewNoteToSave = null;
            }

            $update = $pdo->prepare(
                'UPDATE bookings
                 SET room_id = :room_id, requester_name = :requester_name, requester_phone = :requester_phone,
                     group_name = :group_name, title = :title, description = :description, attendees = :attendees,
                     starts_at = :starts_at, ends_at = :ends_at, status = :status,
                     review_note = :review_note, reviewed_by = :reviewed_by, reviewed_at = :reviewed_at
                 WHERE id = :id'
            );
            $update->execute([
                'room_id' => $roomId,
                'requester_name' => $name,
                'group_name' => $groupName,
                'requester_phone' => $phone,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'attendees' => $attendees,
                'starts_at' => $start->format('Y-m-d H:i:s'),
                'ends_at' => $end->format('Y-m-d H:i:s'),
                'status' => $status,
                'review_note' => $reviewNoteToSave,
                'reviewed_by' => $reviewedBy,
                'reviewed_at' => $reviewedAt,
                'id' => $bookingId,
            ]);
            $pdo->commit();
            flash('success', 'บันทึกการแก้ไขรายการจองแล้ว');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        redirect('admin.php#bookings');
    }

    if ($action === 'mark_notification_read') {
        $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if ($notificationId === false || $notificationId < 1) {
            flash('error', 'รายการแจ้งเตือนไม่ถูกต้อง');
        } else {
            $statement = $pdo->prepare(
                'UPDATE admin_notifications SET read_at = :read_at
                 WHERE id = :id AND admin_id = :admin_id AND read_at IS NULL'
            );
            $statement->execute([
                'read_at' => date('Y-m-d H:i:s'),
                'id' => $notificationId,
                'admin_id' => $admin['id'],
            ]);
            flash($statement->rowCount() > 0 ? 'success' : 'error', $statement->rowCount() > 0
                ? 'การแจ้งเตือนถูกทำเครื่องหมายว่าอ่านแล้ว'
                : 'ไม่พบการแจ้งเตือนที่ยังไม่อ่าน');
        }
        redirect('admin.php#notifications');
    }

    if ($action === 'delete_booking') {
        $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
        if ($bookingId === false || $bookingId < 1) {
            flash('error', 'รายการจองไม่ถูกต้อง');
        } else {
            $statement = $pdo->prepare('DELETE FROM bookings WHERE id = :id');
            $statement->execute(['id' => $bookingId]);
            $deleted = $statement->rowCount() > 0;
            flash($deleted ? 'success' : 'error', $deleted
                ? 'ลบรายการจองแล้ว'
                : 'ไม่พบรายการจองที่ต้องการลบ');
        }
        redirect('admin.php#bookings');
    }

    if ($action === 'save_room') {
        $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
        $equipment = trim((string) ($_POST['equipment'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100 || $location === '' || mb_strlen($location) > 150
            || mb_strlen($equipment) > 500 || mb_strlen($description) > 1000
            || $capacity === false || $capacity < 1 || $capacity > 300) {
            flash('error', 'กรุณาตรวจสอบชื่อ ทำเล ความจุ และขนาดข้อมูลของห้อง');
            redirect('admin.php#rooms');
        }
        if ($roomId !== false && $roomId > 0) {
            $pdo->beginTransaction();
            try {
                $roomLock = $pdo->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE');
                $roomLock->execute(['id' => $roomId]);
                if ($roomLock->fetch() === false) {
                    $pdo->rollBack();
                    flash('error', 'ไม่พบห้องประชุมที่ต้องการแก้ไข');
                    redirect('admin.php#rooms');
                }
                $overCapacity = $pdo->prepare(
                    'SELECT COUNT(*) FROM bookings
                     WHERE room_id = :room_id AND status IN ("pending", "approved")
                       AND attendees > :capacity AND ends_at > :now'
                );
                $overCapacity->execute([
                    'room_id' => $roomId,
                    'capacity' => $capacity,
                    'now' => date('Y-m-d H:i:s'),
                ]);
                if ((int) $overCapacity->fetchColumn() > 0) {
                    $pdo->rollBack();
                    flash('error', 'ปรับลดความจุไม่ได้ เพราะมีการจองที่ยืนยันแล้วหรือรออนุมัติซึ่งเกินความจุใหม่');
                    redirect('admin.php#rooms');
                }
                $statement = $pdo->prepare(
                    'UPDATE rooms SET name = :name, location = :location, capacity = :capacity,
                        equipment = :equipment, description = :description WHERE id = :id'
                );
                $statement->execute([
                    'name' => $name, 'location' => $location, 'capacity' => $capacity,
                    'equipment' => $equipment, 'description' => $description, 'id' => $roomId,
                ]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash('success', 'บันทึกข้อมูลห้องประชุมแล้ว');
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO rooms (name, location, capacity, equipment, description)
                 VALUES (:name, :location, :capacity, :equipment, :description)'
            );
            $statement->execute([
                'name' => $name, 'location' => $location, 'capacity' => $capacity,
                'equipment' => $equipment, 'description' => $description,
            ]);
            flash('success', 'เพิ่มห้องประชุมแล้ว');
        }
        redirect('admin.php#rooms');
    }

    if ($action === 'toggle_room') {
        $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
        if ($roomId === false || $roomId < 1) {
            flash('error', 'ห้องประชุมไม่ถูกต้อง');
        } else {
            $statement = $pdo->prepare('UPDATE rooms SET is_active = 1 - is_active WHERE id = :id');
            $statement->execute(['id' => $roomId]);
            flash($statement->rowCount() > 0 ? 'success' : 'error', $statement->rowCount() > 0 ? 'อัปเดตสถานะห้องแล้ว' : 'ไม่พบห้องประชุม');
        }
        redirect('admin.php#rooms');
    }

    if ($action === 'update_user') {
        $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $role = (string) ($_POST['role'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        if ($userId === false || $userId < 1 || !in_array($role, ['admin', 'member'], true)) {
            flash('error', 'ข้อมูลผู้ใช้ไม่ถูกต้อง');
        } elseif ($userId === (int) $admin['id'] && ($role !== 'admin' || $isActive !== 1)) {
            flash('error', 'ไม่สามารถเปลี่ยนสิทธิ์หรือปิดใช้งานบัญชีของตนเองได้');
        } else {
            $statement = $pdo->prepare('UPDATE users SET role = :role, is_active = :is_active WHERE id = :id');
            $statement->execute(['role' => $role, 'is_active' => $isActive, 'id' => $userId]);
            flash('success', 'บันทึกข้อมูลผู้ใช้แล้ว');
        }
        redirect('admin.php#users');
    }

    flash('error', 'ไม่รู้จักคำสั่งที่ส่งมา');
    redirect('admin.php');
}

$pendingBookings = $pdo->query(
    'SELECT b.*, r.name AS room_name, r.location
     FROM bookings b JOIN rooms r ON r.id = b.room_id
     WHERE b.status = "pending" ORDER BY b.starts_at ASC'
)->fetchAll();
$allBookings = $pdo->query(
    'SELECT b.*, r.name AS room_name, r.location
     FROM bookings b JOIN rooms r ON r.id = b.room_id
     ORDER BY b.created_at DESC'
)->fetchAll();
$notificationCountQuery = $pdo->prepare(
    'SELECT COUNT(*) FROM admin_notifications WHERE admin_id = :admin_id AND read_at IS NULL'
);
$notificationCountQuery->execute(['admin_id' => $admin['id']]);
$unreadNotifications = (int) $notificationCountQuery->fetchColumn();
$notificationQuery = $pdo->prepare(
    'SELECT n.id, n.created_at, b.id AS booking_id, b.title, b.requester_name, b.starts_at, r.name AS room_name
     FROM admin_notifications n
     JOIN bookings b ON b.id = n.booking_id
     JOIN rooms r ON r.id = b.room_id
     WHERE n.admin_id = :admin_id AND n.read_at IS NULL
     ORDER BY n.created_at DESC, n.id DESC'
);
$notificationQuery->execute(['admin_id' => $admin['id']]);
$notifications = $notificationQuery->fetchAll();
$rooms = $pdo->query('SELECT * FROM rooms ORDER BY is_active DESC, name')->fetchAll();
$users = $pdo->query('SELECT id, name, email, role, is_active, created_at FROM users ORDER BY created_at DESC LIMIT 200')->fetchAll();
$phoneCalendarEnabled = app_setting($pdo, 'phone_calendar_enabled', '1') === '1';
$totals = $pdo->query(
    'SELECT
        (SELECT COUNT(*) FROM rooms WHERE is_active = 1) AS active_rooms,
        (SELECT COUNT(*) FROM users WHERE is_active = 1) AS active_users,
        (SELECT COUNT(*) FROM bookings WHERE status = "pending") AS pending_requests,
        (SELECT COUNT(*) FROM bookings WHERE status = "approved") AS approved_bookings'
)->fetch();

page_start('จัดการระบบ', 'admin');
?>
<section class="page-intro"><div><p class="eyebrow">ADMIN CONSOLE</p><h1>จัดการระบบ</h1><p class="muted">ดูแลห้องประชุม คำขอจอง และบัญชีผู้ใช้จากที่เดียว</p></div></section>
<section class="stats-grid admin-stats">
    <article class="stat-card"><div class="stat-icon violet"><?= icon('building') ?></div><div><span class="stat-label">ห้องที่เปิดใช้งาน</span><strong><?= (int) $totals['active_rooms'] ?></strong></div></article>
    <article class="stat-card"><div class="stat-icon peach"><?= icon('clock') ?></div><div><span class="stat-label">คำขอรออนุมัติ</span><strong><?= (int) $totals['pending_requests'] ?></strong></div></article>
    <article class="stat-card"><div class="stat-icon mint"><?= icon('users') ?></div><div><span class="stat-label">สมาชิกที่ใช้งาน</span><strong><?= (int) $totals['active_users'] ?></strong></div></article>
    <article class="stat-card"><div class="stat-icon sky"><?= icon('check-circle') ?></div><div><span class="stat-label">การจองที่อนุมัติ</span><strong><?= (int) $totals['approved_bookings'] ?></strong></div></article>
</section>
<nav class="admin-tabs"><a href="#requests">คำขอจอง <span><?= count($pendingBookings) ?></span></a><a href="#bookings">รายการจอง</a><a href="#notifications">แจ้งเตือน <span><?= $unreadNotifications ?></span></a><a href="#settings">ตั้งค่าระบบ</a><a href="#rooms">ห้องประชุม</a><a href="#users">ผู้ใช้งาน</a></nav>
<section class="admin-section" id="settings">
    <div class="section-heading"><div><p class="eyebrow">CALENDAR INTEGRATION</p><h2>ปฏิทินโทรศัพท์</h2></div></div>
    <div class="admin-setting-row">
        <div class="admin-setting-copy">
            <strong>เพิ่มรายการจองลงในปฏิทินมือถือ</strong>
            <p class="muted">ผู้จองจะดาวน์โหลดไฟล์ .ics ได้หลังรายการได้รับอนุมัติ และยืนยันก่อนดาวน์โหลดทุกครั้ง</p>
            <span class="status <?= $phoneCalendarEnabled ? 'status-approved' : 'status-cancelled' ?>"><?= $phoneCalendarEnabled ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></span>
        </div>
        <form method="post" data-confirm="<?= $phoneCalendarEnabled ? 'ปิดการเพิ่มรายการลงปฏิทินสำหรับผู้ใช้ทั้งหมดหรือไม่?' : 'เปิดการเพิ่มรายการลงปฏิทินสำหรับผู้ใช้ทั้งหมดหรือไม่?' ?>">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="toggle_phone_calendar">
            <input type="hidden" name="enabled" value="<?= $phoneCalendarEnabled ? '0' : '1' ?>">
            <button class="button <?= $phoneCalendarEnabled ? 'button-reject' : 'button-approve' ?>" type="submit">
                <?= icon('calendar') ?> <?= $phoneCalendarEnabled ? 'ปิดการใช้งาน' : 'เปิดการใช้งาน' ?>
            </button>
        </form>
    </div>
</section>
<section class="admin-section" id="notifications">
    <div class="section-heading"><div><p class="eyebrow">NEW RESERVATIONS</p><h2>การแจ้งเตือน <span class="notification-count"><?= $unreadNotifications ?></span></h2></div></div>
    <?php if ($notifications === []): ?>
        <div class="empty-panel compact-empty"><span class="empty-icon"><?= icon('bell') ?></span><strong>ไม่มีการแจ้งเตือนใหม่</strong><p>คำขอจองใหม่จะแสดงที่นี่</p></div>
    <?php else: ?>
        <div class="admin-notification-list">
            <?php foreach ($notifications as $notification): ?>
                <article class="admin-notification">
                    <div><strong>มีคำขอจองห้องใหม่</strong><p><?= h($notification['requester_name']) ?> · <?= h($notification['title']) ?></p><small><?= h($notification['room_name']) ?> · <?= h(format_datetime($notification['starts_at'])) ?> · แจ้งเมื่อ <?= h(format_datetime($notification['created_at'])) ?></small></div>
                    <div class="table-actions"><a class="button-link" href="#bookings">ดูรายการ</a><form method="post"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="mark_notification_read"><input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>"><button class="button-link" type="submit">ทำเครื่องหมายว่าอ่านแล้ว</button></form></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<section class="admin-section" id="requests">
    <div class="section-heading"><div><p class="eyebrow">BOOKING APPROVAL</p><h2>คำขอรออนุมัติ</h2></div></div>
    <?php if ($pendingBookings === []): ?><div class="empty-panel compact-empty"><span class="empty-icon"><?= icon('check-circle') ?></span><strong>ไม่มีคำขอที่รอพิจารณา</strong><p>คำขอใหม่จะแสดงที่นี่</p></div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>การประชุม</th><th>ผู้จอง</th><th>ห้อง / เวลา</th><th>ผู้เข้าร่วม</th><th>พิจารณา</th></tr></thead><tbody>
        <?php foreach ($pendingBookings as $booking): ?><tr><td><strong><?= h($booking['title']) ?></strong><small class="cell-sub"><?= h($booking['description'] ?: 'ไม่มีรายละเอียด') ?></small></td>        <td><?= h($booking['requester_name']) ?><small class="cell-sub">กลุ่ม <?= h($booking['group_name'] ?: 'ไม่ระบุ') ?></small><?php if ($booking['requester_phone']): ?><small class="cell-sub">เบอร์ภายใน <?= h($booking['requester_phone']) ?></small><?php endif; ?></td><td><?= h($booking['room_name']) ?><small class="cell-sub"><?= h(format_datetime($booking['starts_at'])) ?> – <?= h(date('H:i', strtotime($booking['ends_at']))) ?></small></td><td><?= (int) $booking['attendees'] ?> คน</td><td><form method="post" class="review-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="review_booking"><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><input type="text" name="review_note" maxlength="500" placeholder="หมายเหตุ (ไม่บังคับ)"><div><button class="button button-approve" name="decision" value="approved" type="submit">อนุมัติ</button><button class="button button-reject" name="decision" value="rejected" type="submit">ปฏิเสธ</button></div></form></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<section class="admin-section" id="bookings">
    <div class="section-heading"><div><p class="eyebrow">BOOKING MANAGEMENT</p><h2>รายการจองทุกสถานะ</h2></div></div>
    <form method="post" class="room-admin-form booking-admin-form" data-booking-admin-form>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="edit_booking">
        <input type="hidden" name="booking_id" value="" data-booking-edit-id>
        <div class="form-card-heading"><h3 data-booking-form-title>แก้ไขรายการจอง</h3></div>
        <div class="booking-edit-grid">
            <label>ชื่อผู้จอง<input type="text" name="requester_name" maxlength="100" required></label>
            <label>กลุ่ม<input type="text" name="group_name" maxlength="100" required></label>
            <label>เบอร์โทรศัพท์ภายใน<input type="tel" name="requester_phone" maxlength="30" required></label>
            <label>หัวข้อการประชุม<input type="text" name="title" maxlength="160" required></label>
            <label>ห้องประชุม<select name="room_id" required><?php foreach ($rooms as $room): ?><option value="<?= (int) $room['id'] ?>" data-capacity="<?= (int) $room['capacity'] ?>"><?= h($room['name']) ?><?= (int) $room['is_active'] === 1 ? '' : ' (ปิดใช้งาน)' ?></option><?php endforeach; ?></select></label>
            <label>วันที่และเวลาเริ่ม<input type="datetime-local" name="starts_at" required></label>
            <label>วันที่และเวลาสิ้นสุด<input type="datetime-local" name="ends_at" required></label>
            <label>จำนวนผู้เข้าร่วม<input type="number" name="attendees" min="1" max="300" required></label>
            <label>สถานะ<select name="status" required><option value="pending">รออนุมัติ</option><option value="approved">อนุมัติแล้ว</option><option value="rejected">ไม่อนุมัติ</option><option value="cancelled">ยกเลิกแล้ว</option></select></label>
            <label class="booking-edit-note">หมายเหตุการปฏิเสธ<textarea name="review_note" rows="2" maxlength="500" placeholder="กรอกเหตุผลเมื่อเลือกไม่อนุมัติ"></textarea></label>
            <label class="booking-edit-description">รายละเอียดเพิ่มเติม<textarea name="description" rows="2" maxlength="1000"></textarea></label>
        </div>
        <div class="form-actions"><button class="button button-primary" type="submit">บันทึกการแก้ไข</button><button class="button button-light" type="button" data-booking-form-cancel>ยกเลิก</button></div>
    </form>
    <?php if ($allBookings === []): ?>
        <div class="empty-panel compact-empty"><span class="empty-icon"><?= icon('clipboard-list') ?></span><strong>ยังไม่มีรายการจอง</strong><p>รายการจองของผู้ใช้จะแสดงที่นี่พร้อมสถานะปัจจุบัน</p></div>
    <?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>การจอง / ผู้จอง</th><th>ห้อง / เวลา</th><th>ผู้เข้าร่วม</th><th>สถานะ</th><th>จัดการ</th></tr></thead><tbody>
        <?php foreach ($allBookings as $booking): ?>
            <?php $bookingForEdit = [
                'id' => (int) $booking['id'],
                'room_id' => (int) $booking['room_id'],
                'requester_name' => $booking['requester_name'],
                'group_name' => $booking['group_name'],
                'requester_phone' => $booking['requester_phone'],
                'title' => $booking['title'],
                'description' => $booking['description'] ?? '',
                'attendees' => (int) $booking['attendees'],
                'starts_at' => date('Y-m-d\TH:i', strtotime($booking['starts_at'])),
                'ends_at' => date('Y-m-d\TH:i', strtotime($booking['ends_at'])),
                'status' => $booking['status'],
                'review_note' => $booking['status'] === 'rejected' ? (string) ($booking['review_note'] ?? '') : '',
            ]; ?>
            <tr>
                <td>
                    <strong><?= h($booking['title']) ?></strong>
                    <small class="cell-sub"><?= h($booking['requester_name']) ?> · กลุ่ม <?= h($booking['group_name'] ?: 'ไม่ระบุ') ?> · <?= h($booking['requester_phone']) ?></small>
                    <?php if ($booking['status'] === 'rejected'): ?>
                        <small class="cell-sub rejection-note"><strong>เหตุผลที่ปฏิเสธ:</strong> <?= h($booking['review_note'] ?: 'ไม่ได้ระบุเหตุผล') ?></small>
                    <?php endif; ?>
                </td>
                <td><?= h($booking['room_name']) ?><small class="cell-sub"><?= h(format_datetime($booking['starts_at'])) ?> – <?= h(date('H:i', strtotime($booking['ends_at']))) ?></small></td>
                <td><?= (int) $booking['attendees'] ?> คน</td>
                <td><span class="status status-<?= h($booking['status']) ?>"><?= h(status_label($booking['status'])) ?></span></td>
                <td><div class="table-actions"><button class="button-link" type="button" data-edit-booking data-booking="<?= h(json_encode($bookingForEdit, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">แก้ไข</button><form method="post" data-confirm="ต้องการลบรายการจองนี้ถาวรหรือไม่?"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete_booking"><input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>"><button class="button-link danger-link" type="submit">ลบ</button></form></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<section class="admin-section" id="rooms">
    <div class="section-heading"><div><p class="eyebrow">SPACE MANAGEMENT</p><h2>จัดการห้องประชุม</h2></div><button class="button button-primary" type="button" data-room-form-toggle><?= icon('plus') ?> เพิ่มห้อง</button></div>
    <form method="post" class="room-admin-form" data-room-admin-form>
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="save_room"><input type="hidden" name="room_id" value="" data-admin-room-id>
        <div class="form-card-heading"><h3 data-admin-form-title>เพิ่มห้องประชุม</h3></div>
        <div class="form-row"><label>ชื่อห้อง<input type="text" name="name" maxlength="100" required></label><label>ทำเล / ชั้น<input type="text" name="location" maxlength="150" required placeholder="เช่น ชั้น 3 อาคาร A"></label><label>ความจุ (คน)<input type="number" name="capacity" min="1" max="300" required></label></div>
        <label>อุปกรณ์ (คั่นด้วย ,)<input type="text" name="equipment" maxlength="500" placeholder="จอโปรเจกเตอร์, กระดานไวท์บอร์ด, Video Conference"></label>
        <label>รายละเอียด<textarea name="description" rows="2" maxlength="1000"></textarea></label>
        <div class="form-actions"><button class="button button-primary" type="submit">บันทึกห้อง</button><button class="button button-light" type="button" data-room-form-cancel>ยกเลิก</button></div>
    </form>
    <div class="table-wrap"><table><thead><tr><th>ชื่อห้อง</th><th>ทำเล</th><th>ความจุ</th><th>อุปกรณ์</th><th>สถานะ</th><th></th></tr></thead><tbody>
    <?php foreach ($rooms as $room): ?><tr><td><strong><?= h($room['name']) ?></strong></td><td><?= h($room['location']) ?></td><td><?= (int) $room['capacity'] ?> คน</td><td><?= h($room['equipment']) ?></td><td><span class="status <?= (int) $room['is_active'] === 1 ? 'status-approved' : 'status-cancelled' ?>"><?= (int) $room['is_active'] === 1 ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></span></td><td><div class="table-actions"><button class="button-link" type="button" data-edit-room data-room="<?= h(json_encode($room, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>">แก้ไข</button><form method="post" data-confirm="ต้องการเปลี่ยนสถานะห้องนี้หรือไม่?"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_room"><input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>"><button class="button-link <?= (int) $room['is_active'] === 1 ? 'danger-link' : '' ?>" type="submit"><?= (int) $room['is_active'] === 1 ? 'ปิดใช้งาน' : 'เปิดใช้งาน' ?></button></form></div></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<section class="admin-section" id="users">
    <div class="section-heading"><div><p class="eyebrow">ACCOUNT MANAGEMENT</p><h2>ผู้ใช้งาน</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>ชื่อ</th><th>อีเมล</th><th>สิทธิ์ / สถานะ</th><th>จัดการ</th></tr></thead><tbody>
    <?php foreach ($users as $account): $isSelf = (int) $account['id'] === (int) $admin['id']; ?><tr><td><strong><?= h($account['name']) ?></strong><small class="cell-sub">สมัคร <?= h(date('d/m/Y', strtotime($account['created_at']))) ?></small></td><td><?= h($account['email']) ?></td><td><form method="post" class="user-edit-form"><input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="update_user"><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><?php if ($isSelf): ?><input type="hidden" name="role" value="admin"><input type="hidden" name="is_active" value="1"><?php endif; ?><select name="role" <?= $isSelf ? 'disabled' : '' ?>><option value="member" <?= $account['role'] === 'member' ? 'selected' : '' ?>>สมาชิก</option><option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>ผู้ดูแลระบบ</option></select><label class="checkbox-label"><input type="checkbox" name="is_active" value="1" <?= (int) $account['is_active'] === 1 ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>> เปิดใช้งาน</label></td><td><button class="button button-light button-small" type="submit">บันทึก</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div>
</section>
<?php page_end(); ?>
