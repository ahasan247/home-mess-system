<?php

declare(strict_types=1);

require __DIR__.'/_db_cli.php';

try {
    $db = messDbConfig();
    $defaultPath = dirname(__DIR__).'/storage/app/private/db-backups';
    $targetDir = $argv[1] ?? $defaultPath;

    if (! is_dir($targetDir) && ! mkdir($targetDir, 0700, true) && ! is_dir($targetDir)) {
        throw new RuntimeException('Cannot create the backup directory.');
    }

    $resolvedDir = realpath($targetDir);
    $publicDir = realpath(dirname(__DIR__).'/public');
    if ($resolvedDir === false || ($publicDir !== false &&
        ($resolvedDir === $publicDir || str_starts_with($resolvedDir, $publicDir.DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Backup destination must be outside public/ (web document root).');
    }
    chmod($resolvedDir, 0700);

    $filename = 'home-mess-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql.gz';
    $target = $resolvedDir.DIRECTORY_SEPARATOR.$filename;
    $credentialFile = messClientFile($db);
    $gzip = gzopen($target, 'wb6');
    if ($gzip === false) {
        @unlink($credentialFile);
        throw new RuntimeException('Cannot open the compressed backup file.');
    }
    chmod($target, 0600);

    try {
        messRunProcess([
            messEnv('MYSQLDUMP_BIN', 'mysqldump'),
            '--defaults-extra-file='.$credentialFile,
            '--single-transaction', '--quick', '--no-tablespaces',
            '--skip-add-drop-table', '--set-charset', '--hex-blob',
            '--default-character-set=utf8mb4', '--triggers',
            $db['name'],
        ], static function ($pipe) use ($gzip): void {
            while (! feof($pipe)) {
                $data = fread($pipe, 65536);
                if ($data === false) throw new RuntimeException('Cannot read MySQL dump output.');
                if ($data === '') continue;
                if (gzwrite($gzip, $data) !== strlen($data)) {
                    throw new RuntimeException('Cannot write the compressed backup.');
                }
            }
        }, null);
    } finally {
        gzclose($gzip);
        @unlink($credentialFile);
    }

    if (filesize($target) < 100) {
        @unlink($target);
        throw new RuntimeException('Backup file was unexpectedly small.');
    }

    echo "Backup created: {$target}\n";
    echo "Database: {$db['name']}\n";
    echo "Keep a separate encrypted/offsite copy. Hosting backups have limited retention.\n";
} catch (Throwable $e) {
    if (isset($target) && is_file($target)) @unlink($target);
    fwrite(STDERR, 'BACKUP FAILED: '.$e->getMessage()."\n");
    exit(1);
}
