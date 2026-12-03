<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
$outputPath = $projectRoot . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'Transport.phar';

if ((int) ini_get('phar.readonly') !== 0) {
    fwrite(STDERR, "phar.readonly must be disabled; run PHP with -d phar.readonly=0.\n");
    exit(1);
}

if (file_exists($outputPath) && !unlink($outputPath)) {
    throw new RuntimeException('Unable to replace ' . $outputPath);
}

$phar = new Phar($outputPath, 0, 'Transport.phar');
$phar->startBuffering();
$phar->setSignatureAlgorithm(Phar::SHA256);
$phar->setStub($phar->createDefaultStub('plugin.yml'));

$phar->addFile($projectRoot . DIRECTORY_SEPARATOR . 'plugin.yml', 'plugin.yml');
$phar->addFile($projectRoot . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'config.yml', 'resources/config.yml');

$sourceRoot = $projectRoot . DIRECTORY_SEPARATOR . 'src';
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile()) {
        continue;
    }

    $relativePath = substr($file->getPathname(), strlen($projectRoot) + 1);
    $phar->addFile($file->getPathname(), str_replace(DIRECTORY_SEPARATOR, '/', $relativePath));
}

$phar->stopBuffering();

fwrite(STDOUT, "Created $outputPath\n");
