<?php
/**
 * Lint de todos los archivos PHP del proyecto (excluye vendor/).
 * Uso: php scripts/lint.php
 * Sale con código 1 si algún archivo tiene errores de sintaxis.
 */

$root = dirname(__DIR__);
$skipDirs = ['vendor', 'node_modules', '.git'];

$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        function (SplFileInfo $file) use ($skipDirs) {
            return !($file->isDir() && in_array($file->getFilename(), $skipDirs, true));
        }
    )
);

$checked = 0;
$failed = [];

foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $checked++;
    $path = $file->getPathname();
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $failed[] = $path . PHP_EOL . implode(PHP_EOL, $out);
    }
    $out = [];
}

echo "Archivos PHP revisados: {$checked}" . PHP_EOL;

if ($failed) {
    echo 'Errores de sintaxis en ' . count($failed) . ' archivo(s):' . PHP_EOL . PHP_EOL;
    echo implode(PHP_EOL . PHP_EOL, $failed) . PHP_EOL;
    exit(1);
}

echo 'Sin errores de sintaxis.' . PHP_EOL;
exit(0);
