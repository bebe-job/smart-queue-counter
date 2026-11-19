# Login, registration and email OTP

Start Apache and MySQL, then open `http://localhost/smart-queue-counter/`.
Import `database/auth.sql` in phpMyAdmin for an existing database, or `database/schema.sql` for a new installation. Existing queue data is preserved.

## Gmail SMTP on XAMPP

In `C:\xampp\sendmail\sendmail.ini` configure:

```ini
smtp_server=smtp.gmail.com
smtp_port=587
smtp_ssl=tls
auth_username=YOUR_GMAIL_ADDRESS
auth_password=YOUR_GOOGLE_APP_PASSWORD
force_sender=YOUR_GMAIL_ADDRESS
```

Enable Google 2-Step Verification and generate an app password for this sender. Keep credentials outside this project.

In `C:\xampp\php\php.ini` configure:

```ini
sendmail_path = "C:\xampp\sendmail\sendmail.exe -t"
sendmail_from = YOUR_GMAIL_ADDRESS
```

Restart Apache. `SMART_QUEUE_MAIL_FROM` can override the sender through the Apache environment. PHP accepting a message does not guarantee delivery: check sendmail/provider logs and spam folders if codes do not arrive.

## Behavior

Every registered and verified account can operate Counter 1. Registration is open; restrict it before a private staff-only deployment.

Passwords and OTPs are hashed. Codes expire after ten minutes and five incorrect attempts. Resending replaces the previous code and requires a 60-second wait. Mail is limited to five requests per account and ten per IP per hour. Account and verification requests also have database-backed limits.

Unverified accounts can sign in with their password to retry verification. Registering an existing email does not replace its password. Failed delivery never verifies accounts automatically.

Sessions expire after two hours of inactivity. Admin actions and logout require CSRF-protected POST requests. Use HTTPS outside local development. Public queue display and ESP32 endpoints remain accessible.

Periodically remove expired rate-limit rows with `DELETE FROM auth_rate_limits WHERE resets_at < UNIX_TIMESTAMP();`.

Test registration, email receipt, invalid/expired codes, resend, logout and login after setup. Anonymous admin API requests must return HTTP 401.
