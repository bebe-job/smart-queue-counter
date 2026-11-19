<?php
if (!isset($page) || !in_array($page, ['login', 'register', 'verify'], true)) {
    header('Location: login.php');
    exit;
}
require_once __DIR__ . '/../config/auth.php';
if (auth_user()) {
    header('Location: ../displays/admin.php');
    exit;
}
$error = '';
$notice = '';
$name = '';
$email = '';
$pending = $_SESSION['pending_user'] ?? null;
if ($page === 'verify' && !$pending) {
    header('Location: login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!auth_check_csrf()) {
            throw new RuntimeException('Your session changed. Refresh this page and try again.');
        }
        require __DIR__ . '/../config/connect.php';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if ($page === 'verify') {
            auth_rate_limit($conn, 'verify-ip', $ip, 40, 600);
            if (($_POST['action'] ?? '') === 'resend') {
                auth_rate_limit($conn, 'mail-ip', $ip, 10, 3600);
                auth_rate_limit($conn, 'mail-user', (string) $pending['id'], 5, 3600);
                auth_send_otp($conn, (int) $pending['id']);
                $notice = 'A new code has been sent. Check your inbox and spam folder.';
            } else {
                $code = trim((string) ($_POST['otp'] ?? ''));
                $conn->begin_transaction();
                $stmt = $conn->prepare('SELECT * FROM users WHERE id = ? FOR UPDATE');
                $stmt->bind_param('i', $pending['id']);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                if (!$user || $user['email_verified_at'] || !$user['otp_hash'] || strtotime($user['otp_expires_at'] . ' UTC') <= time() || (int) $user['otp_attempts'] >= 5) {
                    $conn->rollback();
                    throw new RuntimeException('This code expired or reached its attempt limit. Request a new code.');
                }
                if (!preg_match('/^[0-9]{6}$/D', $code) || !password_verify($code, $user['otp_hash'])) {
                    $stmt = $conn->prepare('UPDATE users SET otp_attempts = otp_attempts + 1 WHERE id = ?');
                    $stmt->bind_param('i', $user['id']);
                    $stmt->execute();
                    $conn->commit();
                    throw new RuntimeException('Incorrect code. You have ' . (4 - (int) $user['otp_attempts']) . ' attempts remaining.');
                }
                $stmt = $conn->prepare('UPDATE users SET email_verified_at = NOW(), otp_hash = NULL, otp_expires_at = NULL, otp_attempts = 0 WHERE id = ?');
                $stmt->bind_param('i', $user['id']);
                $stmt->execute();
                $conn->commit();
                unset($_SESSION['pending_user']);
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email']];
                $_SESSION['last_activity'] = time();
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                header('Location: ../displays/admin.php');
                exit;
            }
        } else {
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            if (strpos($password, "\0") !== false) {
                throw new RuntimeException('Enter a valid password.');
            }
            $name = trim((string) ($_POST['name'] ?? ''));
            auth_rate_limit($conn, 'account-ip', $ip, 30, 900);
            auth_rate_limit($conn, 'account-email', $email, 10, 900);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
                throw new RuntimeException('Enter a valid email address.');
            }
            if ($page === 'register') {
                if ($name === '' || mb_strlen($name) > 100) {
                    throw new RuntimeException('Enter your name (up to 100 characters).');
                }
                if (strlen($password) < 8 || strlen($password) > 72) {
                    throw new RuntimeException('Use a password between 8 and 72 bytes.');
                }
                if ($password !== ($_POST['confirm_password'] ?? '')) {
                    throw new RuntimeException('The passwords do not match.');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                try {
                    $stmt = $conn->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
                    $stmt->bind_param('sss', $name, $email, $hash);
                    $stmt->execute();
                } catch (mysqli_sql_exception $exception) {
                    if ($exception->getCode() === 1062) {
                        throw new RuntimeException('Unable to register this email. Try signing in to your existing account.');
                    }
                    throw $exception;
                }
                $user = ['id' => $conn->insert_id, 'name' => $name, 'email' => $email, 'email_verified_at' => null];
            } else {
                $stmt = $conn->prepare('SELECT * FROM users WHERE email = ?');
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                // Verify against a dummy hash too, to reduce account timing differences.
                $valid = password_verify($password, $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                if (!$user || !$valid || strlen($password) > 72) {
                    throw new RuntimeException('Incorrect email or password.');
                }
            }
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            if (!$user['email_verified_at']) {
                $_SESSION['pending_user'] = ['id' => $user['id'], 'email' => $user['email']];
                try {
                    auth_rate_limit($conn, 'mail-ip', $ip, 10, 3600);
                    auth_rate_limit($conn, 'mail-user', (string) $user['id'], 5, 3600);
                    auth_send_otp($conn, (int) $user['id']);
                    $_SESSION['verification_notice'] = 'We sent a six-digit code to your email address.';
                } catch (RuntimeException $exception) {
                    $_SESSION['verification_error'] = $exception->getMessage();
                }
                header('Location: verify.php');
                exit;
            }
            unset($_SESSION['pending_user']);
            $_SESSION['user'] = ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email']];
            $_SESSION['last_activity'] = time();
            header('Location: ../displays/admin.php');
            exit;
        }
    } catch (mysqli_sql_exception $exception) {
        if (isset($conn)) $conn->rollback();
        error_log('Smart Queue account database error: ' . $exception->getMessage());
        $error = 'Account service unavailable. Ask the administrator to check the database setup.';
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}
if ($page === 'verify') {
    $notice = $notice ?: ($_SESSION['verification_notice'] ?? '');
    $error = $error ?: ($_SESSION['verification_error'] ?? '');
    unset($_SESSION['verification_notice'], $_SESSION['verification_error']);
}
$titles = ['login' => 'Welcome back', 'register' => 'Create an account', 'verify' => 'Verify your email'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $titles[$page] ?> | Smart Queue</title>
    <link rel="stylesheet" href="../assets/styles/auth.css">
</head>
<body>
<main class="auth-card">
    <a class="brand" href="../displays/public.php">Smart Queue Counter</a>
    <h1><?= $titles[$page] ?></h1>
    <p class="intro"><?= $page === 'verify' ? 'Enter the code sent to ' . auth_escape($pending['email']) . '. It expires in 10 minutes.' : 'Sign in to manage your service counter.' ?></p>
    <?php if ($error): ?><p class="message error" role="alert"><?= auth_escape($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p class="message success" role="status"><?= auth_escape($notice) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= auth_escape(auth_csrf()) ?>">
        <?php if ($page === 'verify'): ?>
            <label for="otp">Verification code</label>
            <input id="otp" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required autofocus>
            <button type="submit">Verify email</button>
        <?php else: ?>
            <?php if ($page === 'register'): ?>
                <label for="name">Full name</label>
                <input id="name" name="name" autocomplete="name" maxlength="100" value="<?= auth_escape($name) ?>" required>
            <?php endif; ?>
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= auth_escape($email) ?>" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="<?= $page === 'register' ? 'new-password' : 'current-password' ?>" <?= $page === 'register' ? 'minlength="8" maxlength="72"' : '' ?> required>
            <?php if ($page === 'register'): ?>
                <p class="hint">Use at least 8 characters.</p>
                <label for="confirm_password">Confirm password</label>
                <input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
            <?php endif; ?>
            <button type="submit"><?= $page === 'register' ? 'Create account' : 'Sign in' ?></button>
        <?php endif; ?>
    </form>
    <?php if ($page === 'verify'): ?>
        <form method="post" class="resend-form">
            <input type="hidden" name="csrf" value="<?= auth_escape(auth_csrf()) ?>">
            <input type="hidden" name="action" value="resend">
            <button class="secondary" type="submit">Resend code</button>
        </form>
        <p class="hint">Check your spam folder. Wait 60 seconds between requests.</p>
        <p class="footer"><a href="login.php">Back to sign in</a></p>
    <?php else: ?>
        <p class="footer"><?= $page === 'register' ? 'Already have an account? <a href="login.php">Sign in</a>' : 'New here? <a href="register.php">Create an account</a>' ?></p>
    <?php endif; ?>
    <a class="public-link" href="../displays/public.php">Open public queue display</a>
</main>
</body>
</html>
