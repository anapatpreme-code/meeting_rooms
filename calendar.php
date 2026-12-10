<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
$month = $_GET['month'] ?? null;
redirect(is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1
    ? 'index.php?month=' . rawurlencode($month)
    : 'index.php');
