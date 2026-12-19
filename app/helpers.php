<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Gate;
use App\Core\HttpException;
use App\Core\Labels;
use App\Core\Database;

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['__config'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '', array $query = []): string
{
    $base = rtrim((string) config('app.base_path', ''), '/');
    $path = '/' . ltrim($path, '/');
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
    return $base . $path . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

/** Redirect back to a local path given in the form, or to the fallback. */
function redirect_back(string $fallback): never
{
    $to = (string) ($_POST['_back'] ?? '');
    if ($to !== '' && str_starts_with($to, '/') && !str_starts_with($to, '//')) {
        $base = rtrim((string) config('app.base_path', ''), '/');
        if ($base !== '' && str_starts_with($to, $base)) {
            $to = substr($to, strlen($base));
        }
        header('Location: ' . url(parse_url($to, PHP_URL_PATH) ?: '/') . (($q = parse_url($to, PHP_URL_QUERY)) ? '?' . $q : ''), true, 303);
        exit;
    }
    redirect($fallback);
}

function abort(int $code, string $message = ''): never
{
    throw new HttpException($code, $message);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function auth_user(): ?array
{
    return Auth::user();
}

function uid(): int
{
    return (int) (Auth::user()['id'] ?? 0);
}

function can(string $permission): bool
{
    return Gate::can($permission);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function remember_input(array $input): void
{
    unset($input['_csrf'], $input['password'], $input['password_confirm'], $input['current_password']);
    $_SESSION['_old'] = $input;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old_current'][$key] ?? $default;
}

function has_old(): bool
{
    return !empty($_SESSION['_old_current']);
}

/** Old input when the form was sent back with errors, else the record's value. */
function val(string $key, ?array $record = null, mixed $default = ''): mixed
{
    if (has_old()) {
        return $_SESSION['_old_current'][$key] ?? $default;
    }
    return $record[$key] ?? $default;
}

function field_error(string $field): string
{
    $msg = $_SESSION['_errors_current'][$field] ?? null;
    return $msg ? '<span class="field-error">' . e($msg) . '</span>' : '';
}

function err_class(string $field): string
{
    return isset($_SESSION['_errors_current'][$field]) ? ' invalid' : '';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function input_int(string $key): ?int
{
    $v = input($key);
    return ($v !== '' && ctype_digit($v)) ? (int) $v : null;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function fmt_dt(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $t = strtotime($dt);
    return $t ? date('j M Y, H:i', $t) : '—';
}

function fmt_date(?string $d): string
{
    if (!$d) {
        return '—';
    }
    $t = strtotime($d);
    return $t ? date('j M Y', $t) : '—';
}

function fmt_time(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $t = strtotime($dt);
    return $t ? date('H:i', $t) : '';
}

/** Hours between two datetimes, as a short human string. */
function fmt_duration(?string $from, ?string $to): string
{
    if (!$from || !$to) {
        return '—';
    }
    $mins = (int) round((strtotime($to) - strtotime($from)) / 60);
    if ($mins < 0) {
        return '—';
    }
    if ($mins < 60) {
        return $mins . ' min';
    }
    if ($mins < 60 * 48) {
        return intdiv($mins, 60) . ' h ' . ($mins % 60) . ' min';
    }
    return round($mins / 1440, 1) . ' days';
}

function fmt_hours(mixed $h): string
{
    if ($h === null || $h === '') {
        return '—';
    }
    return rtrim(rtrim(number_format((float) $h, 1), '0'), '.') . ' h';
}

function label(string $group, ?string $key): string
{
    return Labels::get($group, $key);
}

function label_map(string $group): array
{
    return Labels::of($group);
}

function badge(string $group, ?string $key): string
{
    if ($key === null || $key === '') {
        return '';
    }
    return '<span class="badge tone-' . e(Labels::tone($group, $key)) . '">' . e(Labels::get($group, $key)) . '</span>';
}

/** <option> list. $map is value => label. */
function options(array $map, mixed $selected = null, ?string $placeholder = null): string
{
    $html = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($map as $value => $text) {
        $sel = ((string) $selected === (string) $value && $selected !== null && $selected !== '') ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($text) . '</option>';
    }
    return $html;
}

function checked(mixed $cond): string
{
    return $cond ? ' checked' : '';
}

function str_limit(?string $s, int $len = 80): string
{
    $s = (string) $s;
    return mb_strlen($s) > $len ? mb_substr($s, 0, $len - 1) . '…' : $s;
}

function setting(string $name, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (Database::all('SELECT name, value FROM settings') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache[$name] ?? $default;
}

/** Current request path, without base path and query string. */
function current_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim((string) config('app.base_path', ''), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    return '/' . trim($path, '/');
}

function current_url(): string
{
    return $_SERVER['REQUEST_URI'] ?? '/';
}

function nav_active(string $prefix): string
{
    $p = current_path();
    if ($prefix === '/') {
        return $p === '/' ? ' active' : '';
    }
    return ($p === $prefix || str_starts_with($p, $prefix . '/')) ? ' active' : '';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function is_valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/** Accepts the HTML datetime-local format and returns Y-m-d H:i:s, or null. */
function parse_dt(string $v): ?string
{
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $v);
        if ($dt !== false) {
            return $dt->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/** Y-m-d H:i:s → value for <input type="datetime-local">. */
function dt_input(?string $v): string
{
    return $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

function pick(array $source, array $keys): array
{
    $out = [];
    foreach ($keys as $k) {
        $out[$k] = $source[$k] ?? null;
    }
    return $out;
}

/** Bar chart as inline SVG (no inline CSS, CSP-safe). $rows = [[label, value], ...] */
function svg_bars(array $rows, string $tone = 'accent', int $width = 520): string
{
    if (!$rows) {
        return '<p class="muted">No data for this period.</p>';
    }
    $max = max(1, ...array_map(static fn($r) => (float) $r[1], $rows));
    $rowH = 26;
    $labelW = 190;
    $barW = $width - $labelW - 56;
    $h = count($rows) * $rowH + 4;
    $svg = '<svg class="bars" viewBox="0 0 ' . $width . ' ' . $h . '" role="img" aria-label="Bar chart">';
    foreach (array_values($rows) as $i => [$lab, $val]) {
        $y = $i * $rowH + 2;
        $w = max(0, round(((float) $val / $max) * $barW, 1));
        $svg .= '<text x="0" y="' . ($y + 16) . '" class="bar-label">' . e(str_limit((string) $lab, 28)) . '</text>';
        $svg .= '<rect x="' . $labelW . '" y="' . ($y + 5) . '" width="' . $barW . '" height="14" rx="3" class="bar-track"/>';
        $svg .= '<rect x="' . $labelW . '" y="' . ($y + 5) . '" width="' . $w . '" height="14" rx="3" class="bar-fill tone-' . e($tone) . '"/>';
        $svg .= '<text x="' . ($labelW + $barW + 8) . '" y="' . ($y + 16) . '" class="bar-value">' . e(is_float($val + 0) && floor((float) $val) != (float) $val ? number_format((float) $val, 1) : (string) (int) $val) . '</text>';
    }
    return $svg . '</svg>';
}

/** A 0–100 percentage bar with its value, as inline SVG. */
function svg_meter(int|float $pct, string $tone = 'accent'): string
{
    $pct = max(0, min(100, (float) $pct));
    return '<svg class="meter" viewBox="0 0 220 14" role="img" aria-label="' . e(round($pct)) . ' percent">'
        . '<rect x="0" y="2" width="180" height="10" rx="3" class="bar-track"/>'
        . '<rect x="0" y="2" width="' . round($pct * 1.8, 1) . '" height="10" rx="3" class="bar-fill tone-' . e($tone) . '"/>'
        . '<text x="188" y="11" class="bar-value">' . e(round($pct)) . '%</text></svg>';
}

/** Two-series daily trend line chart as inline SVG. $days = ['Y-m-d' => [a, b]] */
function svg_trend(array $days, array $names, int $width = 640, int $height = 180): string
{
    if (!$days) {
        return '<p class="muted">No data for this period.</p>';
    }
    $padL = 32; $padR = 10; $padT = 10; $padB = 24;
    $max = 1;
    foreach ($days as $vals) {
        $max = max($max, ...array_map('floatval', $vals));
    }
    $max = (int) ceil($max);
    $n = count($days);
    $x = static fn(int $i) => $padL + ($n > 1 ? $i * ($width - $padL - $padR) / ($n - 1) : 0);
    $y = static fn(float $v) => $padT + ($height - $padT - $padB) * (1 - $v / $max);
    $svg = '<svg class="trend" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="Trend chart">';
    foreach ([0, $max / 2, $max] as $g) {
        $gy = round($y((float) $g), 1);
        $svg .= '<line x1="' . $padL . '" x2="' . ($width - $padR) . '" y1="' . $gy . '" y2="' . $gy . '" class="grid"/>';
        $svg .= '<text x="' . ($padL - 6) . '" y="' . ($gy + 4) . '" class="axis" text-anchor="end">' . e((string) round($g)) . '</text>';
    }
    $keys = array_keys($days);
    foreach ([0 => 'start', intdiv($n - 1, 2) => 'middle', $n - 1 => 'end'] as $i => $anchor) {
        $svg .= '<text x="' . round($x($i), 1) . '" y="' . ($height - 6) . '" class="axis" text-anchor="' . $anchor . '">' . e(date('j M', strtotime($keys[$i]))) . '</text>';
    }
    foreach ([0, 1] as $s) {
        $pts = [];
        $i = 0;
        foreach ($days as $vals) {
            $pts[] = round($x($i), 1) . ',' . round($y((float) $vals[$s]), 1);
            $i++;
        }
        $svg .= '<polyline points="' . implode(' ', $pts) . '" class="series s' . $s . '"/>';
    }
    $svg .= '</svg>';
    $svg .= '<div class="legend"><span class="key s0"></span>' . e($names[0]) . '<span class="key s1"></span>' . e($names[1]) . '</div>';
    return $svg;
}
