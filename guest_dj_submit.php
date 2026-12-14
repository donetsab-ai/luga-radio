<?php
// Public Guest DJ submission endpoint. GET ?action=token returns a CSRF token, POST (multipart) stores a pending submission.
require_once dirname(__FILE__) . '/inc/guest_dj.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function gdj_submit_respond($status, $payload)
{
    if (function_exists('http_response_code')) {
        http_response_code($status);
    } else {
        header('HTTP/1.1 ' . $status . ' Status');
    }
    echo json_encode($payload);
    exit;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

if ($method === 'GET') {
    gdj_submit_respond(200, array('ok' => true, 'token' => gdj_make_token()));
}
if ($method !== 'POST') {
    gdj_submit_respond(405, array('ok' => false, 'message' => 'Method not allowed.'));
}

// Same-origin check
$host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
if ($origin !== '') {
    $originHost = @parse_url($origin, PHP_URL_HOST);
    $originPort = @parse_url($origin, PHP_URL_PORT);
    $originHost = strtolower((string)$originHost) . ($originPort ? ':' . $originPort : '');
    if ($originHost !== $host) {
        gdj_submit_respond(403, array('ok' => false, 'message' => 'Request was blocked.'));
    }
}

if (empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 0) {
    gdj_submit_respond(413, array('ok' => false, 'message' => 'The upload is too large. Use an image up to 3 MB.'));
}

// Honeypot: pretend success so bots learn nothing
if (!empty($_POST['website'])) {
    gdj_submit_respond(200, array('ok' => true, 'message' => 'Thank you! Your mix was received.', 'reference' => 'gs000000'));
}

$tokenState = gdj_check_token(isset($_POST['token']) ? $_POST['token'] : '');
if ($tokenState === 'too_fast') {
    gdj_submit_respond(429, array('ok' => false, 'message' => 'Please take a moment to review the form and try again.'));
}
if ($tokenState !== 'ok') {
    gdj_submit_respond(403, array('ok' => false, 'refresh' => true, 'message' => 'The form expired. Please try again.'));
}

if (!gdj_rate_allowed()) {
    gdj_submit_respond(429, array('ok' => false, 'message' => 'Too many submissions from your connection. Please try again later.'));
}

$result = gdj_validate_submission($_POST);
$errors = $result[0];
$fields = $result[1];

$hasImage = isset($_FILES['image']) && is_array($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE;
if ($hasImage && $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    $errors['image'] = ($_FILES['image']['error'] === UPLOAD_ERR_INI_SIZE || $_FILES['image']['error'] === UPLOAD_ERR_FORM_SIZE) ? 'Image is larger than 3 MB.' : 'Image upload failed.';
}
if ($errors) {
    gdj_submit_respond(422, array('ok' => false, 'errors' => $errors, 'message' => 'Please correct the highlighted fields.'));
}

if (gdj_find_duplicate($fields['email'], $fields['mix_url'])) {
    gdj_submit_respond(409, array('ok' => false, 'message' => 'This mix has already been submitted.'));
}

$id = gdj_new_id();
$imageFile = '';
if ($hasImage) {
    if (!is_uploaded_file($_FILES['image']['tmp_name'])) {
        gdj_submit_respond(400, array('ok' => false, 'errors' => array('image' => 'Image upload failed.'), 'message' => 'Image upload failed.'));
    }
    $imageFile = $id . '.jpg';
    $error = '';
    if (!gdj_store_image($_FILES['image']['tmp_name'], (int)$_FILES['image']['size'], gdj_dir('uploads') . '/' . $imageFile, $error)) {
        gdj_submit_respond(422, array('ok' => false, 'errors' => array('image' => $error), 'message' => $error));
    }
}

$sub = array(
    'id' => $id,
    'created' => time(),
    'updated' => time(),
    'status' => 'pending',
    'name' => $fields['name'],
    'email' => $fields['email'],
    'country' => $fields['country'],
    'title' => $fields['title'],
    'genre' => $fields['genre'],
    'duration' => $fields['duration'],
    'description' => $fields['description'],
    'tracklist' => $fields['tracklist'],
    'mix_url' => $fields['mix_url'],
    'socials' => $fields['socials'],
    'image' => $imageFile,
    'consent_rules' => true,
    'consent_rights' => true,
    'ip_hash' => gdj_hash(gdj_client_ip()),
    'notes' => array(),
    'dj_slug' => '',
    'mix_slug' => ''
);
if (!gdj_save_submission($sub)) {
    if ($imageFile !== '') {
        @unlink(gdj_dir('uploads') . '/' . $imageFile);
    }
    gdj_submit_respond(503, array('ok' => false, 'message' => 'Could not save your submission. Please try again later.'));
}
gdj_rate_record();
@gdj_notify_admin_new($sub);

gdj_submit_respond(200, array('ok' => true, 'message' => 'Thank you! Your mix was received and will be reviewed by our team.', 'reference' => $id));
