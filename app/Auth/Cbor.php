<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Minimaler CBOR-Decoder fuer die Teilmenge, die in WebAuthn-Attestation-Objekten
 * und COSE-Schluesseln vorkommt (Maps, Arrays, Byte-/Text-Strings, Integer).
 */
final class Cbor
{
    private string $data;
    private int $offset;

    public function __construct(string $data, int $offset = 0)
    {
        $this->data = $data;
        $this->offset = $offset;
    }

    public function offset(): int
    {
        return $this->offset;
    }

    public function decode(): mixed
    {
        $byte = $this->readByte();
        $majorType = $byte >> 5;
        $additionalInfo = $byte & 0x1F;
        $length = $this->readLength($additionalInfo);

        return match ($majorType) {
            0 => $length,
            1 => -1 - $length,
            2 => $this->readBytes($length),
            3 => $this->readBytes($length),
            4 => $this->decodeArray($length),
            5 => $this->decodeMap($length),
            6 => $this->decode(),
            7 => $this->decodeSimple($additionalInfo, $length),
            default => throw new \RuntimeException('Unbekannter CBOR-Major-Type.'),
        };
    }

    private function decodeArray(int $length): array
    {
        $result = [];
        for ($i = 0; $i < $length; $i++) {
            $result[] = $this->decode();
        }
        return $result;
    }

    private function decodeMap(int $length): array
    {
        $result = [];
        for ($i = 0; $i < $length; $i++) {
            $key = $this->decode();
            $value = $this->decode();
            $result[$key] = $value;
        }
        return $result;
    }

    private function decodeSimple(int $additionalInfo, int $length): mixed
    {
        return match ($additionalInfo) {
            20 => false,
            21 => true,
            22 => null,
            default => $length,
        };
    }

    private function readByte(): int
    {
        if ($this->offset >= strlen($this->data)) {
            throw new \RuntimeException('CBOR-Daten sind unerwartet zu Ende.');
        }
        return ord($this->data[$this->offset++]);
    }

    private function readBytes(int $length): string
    {
        if ($length < 0 || $this->offset + $length > strlen($this->data)) {
            throw new \RuntimeException('CBOR-Daten sind unerwartet zu Ende.');
        }
        $bytes = substr($this->data, $this->offset, $length);
        $this->offset += $length;
        return $bytes;
    }

    private function readLength(int $additionalInfo): int
    {
        if ($additionalInfo < 24) {
            return $additionalInfo;
        }
        if ($additionalInfo === 24) {
            return $this->readByte();
        }
        if ($additionalInfo === 25) {
            $bytes = $this->readBytes(2);
            return unpack('n', $bytes)[1];
        }
        if ($additionalInfo === 26) {
            $bytes = $this->readBytes(4);
            return unpack('N', $bytes)[1];
        }
        if ($additionalInfo === 27) {
            $bytes = $this->readBytes(8);
            $parts = unpack('N2', $bytes);
            return ($parts[1] << 32) | $parts[2];
        }
        throw new \RuntimeException('Nicht unterstützte CBOR-Längenkodierung.');
    }
}
