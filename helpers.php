<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, string $class = ''): string
{
    $icons = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .1-1.9l-.2-.3 1.2-2.1-1.7-2.9-2.4.4a7 7 0 0 0-1.6-.9L14 5h-3l-.8 2.3a7 7 0 0 0-1.6.9l-2.4-.4-1.7 2.9 1.2 2.1a7 7 0 0 0 0 1.9l-1.2 2.1 1.7 2.9 2.4-.4c.5.4 1 .7 1.6.9L11 21h3l.8-2.3c.6-.2 1.1-.5 1.6-.9l2.4.4 1.7-2.9z"/>',
        'sparkles' => '<path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3zM19 14l1.1 2.9L23 18l-2.9 1.1L19 22l-1.1-2.9L15 18l2.9-1.1L19 14z"/>',
        'log-out' => '<path d="M10 17l5-5-5-5M15 12H3M21 19V5a2 2 0 0 0-2-2h-6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'external-link' => '<path d="M14 3h7v7M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'clipboard-list' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5V3h6v1.5M9 10h6M9 14h6M9 18h3"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 21v-4h6v4M8 7h1M15 7h1M8 11h1M15 11h1"/>',
        'presentation' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="m8 21 4-4 4 4M12 17v4M8 9l2.5 2.5L16 7"/>',
        'door-open' => '<path d="M4 21h16M6 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M10 12h.01"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'arrow-left' => '<path d="M19 12H5M11 18l-6-6 6-6"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'close' => '<path d="m18 6-12 12M6 6l12 12"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/>',
    ];

    if (!isset($icons[$name])) {
        throw new InvalidArgumentException('Unknown icon: ' . $name);
    }

    return '<svg class="icon' . ($class !== '' ? ' ' . h($class) : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[$name] . '</svg>';
}

/**
 * @return array{holidays: array<string, list<string>>, warning: ?string}
 */
function thai_public_holidays(int $year): array
{
    if ($year < 2000 || $year > 2100) {
        return ['holidays' => [], 'warning' => 'ข้อมูลวันหยุดรองรับปี พ.ศ. 2543–2643'];
    }

    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'meetspace-thai-holidays-' . $year . '.json';
    $cachedHolidays = null;
    $cachedAt = null;
    if (is_file($cacheFile)) {
        $cacheContents = file_get_contents($cacheFile);
        $cache = is_string($cacheContents) ? json_decode($cacheContents, true) : null;
        if (is_array($cache) && is_int($cache['fetched_at'] ?? null) && is_array($cache['holidays'] ?? null)) {
            $cachedHolidays = $cache['holidays'];
            $cachedAt = $cache['fetched_at'];
        }
    }

    if ($cachedAt !== null && $cachedAt <= time() && $cachedAt > time() - 86400) {
        return ['holidays' => $cachedHolidays, 'warning' => null];
    }

    $failureCacheFile = $cacheFile . '.failure';
    if (is_file($failureCacheFile)) {
        $failureContents = file_get_contents($failureCacheFile);
        $failedAt = is_string($failureContents) ? json_decode($failureContents, true) : null;
        if (is_int($failedAt) && $failedAt <= time() && $failedAt > time() - 300) {
            return [
                'holidays' => $cachedHolidays ?? [],
                'warning' => $cachedHolidays !== null
                    ? 'อัปเดตวันหยุดไม่สำเร็จ กำลังแสดงข้อมูลที่บันทึกไว้'
                    : 'โหลดข้อมูลวันหยุดไม่ได้ในขณะนี้',
            ];
        }
    }

    $url = 'https://calendar.google.com/calendar/ical/th.th%23holiday%40group.v.calendar.google.com/public/basic.ics';
    $fetchError = '';
    $feed = false;
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        if ($curl !== false) {
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_USERAGENT => 'MeetSpace Thai Holiday Calendar',
                CURLOPT_HTTPHEADER => ['Accept: text/calendar'],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $feed = curl_exec($curl);
            $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $fetchError = $feed === false ? curl_error($curl) : 'HTTP ' . $httpStatus;
            unset($curl);
            if ($httpStatus !== 200) {
                $feed = false;
            }
        } else {
            $fetchError = 'Unable to initialize cURL.';
        }
    } else {
        $fetchError = 'PHP cURL extension is unavailable.';
    }

    if (!is_string($feed) || !str_contains($feed, 'BEGIN:VCALENDAR') || !str_contains($feed, 'END:VCALENDAR')) {
        error_log('Thai holiday calendar request failed: ' . $fetchError);
        if (file_put_contents($failureCacheFile, (string) time(), LOCK_EX) === false) {
            error_log('Unable to cache Thai holiday calendar request failure for ' . $year . '.');
        }
        return [
            'holidays' => $cachedHolidays ?? [],
            'warning' => $cachedHolidays !== null
                ? 'อัปเดตวันหยุดไม่สำเร็จ กำลังแสดงข้อมูลที่บันทึกไว้'
                : 'โหลดข้อมูลวันหยุดไม่ได้ในขณะนี้',
        ];
    }

    $unfoldedFeed = preg_replace('/\r?\n[ \t]/', '', $feed);
    if (is_string($unfoldedFeed)) {
        $unfoldedFeed = str_replace("\r", '', $unfoldedFeed);
    }
    $holidays = [];
    if (is_string($unfoldedFeed)
        && preg_match_all('/BEGIN:VEVENT\r?\n(.*?)\r?\nEND:VEVENT/s', $unfoldedFeed, $events) !== false) {
        foreach ($events[1] as $event) {
            if (!preg_match('/^DTSTART(?:;[^:\r\n]+)?:([0-9]{8})$/mi', $event, $dateMatch)
                || !preg_match('/^DESCRIPTION(?:;[^:\r\n]+)?:(.*)$/mi', $event, $descriptionMatch)
                || !preg_match('/^SUMMARY(?:;[^:\r\n]+)?:(.*)$/mi', $event, $summaryMatch)) {
                continue;
            }

            $dateValue = $dateMatch[1];
            $description = str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], trim($descriptionMatch[1]));
            if (substr($dateValue, 0, 4) !== (string) $year || $description !== 'วันหยุดนักขัตฤกษ์') {
                continue;
            }

            $date = substr($dateValue, 0, 4) . '-' . substr($dateValue, 4, 2) . '-' . substr($dateValue, 6, 2);
            $name = trim(str_replace(
                ['\\n', '\\N', '\\,', '\\;', '\\\\', "\u{200B}"],
                ["\n", "\n", ',', ';', '\\', ''],
                $summaryMatch[1]
            ));
            if ($name !== '') {
                $holidays[$date][] = $name;
            }
        }
    }

    ksort($holidays);
    foreach ($holidays as $date => $names) {
        $holidays[$date] = array_values(array_unique($names));
    }

    $cacheContents = json_encode(
        ['fetched_at' => time(), 'holidays' => $holidays],
        JSON_UNESCAPED_UNICODE
    );
    if ($cacheContents === false || file_put_contents($cacheFile, $cacheContents, LOCK_EX) === false) {
        error_log('Unable to cache Thai holiday calendar for ' . $year . '.');
    }
    if (is_file($failureCacheFile) && !@unlink($failureCacheFile)) {
        error_log('Unable to clear Thai holiday calendar failure cache for ' . $year . '.');
    }

    return ['holidays' => $holidays, 'warning' => null];
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(419);
        exit('เซสชันหมดอายุหรือคำขอไม่ถูกต้อง กรุณากลับไปลองใหม่');
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }

    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return is_string($value) ? $value : null;
}

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }

    $loaded = true;
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $statement = db()->prepare(
        'SELECT id, name, email, role FROM users
         WHERE id = :id AND role = "admin" AND is_active = 1'
    );
    $statement->execute(['id' => $_SESSION['user_id']]);
    $result = $statement->fetch();
    if ($result === false) {
        unset($_SESSION['user_id']);
        return null;
    }

    $user = $result;
    return $user;
}

function require_login(): array
{
    return require_admin();
}

function require_admin(): array
{
    $user = current_user();
    if ($user === null) {
        flash('error', 'กรุณาเข้าสู่ระบบผู้ดูแลระบบก่อน');
        redirect('login.php');
    }

    return $user;
}

function remember_booking_token(string $token): void
{
    $tokens = $_SESSION['booking_tokens'] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    $tokens[] = $token;
    $_SESSION['booking_tokens'] = array_slice(array_values(array_unique($tokens)), -100);
}

function booking_tokens(): array
{
    $tokens = $_SESSION['booking_tokens'] ?? [];
    if (!is_array($tokens)) {
        return [];
    }

    return array_values(array_filter($tokens, static fn ($token): bool =>
        is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1
    ));
}

function app_setting(PDO $pdo, string $key, string $default): string
{
    $statement = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :setting_key');
    $statement->execute(['setting_key' => $key]);
    $value = $statement->fetchColumn();

    return $value === false ? $default : (string) $value;
}

function ical_escape_text(string $value): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);

    return str_replace(
        ["\\", "\n", ";", ","],
        ["\\\\", '\\n', '\;', '\,'],
        $value
    );
}

function ical_fold_line(string $line): string
{
    $foldedLines = [];
    $isFirstLine = true;
    while (strlen($line) > ($isFirstLine ? 75 : 74)) {
        $chunk = mb_strcut($line, 0, $isFirstLine ? 75 : 74, 'UTF-8');
        if ($chunk === '') {
            throw new RuntimeException('Unable to fold iCalendar line.');
        }
        $foldedLines[] = ($isFirstLine ? '' : ' ') . $chunk;
        $line = substr($line, strlen($chunk));
        $isFirstLine = false;
    }

    $foldedLines[] = ($isFirstLine ? '' : ' ') . $line;
    return implode("\r\n", $foldedLines);
}

function status_label(string $status): string
{
    return [
        'pending' => 'รออนุมัติ',
        'approved' => 'อนุมัติแล้ว',
        'rejected' => 'ไม่อนุมัติ',
        'cancelled' => 'ยกเลิกแล้ว',
    ][$status] ?? $status;
}

function format_datetime(string $datetime): string
{
    return date('d/m/Y H:i', strtotime($datetime));
}

function thai_date(DateTimeInterface $date): string
{
    $weekdays = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
    $months = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
    ];

    return 'วัน' . $weekdays[(int) $date->format('w')] . 'ที่ ' . $date->format('j') . ' '
        . $months[(int) $date->format('n') - 1] . ' ' . ((int) $date->format('Y') + 543);
}

function page_start(string $title, string $active = ''): void
{
    global $config, $notifications, $unreadNotifications;
    $user = current_user();
    $appName = $config['app_name'];
    $pageTitle = h($title . ' · ' . $appName);
    $success = flash('success');
    $error = flash('error');
    $notificationCount = null;
    $notificationItems = [];
    if ($user !== null && $user['role'] === 'admin') {
        if (isset($unreadNotifications)) {
            $notificationCount = (int) $unreadNotifications;
        } else {
            $notificationQuery = db()->prepare(
                'SELECT COUNT(*) FROM admin_notifications WHERE admin_id = :admin_id AND read_at IS NULL'
            );
            $notificationQuery->execute(['admin_id' => $user['id']]);
            $notificationCount = (int) $notificationQuery->fetchColumn();
        }
        if (isset($notifications)) {
            $notificationItems = array_slice($notifications, 0, 5);
        } else {
            $notificationListQuery = db()->prepare(
                'SELECT n.id, n.created_at, b.id AS booking_id, b.title, b.requester_name, b.starts_at, r.name AS room_name
                 FROM admin_notifications n
                 JOIN bookings b ON b.id = n.booking_id
                 JOIN rooms r ON r.id = b.room_id
                 WHERE n.admin_id = :admin_id AND n.read_at IS NULL
                 ORDER BY n.created_at DESC, n.id DESC
                 LIMIT 5'
            );
            $notificationListQuery->execute(['admin_id' => $user['id']]);
            $notificationItems = $notificationListQuery->fetchAll();
        }
    }
    ?>
    <!doctype html>
    <html lang="th">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0F2854">
        <meta name="referrer" content="no-referrer">
        <title><?= $pageTitle ?></title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="assets/css/app.css">
        <script src="assets/js/app.js" defer></script>
    </head>
    <body<?= $active === 'auth' ? ' class="auth-layout"' : '' ?>>
    <?php if ($user !== null): ?>
        <div class="app-shell">
            <aside class="sidebar" id="sidebar">
                <a class="brand" href="index.php"><img class="brand-logo" src="image/logo.png" alt=""><span>ระบบจองห้องประชุม</span></a>
                <div class="workspace-label">WORKSPACE</div>
                <nav class="main-nav" aria-label="เมนูหลัก">
                    <a class="<?= $active === 'book' ? 'active' : '' ?>" href="book.php"><span class="nav-icon"><?= icon('plus') ?></span> จองห้องประชุม</a>
                    <a class="<?= $active === 'calendar' ? 'active' : '' ?>" href="index.php"><span class="nav-icon"><?= icon('calendar') ?></span> ปฏิทินห้อง</a>
                    <a class="<?= $active === 'bookings' ? 'active' : '' ?>" href="bookings.php"><span class="nav-icon"><?= icon('list') ?></span> การจองของฉัน</a>
                    <?php if ($user['role'] === 'admin'): ?>
                        <div class="workspace-label nav-spacer">ADMIN</div>
                        <a class="<?= $active === 'admin' ? 'active' : '' ?>" href="admin.php"><span class="nav-icon"><?= icon('settings') ?></span> จัดการระบบ</a>
                    <?php endif; ?>
                </nav>
                <div class="sidebar-bottom">
                    <div class="help-card"><span class="help-icon"><?= icon('sparkles') ?></span><strong>ประชุมอย่างมีประสิทธิภาพ</strong><p>เลือกห้องที่ใช่ แล้วให้ทุกไอเดียไปได้ไกลกว่าเดิม</p></div>
                    <a class="profile-link" href="logout.php">
                        <span class="avatar"><?= h(mb_substr($user['name'], 0, 1, 'UTF-8')) ?></span>
                        <span class="profile-copy"><strong><?= h($user['name']) ?></strong><small><?= $user['role'] === 'admin' ? 'ผู้ดูแลระบบ' : 'สมาชิก' ?></small></span>
                        <span class="logout-icon" title="ออกจากระบบ"><?= icon('log-out') ?></span>
                    </a>
                </div>
            </aside>
            <main class="main-content">
                <header class="topbar">
                    <button class="menu-toggle" type="button" aria-label="เปิดเมนู" data-menu-toggle><?= icon('menu') ?></button>
                    <span class="breadcrumb"><?= h($title) ?></span>
                    <div class="topbar-right">
                        <span class="today-label"><?= h(thai_date(new DateTimeImmutable('now'))) ?></span>
                        <?php if ($notificationCount !== null): ?>
                            <div class="notification-menu" data-notification-menu>
                                <button class="notification-bell" type="button" data-notification-toggle aria-expanded="false" aria-controls="notification-dropdown" aria-label="เปิดการแจ้งเตือน <?= $notificationCount ?> รายการที่ยังไม่อ่าน" title="การแจ้งเตือน">
                                    <?= icon('bell') ?>
                                    <?php if ($notificationCount > 0): ?><span class="notification-badge"><?= $notificationCount > 99 ? '99+' : $notificationCount ?></span><?php endif; ?>
                                </button>
                                <div class="notification-dropdown" id="notification-dropdown" data-notification-dropdown hidden>
                                    <div class="notification-dropdown-heading">การแจ้งเตือนล่าสุด</div>
                                    <?php if ($notificationItems === []): ?>
                                        <p class="notification-empty">ไม่มีการแจ้งเตือนใหม่</p>
                                    <?php else: ?>
                                        <div class="notification-preview-list">
                                            <?php foreach ($notificationItems as $notification): ?>
                                                <a class="notification-preview" href="admin.php#notifications">
                                                    <strong>มีคำขอจองห้องใหม่</strong>
                                                    <span><?= h($notification['requester_name']) ?> · <?= h($notification['title']) ?></span>
                                                    <small><?= h($notification['room_name']) ?> · <?= h(format_datetime($notification['starts_at'])) ?></small>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <a class="notification-view-all" href="admin.php#notifications">ดูการแจ้งเตือนทั้งหมด</a>
                                </div>
                            </div>
                        <?php endif; ?>
                        <span class="top-avatar"><?= h(mb_substr($user['name'], 0, 1, 'UTF-8')) ?></span>
                    </div>
                </header>
                <div class="page-content">
                    <?php if ($success !== null || $error !== null): ?>
                        <div class="toast-stack" aria-live="polite" aria-relevant="additions text">
                            <?php if ($success !== null): ?>
                                <div class="alert alert-success toast" role="status" data-toast data-toast-timeout="5000">
                                    <span><?= h($success) ?></span>
                                    <button class="toast-close" type="button" aria-label="ปิดการแจ้งเตือน" data-toast-dismiss><?= icon('close') ?></button>
                                </div>
                            <?php endif; ?>
                            <?php if ($error !== null): ?>
                                <div class="alert alert-error toast" role="alert" data-toast>
                                    <span><?= h($error) ?></span>
                                    <button class="toast-close" type="button" aria-label="ปิดการแจ้งเตือน" data-toast-dismiss><?= icon('close') ?></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
    <?php else: ?>
        <div class="public-shell">
            <header class="public-header">
                <a class="brand" href="index.php">
                    <img class="brand-logo" src="image/logo.png" alt="">
                    <span class="public-brand-copy"><strong>ระบบจองห้องประชุม</strong><small>MEETING ROOM BOOKING</small></span>
                </a>
                <button class="public-menu-toggle" type="button" aria-label="เปิดเมนูหลัก" aria-expanded="false" aria-controls="public-nav" data-public-menu-toggle>
                    <span class="public-menu-icon" aria-hidden="true"><i></i><i></i><i></i></span>
                </button>
                <nav class="public-nav" id="public-nav" aria-label="เมนูหลัก">
                    <a class="public-book-link <?= $active === 'book' ? 'active' : '' ?>" href="book.php">จองห้องประชุม <?= icon('plus') ?></a>
                    <a class="<?= $active === 'calendar' ? 'active' : '' ?>" href="index.php">ปฏิทินห้อง</a>
                    <a class="<?= $active === 'bookings' ? 'active' : '' ?>" href="bookings.php">การจองของฉัน</a>
                    <a class="public-admin-link" href="login.php">เข้าสู่ระบบผู้ดูแล <?= icon('external-link') ?></a>
                </nav>
            </header>
            <div class="public-content">
    <?php endif; ?>
    <?php
}

function page_end(): void
{
    if (current_user() !== null) {
        echo '</div></main></div><div class="sidebar-backdrop" data-menu-close></div>';
    } else {
        echo '</div></div>';
    }
    ?>
    <div class="toast-region" aria-live="polite"></div>
    </body>
    </html>
    <?php
}
