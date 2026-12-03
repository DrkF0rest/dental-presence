<?php

function getAttendanceToken(bool $regenerate = false): string
{
    $tokenFile = __DIR__ . '/attendance-token.yaml';
    $file = fopen($tokenFile, 'c+');

    if ($file === false) {
        throw new RuntimeException('Token absensi tidak dapat dibuka.');
    }

    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Token absensi tidak dapat dikunci.');
        }

        rewind($file);
        $contents = stream_get_contents($file);
        $previousToken = is_string($contents)
            && preg_match('/\Atoken:\s*([A-Za-z0-9+\/=]+)\s*\z/', trim($contents), $matches)
            ? $matches[1]
            : '';

        if ($previousToken === '' || $regenerate) {
            $token = $previousToken === ''
                ? base64_encode(random_bytes(32))
                : base64_encode(hash('sha256', $previousToken . random_bytes(32), true));
            $yaml = "token: {$token}\n";

            rewind($file);
            if (!ftruncate($file, 0) || fwrite($file, $yaml) !== strlen($yaml) || !fflush($file)) {
                throw new RuntimeException('Token absensi tidak dapat disimpan.');
            }

            return $token;
        }

        return $previousToken;
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}