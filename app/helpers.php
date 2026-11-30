<?php

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $p, array $params = []): string
{
    return 'index.php?' . http_build_query(['p' => $p] + $params);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function back(string $fallback = 'index.php'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        redirect($ref);
    }
    redirect($fallback);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** POST value, trimmed. */
function input(string $k, $default = '')
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $k): int
{
    return (int)($_POST[$k] ?? 0);
}

function input_money(string $k): float
{
    return round((float)str_replace([',', ' '], '', (string)($_POST[$k] ?? 0)), 2);
}

/** Nullable date (Y-m-d) from POST. */
function input_date(string $k): ?string
{
    $v = trim((string)($_POST[$k] ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
}

/** GET value, trimmed. */
function qs(string $k, string $default = ''): string
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function qint(string $k): int
{
    return (int)($_GET[$k] ?? 0);
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function title(string $t): void
{
    $GLOBALS['page_title'] = $t;
}

function page_title(): string
{
    return $GLOBALS['page_title'] ?? 'CRM';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function currency_symbol(string $cur): string
{
    return ['USD' => '$', 'BDT' => '৳', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'C$'][$cur] ?? ($cur . ' ');
}

function money($amount, ?string $cur = null): string
{
    $cur = $cur ?: setting('currency', 'USD');
    $amount = (float)$amount;
    $dec = abs($amount - round($amount)) < 0.005 ? 0 : 2;
    return ($amount < 0 ? '-' : '') . currency_symbol($cur) . number_format(abs($amount), $dec);
}

function fmt_date(?string $d, string $fmt = 'd M Y'): string
{
    if (!$d) {
        return '—';
    }
    $t = strtotime($d);
    return $t ? date($fmt, $t) : '—';
}

function fmt_dt(?string $d): string
{
    return fmt_date($d, 'd M Y, h:i A');
}

function time_ago(?string $d): string
{
    if (!$d) {
        return '';
    }
    $diff = time() - strtotime($d);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 86400 * 7) return floor($diff / 86400) . 'd ago';
    return fmt_date($d);
}

function badge(string $label, string $color): string
{
    return '<span class="badge" style="--c:' . e($color) . '">' . e($label) . '</span>';
}

function enum_badge(array $enum, ?string $key): string
{
    $item = $enum[$key ?? ''] ?? null;
    return $item ? badge($item[0], $item[1]) : '';
}

function enum_label(array $enum, ?string $key): string
{
    $item = $enum[$key ?? ''] ?? null;
    return $item ? (is_array($item) ? $item[0] : $item) : (string)$key;
}

/**
 * <option> list. $opts may be a list (value = label) or a map value => label|[label, colour].
 */
function options(array $opts, $selected = null, ?string $empty = null, bool $keyed = false): string
{
    $html = $empty !== null ? '<option value="">' . e($empty) . '</option>' : '';
    $isList = !$keyed && array_is_list($opts);
    foreach ($opts as $k => $v) {
        $val = $isList ? $v : $k;
        $label = is_array($v) ? $v[0] : $v;
        $sel = ((string)$val === (string)$selected) ? ' selected' : '';
        $html .= '<option value="' . e($val) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    $s = mb_substr($parts[0], 0, 1) . (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '');
    return mb_strtoupper($s ?: '?');
}

function avatar(?string $name, string $cls = ''): string
{
    $name = $name ?: '?';
    $palette = ['#4f46e5', '#0891b2', '#16a34a', '#d97706', '#db2777', '#7c3aed', '#0d9488', '#dc2626', '#2563eb', '#9333ea'];
    $c = $palette[abs(crc32($name)) % count($palette)];
    return '<span class="avatar ' . e($cls) . '" style="background:' . $c . '" title="' . e($name) . '">' . e(initials($name)) . '</span>';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'json') || !empty($_SERVER['HTTP_X_CSRF'])) {
            json_out(['error' => 'Session expired. Reload the page.'], 419);
        }
        exit('Session expired. Go back, reload the page and try again.');
    }
}

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Make a user-entered link safe to put in href (http/https only). */
function safe_href(?string $u): string
{
    $u = trim((string)$u);
    if ($u === '') {
        return '';
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $u)) {
        $u = 'https://' . $u;
    }
    return preg_match('~^https?://~i', $u) ? $u : '';
}

function normalize_url(?string $u): string
{
    $u = trim((string)$u);
    return $u === '' ? '' : safe_href($u);
}

function short_url(?string $u, int $max = 38): string
{
    $s = preg_replace('~^https?://(www\.)?~i', '', (string)$u);
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
}

function ext_link(?string $u, ?string $label = null, int $max = 38): string
{
    $href = safe_href($u);
    if (!$href) {
        return e($label ?? $u);
    }
    return '<a href="' . e($href) . '" target="_blank" rel="noopener noreferrer">' . e($label ?? short_url($u, $max)) . '</a>';
}

/** Escape text, keep line breaks, turn URLs into links. */
function rich(?string $text): string
{
    $html = nl2br(e($text));
    return preg_replace('~(https?://[^\s<]+)~i', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $html);
}

function excerpt(?string $s, int $n = 80): string
{
    $s = trim(preg_replace('/\s+/', ' ', (string)$s));
    return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s;
}

function pager(int $total, int $per, int $page, array $params): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) {
        return '';
    }
    $p = $params['p'];
    unset($params['p']);
    $html = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($pages > 12 && $i > 2 && $i < $pages - 1 && abs($i - $page) > 2) {
            if ($i == 3 || $i == $pages - 2) $html .= '<span>…</span>';
            continue;
        }
        $cls = $i === $page ? ' class="on"' : '';
        $html .= '<a' . $cls . ' href="' . e(url($p, ['page' => $i] + $params)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

function csv_download(string $filename, array $header, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header);
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r));
    }
    fclose($out);
    exit;
}

function random_password(int $len = 12): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len - 2; $i++) {
        $s .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $s . random_int(0, 9) . '!@#$%'[random_int(0, 4)];
}

function icon(string $name, string $cls = ''): string
{
    return '<i data-lucide="' . e($name) . '" class="ic ' . e($cls) . '"></i>';
}

function is_overdue(?string $date): bool
{
    return $date && $date < today();
}
