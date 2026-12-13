<?php
// backend/config/mailer.php
// Small dependency-free SMTP sender used for password reset emails.

function mailConfig(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/mail.php';
    }
    return $config;
}

function mailLog(string $text): void
{
    $dir = __DIR__ . '/../storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/mail.log', '[' . date('Y-m-d H:i:s') . "] " . $text . "\n", FILE_APPEND);
}

/** Base URL of the public folder, used to build links inside emails. */
function appBaseUrl(): string
{
    $configured = trim(mailConfig()['base_url']);
    if ($configured !== '') {
        return rtrim($configured, '/');
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return $scheme . '://' . $host . $dir;
}

function smtpRead($fp): array
{
    $text = '';
    $code = 0;
    while (($line = fgets($fp, 515)) !== false) {
        $text .= $line;
        $code = (int) substr($line, 0, 3);
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return [$code, trim($text)];
}

function smtpCommand($fp, string $command, array $expected, bool $secret = false): bool
{
    fwrite($fp, $command . "\r\n");
    [$code, $text] = smtpRead($fp);
    if (!in_array($code, $expected, true)) {
        $label = $secret ? '(credentials hidden)' : $command;
        throw new RuntimeException("SMTP '$label' failed: $text");
    }
    return true;
}

/**
 * Send a plain-text email. Returns true on success.
 * With no SMTP username configured, the message is written to backend/storage/mail.log instead.
 */
function sendMail(string $to, string $subject, string $body): bool
{
    $cfg = mailConfig();

    if ($cfg['username'] === '') {
        mailLog("MAIL NOT SENT (SMTP not configured). Logged instead.\nTo: $to\nSubject: $subject\n\n$body\n" . str_repeat('-', 60));
        return true;
    }

    $fromEmail = $cfg['from_email'] !== '' ? $cfg['from_email'] : $cfg['username'];

    try {
        $context = stream_context_create(['ssl' => [
            'verify_peer'      => (bool) $cfg['verify_peer'],
            'verify_peer_name' => (bool) $cfg['verify_peer'],
        ]]);
        $scheme = $cfg['secure'] === 'ssl' ? 'ssl' : 'tcp';
        $fp = @stream_socket_client("$scheme://{$cfg['host']}:{$cfg['port']}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$fp) {
            throw new RuntimeException("Could not connect to SMTP server: $errstr ($errno)");
        }
        stream_set_timeout($fp, 15);

        [$code, $text] = smtpRead($fp);
        if ($code !== 220) {
            throw new RuntimeException("SMTP greeting failed: $text");
        }

        smtpCommand($fp, 'EHLO localhost', [250]);
        if ($cfg['secure'] === 'tls') {
            smtpCommand($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not start TLS (try verify_peer => false if this is a certificate error).');
            }
            smtpCommand($fp, 'EHLO localhost', [250]);
        }

        smtpCommand($fp, 'AUTH LOGIN', [334]);
        smtpCommand($fp, base64_encode($cfg['username']), [334], true);
        smtpCommand($fp, base64_encode($cfg['password']), [235], true);
        smtpCommand($fp, "MAIL FROM:<$fromEmail>", [250]);
        smtpCommand($fp, "RCPT TO:<$to>", [250, 251]);
        smtpCommand($fp, 'DATA', [354]);

        $fromName = str_replace(['"', "\r", "\n"], '', $cfg['from_name']);
        $headers = [
            'Date: ' . date('r'),
            "From: \"$fromName\" <$fromEmail>",
            "To: <$to>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@startsmart.local>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        $normalized = preg_replace("/\r\n|\r|\n/", "\r\n", $body);
        $normalized = preg_replace('/^\./m', '..', $normalized);

        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $normalized . "\r\n.\r\n");
        [$code, $text] = smtpRead($fp);
        if ($code !== 250) {
            throw new RuntimeException("SMTP message rejected: $text");
        }

        fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return true;
    } catch (Throwable $e) {
        mailLog('MAIL FAILED to ' . $to . ': ' . $e->getMessage());
        error_log('StartSmart mail error: ' . $e->getMessage());
        if (isset($fp) && is_resource($fp)) {
            fclose($fp);
        }
        return false;
    }
}
