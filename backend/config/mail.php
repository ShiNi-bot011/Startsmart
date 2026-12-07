<?php
// backend/config/mail.php
// Mail settings for the forgot-password email.
//
// Do NOT put real credentials in this file (it is committed to Git).
// Copy mail.local.php.example to mail.local.php and fill it in there;
// mail.local.php is git-ignored. Environment variables also work.
//
// If MAIL_USERNAME is empty, no email is sent. The message is written to
// backend/storage/mail.log instead, so you can test the reset flow offline.

$mailConfig = [
    'host'        => getenv('MAIL_HOST') ?: 'smtp.gmail.com',
    'port'        => (int) (getenv('MAIL_PORT') ?: 587),
    'secure'      => getenv('MAIL_SECURE') ?: 'tls',   // 'tls' (STARTTLS, port 587), 'ssl' (port 465) or 'none'
    'username'    => getenv('MAIL_USERNAME') ?: '',
    'password'    => getenv('MAIL_PASSWORD') ?: '',
    'from_email'  => getenv('MAIL_FROM') ?: '',
    'from_name'   => 'StartSmart',
    'verify_peer' => true,                              // set false only if Windows reports a certificate error
    'base_url'    => getenv('APP_BASE_URL') ?: '',      // e.g. http://localhost/startsmart/backend/public
];

if (is_file(__DIR__ . '/mail.local.php')) {
    $mailConfig = array_merge($mailConfig, require __DIR__ . '/mail.local.php');
}

return $mailConfig;
