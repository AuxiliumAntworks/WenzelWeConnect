<?php
declare(strict_types=1);
$mailLogTestDirectory = sys_get_temp_dir().'/weconnect-mail-log-test-'.bin2hex(random_bytes(8));
$_ENV['MAIL_LOG_DIRECTORY'] = $mailLogTestDirectory;
register_shutdown_function(static function () use ($mailLogTestDirectory): void {
    if (!is_dir($mailLogTestDirectory)) { return; }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($mailLogTestDirectory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($mailLogTestDirectory);
});
