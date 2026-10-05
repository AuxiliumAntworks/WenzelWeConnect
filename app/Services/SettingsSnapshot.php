<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;

/** Immutable values prepared before rendering a settings page. */
final class SettingsSnapshot
{
    private function __construct(private array $values, private bool $exact=false) {}

    public static function offer(PDO $pdo): self
    {
        $values = [];
        try {
            $statement = $pdo->query('SELECT setting_key, setting_value FROM offer_settings WHERE is_active=1');
            foreach ($statement ? $statement->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
                $values[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
        } catch (Throwable) {}
        return new self($values);
    }

    public static function fromValues(array $values): self { return new self($values,true); }

    public function get(string $key, string $default = ''): string
    {
        $value = $this->values[trim($key)] ?? '';
        if ($this->exact && array_key_exists(trim($key),$this->values)) return (string)$this->values[trim($key)];
        return $value !== '' ? $value : $default;
    }
}
