<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class SmtpSocketConnection implements SmtpConnection
{
    private mixed $socket;

    public function __construct(array $settings)
    {
        $remote = ($settings['encryption'] === 'ssl' ? 'ssl://' : 'tcp://').$settings['host'].':'.$settings['port'];
        $this->socket = @stream_socket_client($remote, $errno, $error, $settings['timeout'], STREAM_CLIENT_CONNECT);
        if (!$this->socket) { throw new RuntimeException('SMTP-Verbindung fehlgeschlagen: '.$error.' ('.$errno.')'); }
        stream_set_timeout($this->socket, $settings['timeout']);
    }

    public function read(): string
    {
        $data = '';
        while (!feof($this->socket)) {
            $line = fgets($this->socket, 2048);
            if ($line === false) { break; }
            $data .= $line;
            if (preg_match('/^\d{3}\s/', $line)) { break; }
        }
        return $data;
    }

    public function write(string $data): void
    {
        $offset = 0;
        while ($offset < strlen($data)) {
            $written = fwrite($this->socket, substr($data, $offset));
            if ($written === false || $written === 0) { throw new RuntimeException('SMTP-Verbindung beim Schreiben unterbrochen.'); }
            $offset += $written;
        }
    }

    public function startTls(): bool
    {
        return stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true;
    }

    public function close(): void
    {
        if (is_resource($this->socket)) { fclose($this->socket); }
    }
}
