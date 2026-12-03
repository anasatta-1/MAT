<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$directory = __DIR__.'/uploads/.chunks';
if (!is_dir($directory)) {
    fwrite(STDOUT, "No temporary upload directory exists.\n");
    exit(0);
}

$cutoff = time() - 86400;
$removed = 0;
foreach (new DirectoryIterator($directory) as $entry) {
    if ($entry->isDot() || !$entry->isFile() || $entry->getMTime() >= $cutoff) continue;
    if (@unlink($entry->getPathname())) $removed++;
}
fwrite(STDOUT, "Removed {$removed} expired upload chunk file(s).\n");
