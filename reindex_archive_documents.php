<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/document_text.php';

$root = realpath(__DIR__ . '/uploads/documents');
if ($root === false) {
    fwrite(STDERR, "Document storage folder is unavailable.\n");
    exit(1);
}

$indexed = 0;
$skipped = 0;
$lastId = 0;
$select = $pdo->prepare('SELECT id,file_key,original_filename FROM archive_documents WHERE id>? AND (search_text IS NULL OR search_text=\'\') ORDER BY id LIMIT 100');
$save = $pdo->prepare('UPDATE archive_documents SET search_text=? WHERE id=? AND (search_text IS NULL OR search_text=\'\')');

while (true) {
    $select->execute([$lastId]);
    $batch = $select->fetchAll();
    if (!$batch) break;
    foreach ($batch as $document) {
        $lastId = (int)$document['id'];
        $path = realpath($root . DIRECTORY_SEPARATOR . basename((string)$document['file_key']));
        if (!$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            $skipped++;
            continue;
        }
        try {
            $text = document_extract_text($path, (string)pathinfo((string)$document['original_filename'], PATHINFO_EXTENSION), 24000);
            $save->execute([$text, $lastId]);
            $indexed += $save->rowCount();
        } catch (Throwable $error) {
            $skipped++;
        }
    }
}

fwrite(STDOUT, "Archive document search indexing finished. Indexed: {$indexed}; skipped (unreadable/missing): {$skipped}.\n");
