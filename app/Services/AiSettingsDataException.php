<?php
declare(strict_types=1);
namespace App\Services;

/** Only fixed, secret-free messages suitable for the protected settings page. */
final class AiSettingsDataException extends \RuntimeException {}
