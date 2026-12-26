<?php

declare(strict_types=1);

require __DIR__.'/_db_cli.php';

try {
    $db = messDbConfig();
    $file = $argv[1] ?? '';
    $confirmation = $argv[2] ?? '';

    if (! is_file($file) || ! str_ends_with(strtolower($file), '.sql.gz')) {
        throw new RuntimeException('Usage: php scripts/restore-db.php PATH_TO_FILE.sql.gz --confirm-empty-db=DB_NAME');
    }
    if ($confirmation !== '--confirm-empty-db='.$db['name']) {
        throw new RuntimeException('Explicit confirmation missing. Supply --confirm-empty-db='.$db['name']);
    }

    // This command never drops existing tables or overwrites populated financial data.
    $dsn = 'mysql:host='.$db['host'].';port='.$db['port'].';dbname='.$db['name'].';charset=utf8mb4';
    $pdo = new PDO($dsn, $db['user'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $count = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')
        ->fetchColumn();
    if ($count !== 0) {
        throw new RuntimeException(
            'REFUSED: target database has '.$count.' tables/views. Use a NEW EMPTY database for restore. '
            .'No existing tables or financial records were changed.'
        );
    }

    $credentialFile = messClientFile($db);
    $gzip = gzopen($file, 'rb');
    if ($gzip === false) {
        @unlink($credentialFile);
        throw new RuntimeException('Cannot read backup .sql.gz file.');
    }

    try {
        messRunProcess([
            messEnv('MYSQL_BIN', 'mysql'),
            '--defaults-extra-file='.$credentialFile,
            '--default-character-set=utf8mb4',
            '--database='.$db['name'],
        ], null, static function ($input) use ($gzip): void {
            while (! gzeof($gzip)) {
                $buffer = gzread($gzip, 65536);
                if ($buffer === false) throw new RuntimeException('Corrupt compressed backup.');
                $length = strlen($buffer);
                for ($offset = 0; $offset < $length;) {
                    $sent = fwrite($input, substr($buffer, $offset));
                    if ($sent === false || $sent === 0) throw new RuntimeException('MySQL import stopped unexpectedly.');
                    $offset += $sent;
                }
            }
        });
    } finally {
        gzclose($gzip);
        @unlink($credentialFile);
    }

    echo "Restore completed into empty database {$db['name']}.\n";
    echo "No schema migrations were used.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'RESTORE FAILED: '.$e->getMessage()."\n");
    fwrite(STDERR, "If a partial import occurred, use a NEW EMPTY database before retrying.\n");
    exit(1);
}
