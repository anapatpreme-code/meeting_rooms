<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$pdo = db();

$monthInput = (string) ($_GET['month'] ?? date('Y-m'));
$month = DateTimeImmutable::createFromFormat('!Y-m', $monthInput);
$monthErrors = DateTimeImmutable::getLastErrors();
if ($month === false || ($monthErrors !== false && ($monthErrors['warning_count'] || $monthErrors['error_count']))
    || $month->format('Y-m') !== $monthInput) {
    $month = new DateTimeImmutable('first day of this month');
}
$month = $month->modify('first day of this month');
$nextMonth = $month->modify('+1 month');
$gridStart = $month->modify('-' . (int) $month->format('w') . ' days');
$gridEnd = $nextMonth->modify('-1 day');
$gridEnd = $gridEnd->modify('+' . (6 - (int) $gridEnd->format('w')) . ' days');
$thaiHolidays = [];
$holidayWarning = null;
for ($holidayYear = (int) $gridStart->format('Y'); $holidayYear <= (int) $gridEnd->format('Y'); $holidayYear++) {
    $holidayResult = thai_public_holidays($holidayYear);
    $thaiHolidays += $holidayResult['holidays'];
    if ($holidayWarning === null && $holidayResult['warning'] !== null) {
        $holidayWarning = $holidayResult['warning'];
    }
}

$query = $pdo->prepare(
    'SELECT b.id, b.starts_at, b.ends_at, b.status, b.group_name, r.name AS room_name
     FROM bookings b JOIN rooms r ON r.id = b.room_id
     WHERE b.status IN ("pending", "approved")
       AND b.starts_at < :month_end AND b.ends_at > :month_start
     ORDER BY b.starts_at'
);
$query->execute([
    'month_start' => $month->format('Y-m-d H:i:s'),
    'month_end' => $nextMonth->format('Y-m-d H:i:s'),
]);
$eventsByDay = [];
foreach ($query->fetchAll() as $booking) {
    $cursor = (new DateTimeImmutable($booking['starts_at']))->setTime(0, 0);
    $endsAt = new DateTimeImmutable($booking['ends_at']);
    while ($cursor < $endsAt && $cursor < $nextMonth) {
        if ($cursor >= $month) {
            $eventsByDay[$cursor->format('Y-m-d')][] = $booking;
        }
        $cursor = $cursor->modify('+1 day');
    }
}

$rooms = $pdo->query(
    'SELECT id, name, capacity FROM rooms WHERE is_active = 1 ORDER BY name'
)->fetchAll();
$previousMonth = $month->modify('-1 month');
$today = date('Y-m-d');
$thaiMonths = [
    'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
    'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
];
$monthLabel = $thaiMonths[(int) $month->format('n') - 1] . ' ' . ((int) $month->format('Y') + 543);
page_start('ปฏิทินห้อง', 'calendar');
?>
<section class="page-intro intro-with-action">
    <div><p class="eyebrow">ROOM SCHEDULE</p><h1>ปฏิทินห้องประชุม</h1><p class="muted">เลือกวันที่บนปฏิทินเพื่อจองห้องได้ทันที</p></div>
    <a class="button button-primary" href="book.php"><?= icon('plus') ?> จองห้องประชุม</a>
</section>
<?php if ($holidayWarning !== null): ?><p class="calendar-data-warning" role="status"><?= h($holidayWarning) ?></p><?php endif; ?>
<section class="calendar-panel">
    <div class="calendar-toolbar">
        <div><p class="eyebrow">ROOM AVAILABILITY</p><h2><?= h($monthLabel) ?></h2></div>
        <div class="calendar-controls"><a class="calendar-arrow" href="?month=<?= h($previousMonth->format('Y-m')) ?>" aria-label="เดือนก่อนหน้า"><?= icon('arrow-left') ?></a><a class="button button-light button-small" href="?month=<?= h(date('Y-m')) ?>">วันนี้</a><a class="calendar-arrow" href="?month=<?= h($nextMonth->format('Y-m')) ?>" aria-label="เดือนถัดไป"><?= icon('arrow-right') ?></a></div>
    </div>
    <div class="calendar-grid">
        <?php foreach (['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'] as $weekdayIndex => $weekday): ?><div class="calendar-weekday <?= $weekdayIndex === 0 || $weekdayIndex === 6 ? 'weekend' : '' ?>"><?= h($weekday) ?></div><?php endforeach; ?>
        <?php for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')): ?>
            <?php $dayKey = $day->format('Y-m-d'); $inMonth = $day->format('Y-m') === $month->format('Y-m'); $canBook = $inMonth && $dayKey >= $today; $isWeekend = in_array((int) $day->format('w'), [0, 6], true); $holidayNames = $thaiHolidays[$dayKey] ?? []; ?>
            <div class="calendar-day <?= $inMonth ? '' : 'outside-month' ?> <?= $isWeekend ? 'weekend' : '' ?> <?= $dayKey === $today ? 'is-today' : '' ?> <?= $holidayNames !== [] ? 'has-holiday' : '' ?>">
                <?php if ($canBook): ?>
                    <button class="day-number day-select" type="button" data-book-date="<?= h($dayKey) ?>" aria-label="จองห้องวันที่ <?= h($day->format('j/m/Y')) ?>"><?= (int) $day->format('j') ?></button>
                <?php else: ?>
                    <span class="day-number"><?= (int) $day->format('j') ?></span>
                <?php endif; ?>
                <?php foreach ($holidayNames as $holidayName): ?>
                    <div class="calendar-holiday" title="<?= h($holidayName) ?>"><?= icon('calendar') ?><span class="calendar-holiday-name"><?= h($holidayName) ?></span></div>
                <?php endforeach; ?>
                <div class="calendar-events">
                    <?php foreach ($eventsByDay[$dayKey] ?? [] as $event): ?>
                        <?php $groupLabel = $event['group_name'] !== '' ? 'กลุ่ม ' . $event['group_name'] . ' · ' : ''; ?>
                        <div class="calendar-event <?= $event['status'] === 'pending' ? 'event-pending' : '' ?>" title="<?= h($groupLabel . $event['room_name'] . ' · ' . format_datetime($event['starts_at']) . '–' . date('H:i', strtotime($event['ends_at']))) ?>">
                            <strong><?= h(date('H:i', strtotime($event['starts_at'])) . '–' . date('H:i', strtotime($event['ends_at']))) ?></strong>
                            <span><?= h($groupLabel) ?><?= h($event['room_name']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endfor; ?>
    </div>
    <div class="calendar-legend"><span><i class="legend-dot"></i> อนุมัติแล้ว</span><span><i class="legend-dot pending-dot"></i> รออนุมัติ</span><span><i class="legend-dot holiday-dot"></i> วันหยุดราชการไทย</span><small>ข้อมูลวันหยุดอ้างอิง Google Calendar Thailand ควรตรวจประกาศทางการ</small><small>แสดงกลุ่ม ห้อง และเวลา โดยไม่แสดงหัวข้อการประชุม</small></div>
</section>
<div class="calendar-footnote">* คลิกวันที่เพื่อเลือกห้องและกรอกข้อมูลการจอง</div>

<dialog class="booking-dialog" data-booking-dialog aria-labelledby="dialog-title">
    <div class="dialog-card">
        <div class="dialog-heading">
            <div><p class="eyebrow">NEW RESERVATION</p><h2 id="dialog-title">จองห้องประชุม</h2><p class="muted">วันที่ <strong data-selected-date-label></strong></p></div>
            <button class="dialog-close" type="button" data-dialog-close aria-label="ปิดหน้าต่าง"><?= icon('close') ?></button>
        </div>
        <?php if ($rooms === []): ?>
            <div class="empty-state">ยังไม่มีห้องประชุมที่เปิดให้จอง กรุณาติดต่อผู้ดูแลระบบ</div>
        <?php else: ?>
            <form method="post" action="book.php" class="form-stack dialog-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <label>เลือกห้อง<select name="room_id" required data-dialog-room><?php foreach ($rooms as $room): ?><option value="<?= (int) $room['id'] ?>" data-capacity="<?= (int) $room['capacity'] ?>"><?= h($room['name']) ?> · <?= (int) $room['capacity'] ?> ที่นั่ง</option><?php endforeach; ?></select></label>
                <label>ชื่อผู้จอง<input type="text" name="requester_name" autocomplete="name" maxlength="100" required placeholder="ชื่อและนามสกุล"></label>
                <label>กลุ่ม<input type="text" name="group_name" maxlength="100" required placeholder="เช่น กลุ่มงาน/หน่วยงาน"></label>
                <label>เบอร์โทรศัพท์ภายใน<input type="tel" name="requester_phone" autocomplete="tel" maxlength="30" required placeholder="เช่น 1234"></label>
                <label>หัวข้อการประชุม<input type="text" name="title" maxlength="160" required placeholder="เช่น ประชุมทีม"></label>
                <div class="form-row"><label>เริ่ม<input type="datetime-local" name="starts_at" required data-dialog-start></label><label>สิ้นสุด<input type="datetime-local" name="ends_at" required data-dialog-end></label></div>
                <label>จำนวนผู้เข้าร่วม<input type="number" name="attendees" min="1" max="<?= (int) $rooms[0]['capacity'] ?>" required placeholder="จำนวนคน" data-dialog-attendees></label>
                <label>รายละเอียดเพิ่มเติม <span class="label-hint is-optional">ไม่บังคับ</span><textarea name="description" rows="2" maxlength="1000" placeholder="รายละเอียดหรือวาระการประชุม"></textarea></label>
                <div class="approval-note"><?= icon('info') ?><p>คำขอจองจะรอการอนุมัติจากผู้ดูแลระบบ</p></div>
                <button class="button button-primary button-full" type="submit">ส่งคำขอจอง <?= icon('arrow-right') ?></button>
            </form>
        <?php endif; ?>
    </div>
</dialog>
<?php page_end(); ?>
