<?php
declare(strict_types=1);

function maxone_load_env_file(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    if (!is_readable($path) || filesize($path) > 65536) {
        throw new RuntimeException('File .env tidak dapat dibaca atau melebihi batas ukuran 64 KB.');
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        throw new RuntimeException('File .env tidak dapat dibaca.');
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }

        $separator = strpos($line, '=');
        if ($separator === false) {
            throw new RuntimeException('Format file .env tidak valid.');
        }
        $name = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));
        if (!preg_match('/^[A-Z_][A-Z0-9_]*$/D', $name)) {
            throw new RuntimeException('Nama variabel pada file .env tidak valid.');
        }
        if (strlen($value) >= 2 && (
            ($value[0] === '"' && substr($value, -1) === '"')
            || ($value[0] === "'" && substr($value, -1) === "'")
        )) {
            $value = substr($value, 1, -1);
        }
        if ($value !== '' && preg_match('/^DOKU_(?:SANDBOX_|LIVE_)?SECRET_KEY$/D', $name)) {
            throw new RuntimeException('DOKU Secret Key harus disediakan melalui environment proses, bukan file .env.');
        }
        if (getenv($name) === false) {
            if (!putenv($name . '=' . $value)) {
                throw new RuntimeException('Variabel .env tidak dapat dimuat.');
            }
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}
