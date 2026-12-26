<?php
/**
 * Friendly, self-contained error page (works even when the database or session is unavailable).
 * render_error_page(404) etc. Details are only shown in development mode.
 */
function render_error_page(int $code, string $devDetail = ''): void
{
    $texts = [
        400 => ['Bad request', 'We could not understand that request.'],
        403 => ['Access denied', 'You do not have permission to open this page.'],
        404 => ['Page not found', 'The page you are looking for does not exist or has moved.'],
        429 => ['Too many requests', 'Please slow down and try again in a little while.'],
        500 => ['Something went wrong', 'Sorry, something went wrong on our side. Please try again in a moment.'],
        503 => ['Temporarily unavailable', 'The site is temporarily unavailable. Please try again in a few minutes.'],
    ];
    [$title, $msg] = $texts[$code] ?? $texts[500];
    $home = site_path('index.php');
    $css  = site_path('css/style.css');
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (function_exists('send_security_headers')) { send_security_headers(); }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
       . '<title>' . $h($title) . ' - ' . $h(SITE_NAME) . '</title><link rel="stylesheet" href="' . $h($css) . '">'
       . '<style>.err{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:30px;background:#f8f9fa}'
       . '.err .code{font-size:5rem;font-weight:700;color:#2d6a4f;line-height:1}.err h1{margin:.4rem 0;color:#333}.err p{color:#666;max-width:460px;margin:.5rem auto 1.5rem}'
       . '.err a{display:inline-block;background:#2d6a4f;color:#fff;padding:12px 26px;border-radius:6px;text-decoration:none}'
       . '.err pre{margin-top:2rem;text-align:left;background:#fff3cd;color:#664d03;padding:12px;border-radius:6px;max-width:90vw;overflow:auto;font-size:.8rem}</style></head><body>'
       . '<div class="err"><div class="logo" style="font-size:1.8rem;margin-bottom:1rem">GREEN<span>World</span></div>'
       . '<div class="code">' . (int)$code . '</div><h1>' . $h($title) . '</h1><p>' . $h($msg) . '</p>'
       . '<a href="' . $h($home) . '">Back to home</a>'
       . ($devDetail !== '' ? '<pre>DEVELOPMENT MODE (hidden in production):' . "\n" . $h($devDetail) . '</pre>' : '')
       . '</div></body></html>';
}
