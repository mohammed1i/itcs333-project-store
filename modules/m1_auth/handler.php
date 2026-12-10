<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter - m1_auth handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

// TODO: implement your module's endpoints here (see contracts/).

$method = http_method();
$pdo = db();

// Register
if ($method === 'POST' && $rest === '/register') {

    $data = json_body();
    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    $isAdmin = !empty($data['is_admin']) ? 1 : 0;

    $fields = [];

    if ($username === '') {
        $fields['username'] = 'required';
    }

    if ($password === '') {
        $fields['password'] = 'required';
    }

    if (!empty($fields)) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        send_error(409, 'USERNAME_TAKEN');
    }

    $id = db_insert_and_get_id($pdo, 'users', [
        'username' => $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'is_admin' => $isAdmin
    ]);

    send_json(201, [
        'id' => (int) $id,
        'username' => $username,
        'is_admin' => $isAdmin
    ]);
}

// Login
if ($method === 'POST' && $rest === '/login') {

    $data = json_body();
    $username = (string) ($data['username'] ?? '');
    $password = (string) ($data['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);

    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];

    $_SESSION['token'] = bin2hex(random_bytes(16));

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'token' => $_SESSION['token']
    ]);
}

// Logout
if ($method === 'POST' && $rest === '/logout') {

    $_SESSION = [];
    session_destroy();

    send_json(200, ['ok' => true]);
}

// Me
if ($method === 'GET' && $rest === '/me') {

    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $stmt = $pdo->prepare('SELECT id, username, is_admin FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);

    $user = $stmt->fetch();

    if (!$user) {
        send_error(401, 'AUTH_REQUIRED');
    }

    send_json(200, [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin']
    ]);
}

send_error(404, 'NOT_FOUND');
