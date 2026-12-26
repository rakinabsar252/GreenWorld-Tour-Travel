<?php
/**
 * GREENWorld - admin panel helpers (search, pagination, CSV export, roles).
 * Include after helpers.php + db.php.
 */

/** Run a prepared SELECT with dynamic parameters and return all rows. */
function db_all(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** First column of the first row (COUNT / SUM queries). */
function db_value(mysqli $conn, string $sql, string $types = '', array $params = [])
{
    $rows = db_all($conn, $sql, $types, $params);
    return $rows ? array_values($rows[0])[0] : null;
}

/** Current ?page= (1-based) clamped to the number of pages. Returns [page, pages, offset]. */
function paginate(int $total, int $perPage): array
{
    $pages  = max(1, (int)ceil($total / $perPage));
    $page   = max(1, min($pages, (int)($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $perPage];
}

/** Pager links that keep the current search/filter parameters. */
function render_pager(int $page, int $pages, int $total, int $perPage): string
{
    if ($pages <= 1) {
        return '<div class="pager"><span class="pager-info">' . (int)$total . ' result' . ($total === 1 ? '' : 's') . '</span></div>';
    }
    $params = $_GET;
    unset($params['page'], $params['export']);
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($params) {
        if ($disabled) {
            return '<span class="pager-btn disabled">' . $label . '</span>';
        }
        $qs = http_build_query($params + [], '', '&');
        $href = '?' . ($qs !== '' ? $qs . '&' : '') . 'page=' . $p;
        return '<a class="pager-btn' . ($active ? ' active' : '') . '" href="' . e($href) . '">' . $label . '</a>';
    };
    $from = ($page - 1) * $perPage + 1;
    $to   = min($total, $page * $perPage);
    $html = '<div class="pager"><span class="pager-info">Showing ' . $from . '-' . $to . ' of ' . (int)$total . '</span>';
    $html .= $link($page - 1, '&laquo; Prev', false, $page <= 1);
    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);
    for ($p = $start; $p <= $end; $p++) {
        $html .= $link($p, (string)$p, $p === $page);
    }
    $html .= $link($page + 1, 'Next &raquo;', false, $page >= $pages);
    return $html . '</div>';
}

/** Read a trimmed GET string (max length). */
function get_str(string $key, int $max = 100): string
{
    return mb_substr(trim((string)($_GET[$key] ?? '')), 0, $max);
}

/** Read a GET date (Y-m-d) or ''. */
function get_date(string $key): string
{
    $v = trim((string)($_GET[$key] ?? ''));
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : '';
}

// ---------------------------------------------------------------------
// Roles: super_admin can do everything, manager cannot delete records
// ---------------------------------------------------------------------
function is_super_admin(): bool
{
    return ($_SESSION['admin_role'] ?? '') === 'super_admin';
}

function require_super_admin(string $backUrl): void
{
    if (!is_super_admin()) {
        flash('error', 'Only a super administrator can delete records. You can deactivate them instead.');
        redirect($backUrl);
    }
}

// ---------------------------------------------------------------------
// CSV export (streams every row that matches the current filters)
// ---------------------------------------------------------------------
/** Neutralise spreadsheet formula injection (=, +, -, @ at the start of a cell). */
function csv_cell($v): string
{
    $s = (string)$v;
    if ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) {
        $s = "'" . $s;
    }
    return $s;
}

function send_csv(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");               // UTF-8 BOM so Excel shows the Taka sign correctly
    fputcsv($out, $header);
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_cell', $row));
    }
    fclose($out);
    exit;
}

// ---------------------------------------------------------------------
// Uploaded-image housekeeping
// ---------------------------------------------------------------------
/** True when the browser sent more data than PHP's post_max_size allows (PHP then drops $_POST). */
function post_too_large(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && empty($_POST) && empty($_FILES);
}

/**
 * Delete an uploaded image file once NO package or hotel uses it any more.
 * (Bundled images in images/ are never deleted.)
 */
function release_uploaded_image(mysqli $conn, ?string $path): void
{
    if (!$path || strpos($path, UPLOAD_URL . '/') !== 0) {
        return;
    }
    $uses = (int)db_value($conn, 'SELECT (SELECT COUNT(*) FROM packages WHERE image = ?) + (SELECT COUNT(*) FROM hotels WHERE image = ?)', 'ss', [$path, $path]);
    if ($uses === 0) {
        require_once __DIR__ . '/upload.php';
        delete_uploaded_image($path);
    }
}
