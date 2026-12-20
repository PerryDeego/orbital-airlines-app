<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight SMTP-less mailer. Every message is written as a standard .eml
 * file into storage/outbox (and logged), so the full confirmation flow works
 * in local XAMPP without an SMTP server. Swap deliver() for PHPMailer/SMTP in production.
 */
final class Mailer
{
    /**
     * @param array<int, array{name:string, mime:string, content:string}> $attachments
     * @return string path of the queued .eml file
     */
    public static function send(string $to, string $subject, string $htmlBody, array $attachments = []): string
    {
        $from = config('mail.from');
        $smtp = config('mail.smtp');
        if (is_array($smtp) && !empty($smtp['host'])) {
            self::sendViaSmtp($to, $subject, $htmlBody, $attachments);
            @file_put_contents(config('paths.logs') . '/mail.log', date('c') . " to={$to} subject={$subject} transport=smtp\n", FILE_APPEND);
            return 'smtp:' . $to;
        }
        $boundary = '=_Orbital_' . bin2hex(random_bytes(8));
        $headers = [
            'Date: ' . date('r'),
            'From: ' . config('app.name') . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@orbitalairlines.test>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
        ];
        $body = "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";

        foreach ($attachments as $attachment) {
            $body .= "--{$boundary}\r\n";
            $body .= 'Content-Type: ' . $attachment['mime'] . '; name="' . $attachment['name'] . "\"\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n";
            $body .= 'Content-Disposition: attachment; filename="' . $attachment['name'] . "\"\r\n\r\n";
            $body .= chunk_split(base64_encode($attachment['content'])) . "\r\n";
        }
        $body .= "--{$boundary}--\r\n";

        $dir = config('paths.outbox');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $safeTo = preg_replace('/[^a-zA-Z0-9@._-]/', '_', $to) ?: 'recipient';
        $file = $dir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(2)) . '_' . $safeTo . '.eml';
        @file_put_contents($file, implode("\r\n", $headers) . "\r\n\r\n" . $body);
        @file_put_contents(config('paths.logs') . '/mail.log', date('c') . " to={$to} subject={$subject} file=" . basename($file) . "\n", FILE_APPEND);

        return $file;
    }

    private static function sendViaSmtp(string $to, string $subject, string $htmlBody, array $attachments): void
    {
        $smtp = config('mail.smtp');
        $host = (string) $smtp['host'];
        $port = (int) $smtp['port'];
        $security = strtolower((string) $smtp['security']);
        $transport = $security === 'ssl' ? 'ssl://' . $host : $host;
        $socket = @stream_socket_client(
            $transport . ':' . $port,
            $errno,
            $error,
            15,
            STREAM_CLIENT_CONNECT
        );
        if (!$socket) {
            throw new \RuntimeException('Unable to connect to SMTP server: ' . $error);
        }
        stream_set_timeout($socket, 15);

        self::smtpRead($socket);
        self::smtpCommand($socket, 'EHLO localhost');

        if ($security === 'tls') {
            self::smtpCommand($socket, 'STARTTLS');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                throw new \RuntimeException('Unable to establish a TLS connection to the SMTP server.');
            }
            self::smtpCommand($socket, 'EHLO localhost');
        }

        $username = (string) ($smtp['username'] ?? '');
        $password = (string) ($smtp['password'] ?? '');
        if ($username !== '') {
            self::smtpCommand($socket, 'AUTH LOGIN');
            self::smtpCommand($socket, base64_encode($username));
            self::smtpCommand($socket, base64_encode($password));
        }

        $from = (string) config('mail.from');
        self::smtpCommand($socket, 'MAIL FROM:<' . $from . '>');
        self::smtpCommand($socket, 'RCPT TO:<' . $to . '>');
        self::smtpCommand($socket, 'DATA');

        $boundary = '=_Orbital_' . bin2hex(random_bytes(8));
        $message = [
            'Date: ' . date('r'),
            'From: ' . config('app.name') . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
            '',
            '--' . $boundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($htmlBody)),
        ];
        foreach ($attachments as $attachment) {
            $message[] = '--' . $boundary;
            $message[] = 'Content-Type: ' . $attachment['mime'] . '; name="' . $attachment['name'] . '"';
            $message[] = 'Content-Transfer-Encoding: base64';
            $message[] = 'Content-Disposition: attachment; filename="' . $attachment['name'] . '"';
            $message[] = '';
            $message[] = chunk_split(base64_encode($attachment['content']));
        }
        $message[] = '--' . $boundary . '--';

        $data = implode("\r\n", $message);
        fwrite($socket, $data . "\r\n.\r\n");
        self::smtpRead($socket);
        self::smtpCommand($socket, 'QUIT');
        fclose($socket);
    }

    private static function smtpCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
        $response = self::smtpRead($socket);
        $code = (int) substr(ltrim($response), 0, 3);
        if ($code < 200 || $code >= 400) {
            throw new \RuntimeException('SMTP command failed: ' . trim($response));
        }
    }

    private static function smtpRead($socket): string
    {
        $response = '';
        while (!feof($socket)) {
            $line = fgets($socket, 515);
            if ($line === false) {
                break;
            }
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }
}
