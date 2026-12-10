<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

verify_csrf();
$pdo = db();
if (app_setting($pdo, 'phone_calendar_enabled', '1') !== '1') {
    flash('error', 'ผู้ดูแลระบบปิดการเพิ่มรายการลงปฏิทินไว้');
    redirect('bookings.php');
}

$bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
$accessToken = $_POST['access_token'] ?? '';
if ($bookingId === false || $bookingId < 1 || !is_string($accessToken)
    || preg_match('/^[a-f0-9]{64}$/', $accessToken) !== 1) {
    flash('error', 'ข้อมูลรายการจองไม่ถูกต้อง');
    redirect('bookings.php');
}

$query = $pdo->prepare(
    'SELECT b.id, b.title, b.group_name, b.description, b.attendees, b.starts_at, b.ends_at,
            r.name AS room_name, r.location
     FROM bookings b JOIN rooms r ON r.id = b.room_id
     WHERE b.id = :id AND b.public_token_hash = :token_hash AND b.status = "approved"'
);
$query->execute([
    'id' => $bookingId,
    'token_hash' => hash('sha256', $accessToken),
]);
$booking = $query->fetch();
if ($booking === false) {
    flash('error', 'ไม่พบรายการจองที่อนุมัติแล้วในเบราว์เซอร์นี้');
    redirect('bookings.php');
}

$timezone = new DateTimeZone(date_default_timezone_get());
$utc = new DateTimeZone('UTC');
$start = (new DateTimeImmutable($booking['starts_at'], $timezone))->setTimezone($utc);
$end = (new DateTimeImmutable($booking['ends_at'], $timezone))->setTimezone($utc);
$description = implode("\n", array_filter([
    'สถานะ: อนุมัติแล้ว',
    'กลุ่ม: ' . ($booking['group_name'] !== '' ? $booking['group_name'] : 'ไม่ระบุกลุ่ม'),
    'ผู้เข้าร่วม: ' . (int) $booking['attendees'] . ' คน',
    ($booking['description'] ?? '') !== '' ? 'รายละเอียด: ' . $booking['description'] : null,
], static fn ($line): bool => is_string($line) && $line !== ''));

$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//MeetSpace//Meeting Room Booking//TH',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'BEGIN:VEVENT',
    'UID:meetspace-booking-' . (int) $booking['id'] . '@meetspace.local',
    'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    'DTSTART:' . $start->format('Ymd\THis\Z'),
    'DTEND:' . $end->format('Ymd\THis\Z'),
    'SUMMARY:' . ical_escape_text($booking['title'] . ' · ' . $booking['room_name']),
    'LOCATION:' . ical_escape_text($booking['room_name'] . ' · ' . $booking['location']),
    'DESCRIPTION:' . ical_escape_text($description),
    'STATUS:CONFIRMED',
    'END:VEVENT',
    'END:VCALENDAR',
];
$calendar = implode("\r\n", array_map('ical_fold_line', $lines)) . "\r\n";

header('Content-Type: text/calendar; charset=UTF-8');
header('Content-Disposition: attachment; filename="meetspace-booking-' . (int) $booking['id'] . '.ics"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $calendar;
