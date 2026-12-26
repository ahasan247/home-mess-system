<?php

declare(strict_types=1);

use Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
$autoload = $root.'/vendor/autoload.php';

if (! is_file($autoload)) {
    fwrite(STDERR, "Composer dependencies are missing. Run composer install.\n");
    exit(1);
}
require_once $autoload;

Dotenv::createImmutable($root)->safeLoad();

/** Return a process environment override or .env setting. */
function messEnv(string $key, string $default = ''): string
{
    $environment = getenv($key);
    if ($environment !== false) {
        return $environment;
    }

    return (string) ($_ENV[$key] ?? $default);
}

function messDbConfig(): array
{
    if (messEnv('DB_CONNECTION', 'mysql') !== 'mysql') {
        throw new RuntimeException('This backup utility supports only the configured MySQL/MariaDB connection.');
    }

    $name = messEnv('DB_DATABASE');
    if (! preg_match('/\A[A-Za-z0-9_][A-Za-z0-9_-]{0,63}\z/D', $name)) {
        throw new RuntimeException('Invalid database name. Configure a real DB_DATABASE in .env.');
    }

    $host = messEnv('DB_HOST', '127.0.0.1');
    $port = messEnv('DB_PORT', '3306');
    $user = messEnv('DB_USERNAME');

    if ($host === '' || ! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535 || $user === '') {
        throw new RuntimeException('DB_HOST, DB_PORT and DB_USERNAME must be configured.');
    }

    return [
        'name' => $name, 'host' => $host, 'port' => (int) $port,
        'user' => $user, 'password' => messEnv('DB_PASSWORD'),
    ];
}

function messClientFile(array $db): string
{
    $path = tempnam(sys_get_temp_dir(), 'home_mess_mysql_');
    if ($path === false) {
        throw new RuntimeException('Cannot create a protected temporary MySQL client file.');
    }

    chmod($path, 0600);
    $escape = static function (string $value): string {
        if (strpbrk($value, "\r\n\0") !== false) {
            throw new RuntimeException('Newline and null bytes are not allowed in database credentials.');
        }

        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    };

    try {
        $contents = "[client]\n"
            .'host="'.$escape($db['host'])."\"\n"
            .'port='.$db['port']."\n"
            .'user="'.$escape($db['user'])."\"\n"
            .'password="'.$escape($db['password'])."\"\n"
            ."default-character-set=utf8mb4\n";

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write protected MySQL client file.');
        }
        chmod($path, 0600);
        return $path;
    } catch (Throwable $e) {
        @unlink($path);
        throw $e;
    }
}

function messRunProcess(array $command, ?callable $onRead, ?callable $onWrite): void
{
    if (! function_exists('proc_open')) {
        throw new RuntimeException('proc_open is disabled. Use the hosting panel backup/restore tool.');
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__));
    if (! is_resource($process)) {
        throw new RuntimeException('Unable to start the MySQL CLI utility.');
    }

    $error = null;
    $processClosed = false;
    try {
        if ($onWrite !== null) {
            $onWrite($pipes[0]);
        }
        fclose($pipes[0]);

        if ($onRead !== null) {
            $onRead($pipes[1]);
        } else {
            while (! feof($pipes[1])) {
                fread($pipes[1], 65536);
            }
        }
        fclose($pipes[1]);

        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $processClosed = true;
        if ($code !== 0) {
            throw new RuntimeException('MySQL utility failed (exit '.$code.'): '.trim((string) $error));
        }
    } catch (Throwable $e) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) fclose($pipe);
        }
        if (! $processClosed && is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
        throw $e;
    }
}
