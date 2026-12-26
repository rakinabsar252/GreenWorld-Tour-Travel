<?php
// 403 page: used by the web server's ErrorDocument / rewrite rules (see .htaccess)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/php/error_page.php';
http_response_code(403);
render_error_page(403);
