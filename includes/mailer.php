<?php
/**
 * Minimal SMTP client (no external library): AUTH LOGIN over SSL or STARTTLS.
 * Settings come from config/mail.php.
 */

/** Reason the last sendMail() failed ('' when it succeeded). */
function mailLastError(): string
{
    return $GLOBALS['MAIL_LAST_ERROR'] ?? '';
}

function mailConfigured(): bool
{
    return MAIL_USERNAME !== '' && MAIL_PASSWORD !== '';
}

/** Reads one (possibly multi-line) SMTP reply and returns [code, text]. */
function smtpRead($fp): array
{
    $text = '';
    while (($line = fgets($fp, 515)) !== false) {
        $text .= $line;
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }
    return [(int) substr($text, 0, 3), trim($text)];
}

function smtpCmd($fp, string $cmd, array $expect): string
{
    fwrite($fp, $cmd . "\r\n");
    [$code, $text] = smtpRead($fp);
    if (!in_array($code, $expect, true)) {
        throw new RuntimeException('SMTP error: ' . $text);
    }
    return $text;
}

/** Sends an HTML email. Returns true on success; logs the reason and returns false otherwise. */
function sendMail(string $to, string $subject, string $html): bool
{
    $GLOBALS['MAIL_LAST_ERROR'] = '';
    if (!mailConfigured()) {
        $GLOBALS['MAIL_LAST_ERROR'] = 'The Gmail address / App Password are not set in config/mail.php';
        error_log('sendMail: MAIL_USERNAME / MAIL_PASSWORD are not set in config/mail.php');
        return false;
    }
    $fp = null;
    try {
        $remote = (MAIL_SECURE === 'ssl' ? 'ssl://' : 'tcp://') . MAIL_HOST . ':' . MAIL_PORT;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if (!$fp) {
            throw new RuntimeException("Cannot connect to mail server: $errstr ($errno)");
        }
        stream_set_timeout($fp, 15);
        [$code, $text] = smtpRead($fp);
        if ($code !== 220) {
            throw new RuntimeException('SMTP greeting: ' . $text);
        }
        $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
        smtpCmd($fp, "EHLO $host", [250]);
        if (MAIL_SECURE === 'tls') {
            smtpCmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS failed');
            }
            smtpCmd($fp, "EHLO $host", [250]);
        }
        smtpCmd($fp, 'AUTH LOGIN', [334]);
        smtpCmd($fp, base64_encode(MAIL_USERNAME), [334]);
        smtpCmd($fp, base64_encode(MAIL_PASSWORD), [235]);
        smtpCmd($fp, 'MAIL FROM:<' . MAIL_USERNAME . '>', [250]);
        smtpCmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtpCmd($fp, 'DATA', [354]);

        // Well-formed message (helps it land in the Inbox, not Spam): Message-ID on the sender's domain,
        // Reply-To, and a plain-text part next to the HTML (multipart/alternative).
        $domain = substr(strrchr(MAIL_USERNAME, '@'), 1) ?: 'localhost';
        $boundary = 'b' . bin2hex(random_bytes(12));
        $text = preg_replace('~<(br|/p|/h[1-6]|/div)\b[^>]*>~i', "\n", $html);
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8'));
        $text = preg_replace("~\n{3,}~", "\n\n", preg_replace('~[ \t]+~', ' ', $text));
        $headers = [
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'From: =?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . '?= <' . MAIL_USERNAME . '>',
            'Reply-To: <' . MAIL_USERNAME . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $part = fn(string $type, string $content) => "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content));
        $body = $part('text/plain', $text)
            . $part('text/html', '<!doctype html><html><body>' . $html . '</body></html>')
            . "--$boundary--";
        // Base64 body never has a line starting with "." so no dot-stuffing is needed.
        smtpCmd($fp, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.", [250]);
        @smtpCmd($fp, 'QUIT', [221]);
        fclose($fp);
        return true;
    } catch (Throwable $e) {
        $GLOBALS['MAIL_LAST_ERROR'] = $e->getMessage();
        error_log('sendMail failed: ' . $e->getMessage());
        if (is_resource($fp)) {
            fclose($fp);
        }
        return false;
    }
}
