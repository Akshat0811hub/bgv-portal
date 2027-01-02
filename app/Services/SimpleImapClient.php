<?php

namespace App\Services;

use RuntimeException;

/**
 * Lightweight zero-dependency IMAP-over-SSL client using PHP's built-in openssl stream sockets.
 * Works on Hostinger and Windows without requiring the php-imap extension.
 */
class SimpleImapClient
{
    /** @var resource|null */
    private $socket = null;
    private int $tagCounter = 0;

    public function connect(string $host, int $port, string $username, string $password, int $timeout = 15): void
    {
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $this->socket = @stream_socket_client(
            "ssl://{$host}:{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (! $this->socket) {
            throw new RuntimeException("Could not connect to {$host}:{$port} — {$errstr} ({$errno})");
        }

        stream_set_timeout($this->socket, $timeout);
        $greeting = $this->readLine();
        if (! str_starts_with(trim($greeting), '* OK')) {
            $this->disconnect();
            throw new RuntimeException('Unexpected IMAP server greeting: ' . trim($greeting));
        }

        $resp = $this->command('LOGIN ' . $this->quote($username) . ' ' . $this->quote($password));
        if (! $this->isOk($resp)) {
            $this->disconnect();
            throw new RuntimeException('IMAP login failed. For Gmail, please use a 16-character Google App Password (not your regular Gmail password).');
        }
    }

    /**
     * Fetch ONLY brand-new messages strictly after $lastUid (UID > $lastUid).
     * If $lastUid is null (first sync ever), records the current highest UID as baseline
     * without pulling old historical emails.
     *
     * @return array{
     *     initialized: bool,
     *     max_uid: int,
     *     messages: array<int, array{
     *         uid: string,
     *         message_id: string,
     *         from_name: string,
     *         from_email: string,
     *         subject: string,
     *         date: string,
     *         body_text: string,
     *         attachments: array<int, array{name: string, mime: string, content: string}>
     *     }>
     * }
     */
    public function fetchNewMessagesSinceUid(?int $lastUid, int $limit = 25): array
    {
        $sel = $this->command('SELECT INBOX');
        if (! $this->isOk($sel)) {
            throw new RuntimeException('Could not select INBOX.');
        }

        // First-time baseline: grab highest existing UID (via UIDNEXT - 1 or last UID in INBOX) and skip all old emails
        if ($lastUid === null) {
            $maxUid = 0;
            foreach ($sel as $line) {
                if (preg_match('/\[UIDNEXT\s+(\d+)\]/i', $line, $m)) {
                    $maxUid = max(0, ((int) $m[1]) - 1);
                    break;
                }
            }
            if ($maxUid === 0) {
                $statusResp = $this->command('STATUS INBOX (UIDNEXT)');
                foreach ($statusResp as $line) {
                    if (preg_match('/UIDNEXT\s+(\d+)/i', $line, $m)) {
                        $maxUid = max(0, ((int) $m[1]) - 1);
                        break;
                    }
                }
            }

            return [
                'initialized' => true,
                'max_uid'     => $maxUid,
                'messages'    => [],
            ];
        }

        $nextUid = $lastUid + 1;
        $searchResp = $this->command("UID SEARCH UID {$nextUid}:*");
        $uids = [];
        foreach ($searchResp as $line) {
            if (preg_match('/^\*\s+SEARCH\s+(.+)$/i', trim($line), $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $u) {
                    if (ctype_digit($u) && (int) $u > $lastUid) {
                        $uids[] = (int) $u;
                    }
                }
            }
        }

        if (empty($uids)) {
            return [
                'initialized' => false,
                'max_uid'     => $lastUid,
                'messages'    => [],
            ];
        }

        sort($uids, SORT_NUMERIC);
        $uids = array_slice($uids, 0, max(1, $limit));
        $maxUid = max($lastUid, (int) end($uids));
        $messages = [];

        foreach ($uids as $uid) {
            $raw = $this->fetchRawMessage((string) $uid);
            if ($raw === null || $raw === '') {
                continue;
            }
            $parsed = $this->parseRawRfc822($raw, (string) $uid);
            if ($parsed !== null) {
                $messages[] = $parsed;
            }
        }

        return [
            'initialized' => false,
            'max_uid'     => $maxUid,
            'messages'    => $messages,
        ];
    }

    public function disconnect(): void
    {
        if ($this->socket) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
            }
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    private function fetchRawMessage(string $uid): ?string
    {
        $tag = $this->nextTag();
        $this->writeLine("{$tag} UID FETCH {$uid} (BODY.PEEK[])");

        $raw = '';
        $inLiteral = false;
        $remaining = 0;

        while (true) {
            if ($inLiteral) {
                $chunk = fread($this->socket, min(8192, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $raw .= $chunk;
                $remaining -= strlen($chunk);
                if ($remaining <= 0) {
                    $inLiteral = false;
                }
                continue;
            }

            $line = $this->readLine();
            if ($line === '') {
                break;
            }

            if (preg_match('/\{(\d+)\}\r?\n?$/', $line, $m)) {
                $remaining = (int) $m[1];
                $inLiteral = $remaining > 0;
                continue;
            }

            if (str_starts_with($line, "{$tag} ")) {
                break;
            }
        }

        return $raw !== '' ? $raw : null;
    }

    /**
     * Parse raw RFC822 message into headers, plain-text body, and binary attachments.
     */
    public function parseRawRfc822(string $raw, string $uid = ''): ?array
    {
        $parts = preg_split("/\r?\n\r?\n/", $raw, 2);
        $headerBlock = $parts[0] ?? '';
        $bodyBlock = $parts[1] ?? '';

        $headers = $this->parseHeaders($headerBlock);
        $messageId = trim((string) ($headers['message-id'] ?? ''));
        if ($messageId === '') {
            $messageId = 'imap-uid-' . $uid . '-' . substr(sha1($headerBlock), 0, 12);
        }

        $fromRaw = $this->decodeMimeHeader((string) ($headers['from'] ?? ''));
        [$fromName, $fromEmail] = $this->parseAddress($fromRaw);
        $subject = $this->decodeMimeHeader((string) ($headers['subject'] ?? '(No Subject)'));
        $date = trim((string) ($headers['date'] ?? ''));

        $plainParts = [];
        $htmlParts = [];
        $attachments = [];

        $this->extractMimeParts($headers, $bodyBlock, $plainParts, $htmlParts, $attachments);

        $bodyText = trim(implode("\n\n", array_filter($plainParts)));
        if ($bodyText === '' && ! empty($htmlParts)) {
            $html = implode("\n", $htmlParts);
            $html = preg_replace('/<(br|\/p|\/div|\/tr|\/li)\b[^>]*>/i', "\n", $html);
            $html = preg_replace('/<(style|script)\b[^>]*>.*?<\/\1>/is', '', $html);
            $bodyText = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $bodyText = preg_replace("/\n{3,}/", "\n\n", $bodyText);
        }

        return [
            'uid'         => $uid,
            'message_id'  => $messageId,
            'from_name'   => $fromName,
            'from_email'  => $fromEmail,
            'subject'     => $subject,
            'date'        => $date,
            'body_text'   => $bodyText,
            'attachments' => $attachments,
        ];
    }

    private function extractMimeParts(
        array $headers,
        string $body,
        array &$plainParts,
        array &$htmlParts,
        array &$attachments
    ): void {
        $contentType = (string) ($headers['content-type'] ?? 'text/plain');
        $encoding = strtolower(trim((string) ($headers['content-transfer-encoding'] ?? '')));
        $disposition = (string) ($headers['content-disposition'] ?? '');

        if (preg_match('/^multipart\//i', $contentType) && preg_match('/boundary="?([^";\r\n]+)"?/i', $contentType, $m)) {
            $boundary = '--' . $m[1];
            $segments = explode($boundary, $body);
            // Skip preamble (index 0) and epilogue (starting with --)
            for ($i = 1; $i < count($segments); $i++) {
                $seg = ltrim($segments[$i], "\r\n");
                if ($seg === '' || str_starts_with($seg, '--')) {
                    continue;
                }
                $segParts = preg_split("/\r?\n\r?\n/", $seg, 2);
                if (count($segParts) < 2) {
                    continue;
                }
                $subHeaders = $this->parseHeaders($segParts[0]);
                $subBody = rtrim($segParts[1], "\r\n");
                $this->extractMimeParts($subHeaders, $subBody, $plainParts, $htmlParts, $attachments);
            }
            return;
        }

        $decoded = $this->decodeBody($body, $encoding);
        $mime = strtolower(trim(explode(';', $contentType)[0] ?? 'text/plain'));

        $filename = null;
        if (preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";\r\n]+)"?/i', $disposition, $m)) {
            $filename = $this->decodeMimeHeader(rawurldecode($m[1]));
        } elseif (preg_match('/name="?([^";\r\n]+)"?/i', $contentType, $m)) {
            $filename = $this->decodeMimeHeader($m[1]);
        }

        $isAttachment = $filename !== null
            || stripos($disposition, 'attachment') !== false
            || (! str_starts_with($mime, 'text/') && $decoded !== '');

        if ($isAttachment) {
            if ($decoded !== '' && strlen($decoded) <= 25 * 1024 * 1024) {
                $attachments[] = [
                    'name'    => $filename ?: ('attachment_' . (count($attachments) + 1) . '.bin'),
                    'mime'    => $mime,
                    'content' => $decoded,
                ];
            }
            return;
        }

        if ($mime === 'text/plain') {
            $plainParts[] = $decoded;
        } elseif ($mime === 'text/html') {
            $htmlParts[] = $decoded;
        }
    }

    private function parseHeaders(string $block): array
    {
        $unfolded = preg_replace("/\r?\n[ \t]+/", ' ', $block);
        $lines = preg_split("/\r?\n/", $unfolded) ?: [];
        $headers = [];
        foreach ($lines as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
        }
        return $headers;
    }

    private function decodeBody(string $body, string $encoding): string
    {
        if ($encoding === 'base64') {
            return (string) base64_decode(preg_replace('/\s+/', '', $body), true);
        }
        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode($body);
        }
        return $body;
    }

    private function decodeMimeHeader(string $value): string
    {
        return (string) preg_replace_callback('/=\?([^?]+)\?([BQ])\?([^?]+)\?=/i', function ($m) {
            $charset = strtoupper($m[1]);
            $enc = strtoupper($m[2]);
            $text = $m[3];
            $decoded = $enc === 'B'
                ? (string) base64_decode($text, true)
                : quoted_printable_decode(str_replace('_', ' ', $text));
            if ($charset !== 'UTF-8' && function_exists('mb_convert_encoding')) {
                $decoded = @mb_convert_encoding($decoded, 'UTF-8', $charset) ?: $decoded;
            }
            return $decoded;
        }, $value);
    }

    private function parseAddress(string $fromRaw): array
    {
        if (preg_match('/^(.*?)<([^>]+)>/', $fromRaw, $m)) {
            $name = trim(trim($m[1]), '"\' ');
            $email = strtolower(trim($m[2]));
            return [$name !== '' ? $name : $email, $email];
        }
        $clean = strtolower(trim($fromRaw));
        return [$clean, filter_var($clean, FILTER_VALIDATE_EMAIL) ? $clean : ''];
    }

    private function command(string $cmd): array
    {
        $tag = $this->nextTag();
        $this->writeLine("{$tag} {$cmd}");
        $lines = [];
        while (true) {
            $line = $this->readLine();
            if ($line === '') {
                break;
            }
            $lines[] = $line;
            if (str_starts_with($line, "{$tag} ")) {
                break;
            }
        }
        return $lines;
    }

    private function isOk(array $lines): bool
    {
        $last = end($lines);
        return is_string($last) && (bool) preg_match('/^[A-Z0-9]+\s+OK\b/i', trim($last));
    }

    private function writeLine(string $line): void
    {
        fwrite($this->socket, $line . "\r\n");
    }

    private function readLine(): string
    {
        $line = fgets($this->socket, 65536);
        return $line === false ? '' : $line;
    }

    private function nextTag(): string
    {
        return 'A' . (++$this->tagCounter);
    }

    private function quote(string $str): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $str) . '"';
    }
}
