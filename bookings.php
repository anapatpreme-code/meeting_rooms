<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$tokens = booking_tokens();
$tokenToHash = [];
foreach ($tokens as $token) {
    $tokenToHash[$token] = hash('sha256', $token);
}
$tokenHashes = array_values($tokenToHash);
$pdo = db();
$phoneCalendarEnabled = app_setting($pdo, 'phone_calendar_enabled', '1') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
    $accessToken = $_POST['access_token'] ?? '';
    if (!is_string($accessToken)) {
        $accessToken = '';
    }
    $tokenHash = $tokenToHash[$accessToken] ?? null;
    if ($bookingId === false || $bookingId < 1 || $tokenHash === null) {
        flash('error', 'ข้อมูลการยกเลิกไม่ถูกต้อง กรุณาใช้เบราว์เซอร์ที่ส่งคำขอจอง');
        redirect('bookings.php');
    }

    $statement = $pdo->prepare(
        'UPDATE bookings SET status = "cancelled"
         WHERE id = :id AND public_token_hash = :token_hash
           AND (status = "pending" OR (status = "approved" AND starts_at > :now))'
    );
    $statement->execute([
        'id' => $bookingId,
        'token_hash' => $tokenHash,
        'now' => date('Y-m-d H:i:s'),
    ]);
    $cancelled = $statement->rowCount() > 0;
    flash($cancelled ? 'success' : 'error', $cancelled ? 'ยกเลิกการจองแล้ว' : 'ไม่สามารถยกเลิกรายการนี้ได้');
    redirect('bookings.php');
}

$bookings = [];
if ($tokenHashes !== []) {
    $placeholders = [];
    $params = [];
    foreach ($tokenHashes as $index => $tokenHash) {
        $key = 'token_' . $index;
        $placeholders[] = ':' . $key;
        $params[$key] = $tokenHash;
    }
    $query = $pdo->prepare(
        'SELECT b.*, r.name AS room_name, r.location
         FROM bookings b JOIN rooms r ON r.id = b.room_id
         WHERE b.public_token_hash IN (' . implode(', ', $placeholders) . ')
         ORDER BY b.starts_at DESC'
    );
    $query->execute($params);
    $bookings = $query->fetchAll();
}

page_start('การจองของฉัน', 'bookings');
?>
<section class="page-intro intro-with-action"><div><p class="eyebrow">YOUR RESERVATIONS</p><h1>การจองของฉัน</h1><p class="muted">ติดตามสถานะการจองจากเบราว์เซอร์นี้ ไม่ต้องเข้าสู่ระบบ</p></div><a class="button button-primary" href="book.php"><?= icon('plus') ?> จองห้องใหม่</a></section>
<?php if ($bookings === []): ?>
    <div class="empty-panel"><span class="empty-icon"><?= icon('clipboard-list') ?></span><strong>ยังไม่มีรายการจองในเบราว์เซอร์นี้</strong><p>ส่งคำขอจองเพื่อเริ่มติดตามสถานะได้เลย</p><a class="button button-primary" href="book.php">ค้นหาห้องประชุม</a></div>
<?php else: ?>
    <div class="table-wrap booking-table-wrap"><table><thead><tr><th>รายละเอียดการจอง</th><th>ห้องประชุม</th><th>วันและเวลา</th><th>ผู้เข้าร่วม</th><th>สถานะ</th><th></th></tr></thead><tbody>
    <?php foreach ($bookings as $booking): ?>
        <?php
        $bookingToken = array_search($booking['public_token_hash'], $tokenToHash, true);
        $canCancel = $booking['status'] === 'pending'
            || ($booking['status'] === 'approved' && $booking['starts_at'] > date('Y-m-d H:i:s'));
        $canAddToCalendar = $phoneCalendarEnabled && $booking['status'] === 'approved' && is_string($bookingToken);
        ?>
        <tr>
            <td><strong><?= h($booking['title']) ?></strong><small class="cell-sub"><?= h($booking['requester_name']) ?> · กลุ่ม <?= h($booking['group_name'] ?: 'ไม่ระบุ') ?><?= $booking['requester_phone'] ? ' · เบอร์ภายใน ' . h($booking['requester_phone']) : '' ?></small><small class="cell-sub"><?= h($booking['description'] ?: 'ไม่มีรายละเอียดเพิ่มเติม') ?></small><?php if ($booking['review_note']): ?><small class="cell-sub">หมายเหตุจากผู้ดูแล: <?= h($booking['review_note']) ?></small><?php endif; ?></td>
            <td><?= h($booking['room_name']) ?><small class="cell-sub"><?= h($booking['location']) ?></small></td>
            <td><?= h(format_datetime($booking['starts_at'])) ?><small class="cell-sub">ถึง <?= h(date('d/m/Y H:i', strtotime($booking['ends_at']))) ?></small></td>
            <td><?= (int) $booking['attendees'] ?> คน</td>
            <td><span class="status status-<?= h($booking['status']) ?>"><?= h(status_label($booking['status'])) ?></span></td>
            <td>
                <div class="table-actions">
                    <?php if ($canAddToCalendar): ?>
                        <form method="post" action="calendar-event.php" data-confirm="ดาวน์โหลดไฟล์ .ics สำหรับรายการจองนี้หรือไม่? หลังดาวน์โหลดให้เปิดไฟล์และยืนยันเพิ่มในแอปปฏิทิน">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                            <input type="hidden" name="access_token" value="<?= h($bookingToken) ?>">
                            <button class="button-link" type="submit"><?= icon('calendar') ?> เพิ่มลงปฏิทิน</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canCancel): ?>
                        <form method="post" data-confirm="ต้องการยกเลิกรายการจองนี้หรือไม่?">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                            <input type="hidden" name="access_token" value="<?= h(is_string($bookingToken) ? $bookingToken : '') ?>">
                            <button class="button-link danger-link" type="submit">ยกเลิก</button>
                        </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
<?php endif; ?>
<?php page_end(); ?>
