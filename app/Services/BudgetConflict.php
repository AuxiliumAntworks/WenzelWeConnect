<?php
declare(strict_types=1);
namespace App\Services;

/** Concurrent change of a budget plan (stale revision); the user reloads, input stays visible. */
final class BudgetConflict extends \DomainException {}
