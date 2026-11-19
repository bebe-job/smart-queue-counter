<?php
// Shared by account pages and protected API actions.
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}
header('Cache-Control: no-store');

function auth_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function auth_csrf(): string {
    return $_SESSION['csrf'] ?? ($_SESSION['csrf'] = bin2hex(random_bytes(32)));
}

function auth_check_csrf(): bool {
    return isset($_POST['csrf']) && is_string($_POST['csrf'])
        && hash_equals(auth_csrf(), $_POST['csrf']);
}

function auth_user(): ?array {
    if (empty($_SESSION['user']) || time() - ($_SESSION['last_activity'] ?? 0) > 7200) {
        unset($_SESSION['user']);
        return null;
    }
    $_SESSION['last_activity'] = time();
    return $_SESSION['user'];
}

function auth_require_page(): array {
    $user = auth_user();
    if (!$user) {
        header('Location: ../auth/login.php');
        exit;
    }
    return $user;
}

function auth_require_api(): void {
    if (!auth_user()) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Please sign in to manage the queue.']);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_check_csrf()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Your session changed. Refresh the page and try again.']);
        exit;
    }
}

// Database-backed limits survive browser sessions and apply across accounts.
function auth_rate_limit(mysqli $conn, string $scope, string $identity, int $limit, int $seconds): void {
    $key = hash('sha256', $scope . ':' . $identity);
    $now = time();
    $stmt = $conn->prepare('INSERT INTO auth_rate_limits (bucket_key, attempts, resets_at) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = IF(resets_at <= ?, 1, attempts + 1), resets_at = IF(resets_at <= ?, ?, resets_at)');
    $reset = $now + $seconds;
    $stmt->bind_param('siiii', $key, $reset, $now, $now, $reset);
    $stmt->execute();
    $stmt = $conn->prepare('SELECT attempts FROM auth_rate_limits WHERE bucket_key = ?');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    if ((int) $stmt->get_result()->fetch_assoc()['attempts'] > $limit) {
        throw new RuntimeException('Too many attempts. Please try again later.');
    }
}

function auth_send_otp(mysqli $conn, int $userId): void {
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT email, email_verified_at, otp_sent_at FROM users WHERE id = ? FOR UPDATE');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if (!$user || $user['email_verified_at']) {
            throw new RuntimeException('Please sign in again.');
        }
        if ($user['otp_sent_at'] && strtotime($user['otp_sent_at'] . ' UTC') > time() - 60) {
            throw new RuntimeException('Please wait 60 seconds before requesting another code.');
        }
        $otp = (string) random_int(100000, 999999);
        $hash = password_hash($otp, PASSWORD_DEFAULT);
        $expires = gmdate('Y-m-d H:i:s', time() + 600);
        $sent = gmdate('Y-m-d H:i:s');
        $stmt = $conn->prepare('UPDATE users SET otp_hash = ?, otp_expires_at = ?, otp_sent_at = ?, otp_attempts = 0 WHERE id = ?');
        $stmt->bind_param('sssi', $hash, $expires, $sent, $userId);
        $stmt->execute();
        $from = getenv('SMART_QUEUE_MAIL_FROM') ?: ini_get('sendmail_from');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email delivery is not configured. Please contact the administrator.');
        }
        $message = "Your Smart Queue verification code is: $otp\r\n\r\nThis code expires in 10 minutes. If you did not request it, ignore this email.\r\n";
        if (!@mail($user['email'], 'Your Smart Queue verification code', $message, [
            'From' => $from,
            'Content-Type' => 'text/plain; charset=UTF-8',
        ])) {
            throw new RuntimeException('The verification email could not be sent. Please try again later.');
        }
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
}
