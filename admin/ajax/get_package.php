<?php
// admin/ajax/get_package.php - returns the Edit Package form (HTML) for the modal.
require_once __DIR__ . '/../../php/helpers.php';
require_once __DIR__ . '/../../php/db.php';

if (!is_admin_logged_in()) {
    http_response_code(403);
    exit('Access denied.');
}
$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare('SELECT * FROM packages WHERE package_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$pkg = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pkg) {
    http_response_code(404);
    exit('Package not found.');
}
include __DIR__ . '/../partials/package_form.php';
