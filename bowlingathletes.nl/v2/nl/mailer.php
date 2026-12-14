<?php
declare(strict_types=1);
// Minimal SMTP sender; authenticated Cloud86 SMTP over STARTTLS (587) or TLS (465).
function send_smtp_mail(string $to, string $subject, string $body): void {
    $m = cfg('smtp', []);
    $host = (string)($m['host'] ?? ''); $port = (int)($m['port'] ?? 587);
    $mode = (string)($m['encryption'] ?? 'tls');
    $user = (string)($m['username'] ?? ''); $pass = (string)($m['password'] ?? '');
    $from = (string)($m['from_email'] ?? ''); $fromName = (string)($m['from_name'] ?? 'Bowling Athletes 2.0');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL) || !$host || !$user || !$pass || !in_array($mode, ['tls', 'ssl'], true) || !in_array($port, [465, 587], true)) {
        throw new RuntimeException('SMTP-instellingen zijn onvolledig of ongeldig.');
    }
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $conn = @stream_socket_client(($mode === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$conn) throw new RuntimeException('SMTP-verbinding niet beschikbaar.');
    stream_set_timeout($conn, 15);
    try {
        smtp_expect($conn, [220]);
        smtp_cmd($conn, 'EHLO bowlingathletes.nl', [250]);
        if ($mode === 'tls') {
            smtp_cmd($conn, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($conn, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('TLS-instelling mislukt.');
            smtp_cmd($conn, 'EHLO bowlingathletes.nl', [250]);
        }
        smtp_cmd($conn, 'AUTH LOGIN', [334]);
        smtp_cmd($conn, base64_encode($user), [334]);
        smtp_cmd($conn, base64_encode($pass), [235]);
        smtp_cmd($conn, 'MAIL FROM:<' . $from . '>', [250]);
        smtp_cmd($conn, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_cmd($conn, 'DATA', [354]);
        $display = mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n");
        $title = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        $headers = [
            'From: ' . $display . ' <' . $from . '>', 'To: <' . $to . '>', 'Subject: ' . $title,
            'Date: ' . gmdate('D, d M Y H:i:s +0000'), 'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
        ];
        // Base64 body prevents SMTP dot-stuffing and non-ASCII encoding problems.
        $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        fwrite($conn, $data . ".\r\n"); smtp_expect($conn, [250]);
        smtp_cmd($conn, 'QUIT', [221]);
    } finally { fclose($conn); }
}
function smtp_expect($conn, array $codes): void {
    $line = '';
    do {
        $line = fgets($conn, 2048);
        if ($line === false || stream_get_meta_data($conn)['timed_out']) throw new RuntimeException('Geen geldig antwoord van SMTP-server.');
    } while (isset($line[3]) && $line[3] === '-');
    if (!in_array((int)substr($line, 0, 3), $codes, true)) throw new RuntimeException('SMTP-server heeft de actie geweigerd.');
}
function smtp_cmd($conn, string $command, array $codes): void {
    if (fwrite($conn, $command . "\r\n") === false) throw new RuntimeException('SMTP-communicatie mislukt.');
    smtp_expect($conn, $codes);
}
