<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$pdo = db();
$errors = [];
$name = trim((string) ($_POST['requester_name'] ?? ''));
$groupName = trim((string) ($_POST['group_name'] ?? ''));
$phone = trim((string) ($_POST['requester_phone'] ?? ''));
$selectedRoom = filter_input(INPUT_GET, 'room', FILTER_VALIDATE_INT) ?: 0;
$filters = [
    'capacity' => max(0, (int) ($_GET['capacity'] ?? 0)),
    'search' => trim((string) ($_GET['search'] ?? '')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT);
    $title = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $name = trim((string) ($_POST['requester_name'] ?? ''));
    $groupName = trim((string) ($_POST['group_name'] ?? ''));
    $phone = trim((string) ($_POST['requester_phone'] ?? ''));
    $attendees = filter_var($_POST['attendees'] ?? null, FILTER_VALIDATE_INT);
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

    if ($roomId === false || $roomId < 1) {
        $errors[] = 'กรุณาเลือกห้องประชุม';
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'กรุณากรอกชื่อผู้จองอย่างน้อย 2 ตัวอักษร';
    }
    if ($groupName === '' || mb_strlen($groupName) > 100) {
        $errors[] = 'กรุณากรอกกลุ่ม (ไม่เกิน 100 ตัวอักษร)';
    }
    if ($phone === '') {
        $errors[] = 'กรุณากรอกเบอร์โทรศัพท์ภายใน';
    } elseif (mb_strlen($phone) > 30) {
        $errors[] = 'เบอร์โทรศัพท์ภายในต้องไม่เกิน 30 ตัวอักษร';
    }
    if ($title === '' || mb_strlen($title) > 160) {
        $errors[] = 'กรุณากรอกหัวข้อการประชุม (ไม่เกิน 160 ตัวอักษร)';
    }
    if (mb_strlen($description) > 1000) {
        $errors[] = 'รายละเอียดเพิ่มเติมต้องไม่เกิน 1,000 ตัวอักษร';
    }
    if ($attendees === false || $attendees < 1 || $attendees > 300) {
        $errors[] = 'จำนวนผู้เข้าร่วมต้องอยู่ระหว่าง 1 ถึง 300 คน';
    }
    if ($invalidStart || $invalidEnd) {
        $errors[] = 'กรุณาระบุวันและเวลาให้ถูกต้อง';
    } elseif ($start <= new DateTimeImmutable('now') || $end <= $start) {
        $errors[] = 'เวลาเริ่มต้องอยู่ในอนาคตและก่อนเวลาสิ้นสุด';
    } elseif ($end->getTimestamp() - $start->getTimestamp() > 12 * 60 * 60) {
        $errors[] = 'การจองหนึ่งครั้งมีระยะเวลาได้ไม่เกิน 12 ชั่วโมง';
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();
            $roomQuery = $pdo->prepare('SELECT id, capacity FROM rooms WHERE id = :id AND is_active = 1 FOR UPDATE');
            $roomQuery->execute(['id' => $roomId]);
            $room = $roomQuery->fetch();
            if ($room === false) {
                $errors[] = 'ห้องนี้ไม่พร้อมให้จองแล้ว';
            } elseif ($attendees > (int) $room['capacity']) {
                $errors[] = 'จำนวนผู้เข้าร่วมเกินความจุของห้อง';
            } else {
                $conflict = $pdo->prepare(
                    'SELECT id FROM bookings
                     WHERE room_id = :room_id AND status IN ("pending", "approved")
                       AND starts_at < :ends_at AND ends_at > :starts_at
                     LIMIT 1'
                );
                $conflict->execute([
                    'room_id' => $roomId,
                    'starts_at' => $start->format('Y-m-d H:i:s'),
                    'ends_at' => $end->format('Y-m-d H:i:s'),
                ]);
                if ($conflict->fetch() !== false) {
                    $errors[] = 'ช่วงเวลานี้มีรายการจองแล้ว กรุณาเลือกเวลาอื่น';
                } else {
                    $accessToken = bin2hex(random_bytes(32));
                    $insert = $pdo->prepare(
                        'INSERT INTO bookings
                            (user_id, room_id, requester_name, group_name, requester_phone,
                             public_token_hash, title, description, attendees, starts_at, ends_at, status)
                         VALUES (NULL, :room_id, :requester_name, :group_name, :requester_phone,
                             :public_token_hash, :title, :description, :attendees, :starts_at, :ends_at, "pending")'
                    );
                    $insert->execute([
                        'room_id' => $roomId,
                        'requester_name' => $name,
                        'group_name' => $groupName,
                        'requester_phone' => $phone,
                        'public_token_hash' => hash('sha256', $accessToken),
                        'title' => $title,
                        'description' => $description !== '' ? $description : null,
                        'attendees' => $attendees,
                        'starts_at' => $start->format('Y-m-d H:i:s'),
                        'ends_at' => $end->format('Y-m-d H:i:s'),
                    ]);
                    $bookingId = (int) $pdo->lastInsertId();
                    $notification = $pdo->prepare(
                        'INSERT INTO admin_notifications (admin_id, booking_id)
                         SELECT id, :booking_id FROM users WHERE role = "admin" AND is_active = 1'
                    );
                    $notification->execute(['booking_id' => $bookingId]);
                }
            }
            if ($errors === []) {
                $pdo->commit();
                remember_booking_token($accessToken);
                flash('success', 'ส่งคำขอจองแล้ว รายการจะมีผลเมื่อผู้ดูแลอนุมัติ');
                redirect('bookings.php');
            }
            $pdo->rollBack();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

$roomSql = 'SELECT * FROM rooms WHERE is_active = 1';
$params = [];
if ($filters['capacity'] > 0) {
    $roomSql .= ' AND capacity >= :capacity';
    $params['capacity'] = $filters['capacity'];
}
if ($filters['search'] !== '') {
    $roomSql .= ' AND (name LIKE :search_name OR location LIKE :search_location OR equipment LIKE :search_equipment)';
    $searchPattern = '%' . $filters['search'] . '%';
    $params['search_name'] = $searchPattern;
    $params['search_location'] = $searchPattern;
    $params['search_equipment'] = $searchPattern;
}
$roomSql .= ' ORDER BY capacity, name';
$roomQuery = $pdo->prepare($roomSql);
$roomQuery->execute($params);
$rooms = $roomQuery->fetchAll();
$selectedRoomId = (int) ($_POST['room_id'] ?? $selectedRoom);

page_start('จองห้องประชุม', 'book');
?>
<section class="page-intro"><div><p class="eyebrow">BOOK A SPACE</p><h1>จองห้องประชุม</h1><p class="muted">ไม่ต้องเข้าสู่ระบบ กรอกข้อมูลติดต่อแล้วส่งคำขอให้ผู้ดูแลอนุมัติ</p></div></section>
<?php if ($errors !== []): ?><div class="alert alert-error"><ul><?php foreach ($errors as $message): ?><li><?= h($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="booking-layout">
    <div class="booking-main">
        <form class="filter-bar" method="get">
            <label class="filter-search">ค้นหาห้อง<input type="search" name="search" placeholder="ชื่อห้อง, ทำเล หรืออุปกรณ์" value="<?= h($filters['search']) ?>"></label>
            <label>จำนวนคน<input type="number" name="capacity" min="0" max="300" placeholder="ทุกขนาด" value="<?= $filters['capacity'] ?: '' ?>"></label>
            <button class="button button-dark" type="submit">ค้นหา</button>
        </form>
        <div class="room-list">
            <?php foreach ($rooms as $index => $room): ?>
                <article class="room-option <?= $selectedRoomId === (int) $room['id'] ? 'selected' : '' ?>" data-room-option data-room-id="<?= (int) $room['id'] ?>">
                    <div class="room-option-art visual-<?= ($index % 3) + 1 ?>"><?= icon(['building', 'presentation', 'door-open'][$index % 3]) ?></div>
                    <div class="room-option-details"><div class="room-option-title"><h3><?= h($room['name']) ?></h3><span class="capacity-pill"><?= icon('users') ?> <?= (int) $room['capacity'] ?> ที่นั่ง</span></div><p><?= h($room['location']) ?></p><div class="equipment-list"><?php foreach (array_filter(array_map('trim', explode(',', (string) $room['equipment']))) as $item): ?><span><?= h($item) ?></span><?php endforeach; ?></div><p class="room-description"><?= h($room['description'] ?: 'ห้องประชุมพร้อมอุปกรณ์สำหรับการทำงานร่วมกัน') ?></p></div>
                    <button class="select-room" type="button" data-select-room="<?= (int) $room['id'] ?>"><?= $selectedRoomId === (int) $room['id'] ? 'เลือกแล้ว' : 'เลือกห้อง' ?></button>
                </article>
            <?php endforeach; ?>
            <?php if ($rooms === []): ?><div class="empty-panel"><span class="empty-icon"><?= icon('search') ?></span><strong>ไม่พบห้องที่ตรงกับการค้นหา</strong><p>ลองเปลี่ยนคำค้นหาหรือลดจำนวนผู้เข้าร่วม</p></div><?php endif; ?>
        </div>
    </div>
    <aside class="booking-form-card">
        <div class="form-card-heading"><p class="eyebrow">RESERVATION DETAILS</p><h2>รายละเอียดการจอง</h2><p class="muted">กรอกข้อมูลเพื่อส่งคำขอจอง</p></div>
        <form method="post" class="form-stack" data-booking-form>
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="room_id" value="<?= $selectedRoomId ?>" data-room-input>
            <label>ชื่อผู้จอง<input type="text" name="requester_name" autocomplete="name" maxlength="100" placeholder="ชื่อและนามสกุล" required value="<?= h($name) ?>"></label>
            <label>กลุ่ม<input type="text" name="group_name" maxlength="100" placeholder="เช่น กลุ่มงาน/หน่วยงาน" required value="<?= h($groupName) ?>"></label>
            <label>เบอร์โทรศัพท์ภายใน<input type="tel" name="requester_phone" autocomplete="tel" maxlength="30" required placeholder="เช่น 1234" value="<?= h($phone) ?>"></label>
            <label>หัวข้อการประชุม<input type="text" name="title" maxlength="160" placeholder="เช่น ประชุมทีมประจำสัปดาห์" required value="<?= h($_POST['title'] ?? '') ?>"></label>
            <div class="form-row"><label>วันที่และเวลาเริ่ม<input type="datetime-local" name="starts_at" required value="<?= h($_POST['starts_at'] ?? '') ?>" data-start-input></label><label>วันที่และเวลาสิ้นสุด<input type="datetime-local" name="ends_at" required value="<?= h($_POST['ends_at'] ?? '') ?>" data-end-input></label></div>
            <label>จำนวนผู้เข้าร่วม<input type="number" name="attendees" min="1" max="300" required placeholder="เช่น 8" value="<?= h($_POST['attendees'] ?? '') ?>"></label>
            <label>รายละเอียดเพิ่มเติม <span class="label-hint is-optional">ไม่บังคับ</span><textarea name="description" rows="3" maxlength="1000" placeholder="วาระการประชุม หรือสิ่งที่ต้องเตรียม"><?= h($_POST['description'] ?? '') ?></textarea></label>
            <div class="approval-note"><?= icon('info') ?><p>คำขอจองจะมีสถานะ <strong>รออนุมัติ</strong> จนกว่าผู้ดูแลระบบจะตรวจสอบ</p></div>
            <button class="button button-primary button-full" type="submit">ส่งคำขอจอง <?= icon('arrow-right') ?></button>
        </form>
    </aside>
</section>
<?php page_end(); ?>
