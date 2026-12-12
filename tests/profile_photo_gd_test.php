<?php
declare(strict_types=1);

$helperPath = realpath(__DIR__ . '/../includes/helpers.php');
if ($helperPath === false) {
    throw new RuntimeException('Could not locate the photo helper functions.');
}

$code = 'require ' . var_export($helperPath, true) . ';'
    . 'echo save_user_photo(1, ["error" => UPLOAD_ERR_OK, "size" => 1, "tmp_name" => ""]);';
$process = proc_open(
    [PHP_BINARY, '-n', '-r', $code],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    dirname(__DIR__)
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not start PHP without extensions for the missing-GD test.');
}

fclose($pipes[0]);
$output = stream_get_contents($pipes[1]);
$errorOutput = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
$expected = 'Image uploads are unavailable because the GD extension is not enabled. Contact the administrator.';
if ($exitCode !== 0 || trim((string) $output) !== $expected) {
    throw new RuntimeException('A runtime without GD did not return the expected photo-upload error. ' . (string) $errorOutput);
}

$dockerfile = file_get_contents(__DIR__ . '/../Dockerfile');
if ($dockerfile === false || !str_contains($dockerfile, 'docker-php-ext-install pdo pdo_mysql gd')) {
    throw new RuntimeException('The Docker image does not install the GD extension.');
}

echo "Profile photo GD tests passed.\n";