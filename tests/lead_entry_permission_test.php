<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/app/Http/Controller/LeadController.php');
if ($source === false) {
    fwrite(STDERR, "LeadController.php could not be read\n");
    exit(1);
}

$assertGuardedBranch = static function (string $source, string $branch, string $nextBranch): void {
    $start = strpos($source, $branch);
    $end = $start === false ? false : strpos($source, $nextBranch, $start);
    if ($start === false || $end === false) {
        fwrite(STDERR, "lead request branch could not be isolated: ".$branch."\n");
        exit(1);
    }
    $block = substr($source, $start, $end - $start);
    $condition = strpos($block, 'if('.$branch.')');
    $permission = strpos($block, "Auth::requirePermission('customers.edit');");
    $csrf = strpos($block, 'csrf_check();');
    if ($condition === false || $permission === false || $csrf === false || !($condition < $permission && $permission < $csrf)) {
        fwrite(STDERR, "customers.edit must be checked before CSRF and writes in ".$branch."\n");
        exit(1);
    }
};

$assertGuardedBranch($source, '$isEntryCreateRequest', '$isEntryCommentRequest');
$assertGuardedBranch($source, '$isEntryCommentRequest', '$isEntryUpdateRequest');

$editPathList = "['/system/leads/create','/system/leads/edit','/system/leads/entry-create','/system/leads/delete']";
if (!str_contains($source, $editPathList)) {
    fwrite(STDERR, "/system/leads/entry-create must remain classified as an edit route\n");
    exit(1);
}

fwrite(STDOUT, "lead entry permission test passed\n");
