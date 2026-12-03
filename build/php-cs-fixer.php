<?php

/*
 * This file is part of the Transport package.
 *
 * (C) Transport Project
 *
 * @author Zwuiix <https://github.com/Zwuiix-cmd>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * This project is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/fixer/BlankLineAfterControlStructureFixer.php';
require_once __DIR__ . '/fixer/MultilineFunctionParametersFixer.php';
require_once __DIR__ . '/fixer/PhpCsFixerRules.php';
require_once __DIR__ . '/fixer/PhpCsFixerConfig.php';
require_once __DIR__ . '/fixer/PhpCsFixerRunner.php';
require_once __DIR__ . '/fixer/PhpCsFixerReport.php';

use Transport\Build\Fixer\PhpCsFixerConfig;
use Transport\Build\Fixer\PhpCsFixerReport;
use Transport\Build\Fixer\PhpCsFixerRunner;
use Transport\Build\Support\CliArguments;
use Transport\Build\Support\Logger;
use Transport\Build\Support\PhpFileScanner;
use Transport\Build\Support\ProcessRunner;

$projectRoot = dirname(__DIR__);
chdir($projectRoot);

$options = CliArguments::paths(array_slice($argv, 1), ['src']);
$paths = $options['paths'];
$dryRun = $options['dryRun'];
$logger = Logger::auto();
$report = new PhpCsFixerReport($logger);
$scanner = new PhpFileScanner();
$configPath = $projectRoot . DIRECTORY_SEPARATOR . '.php-cs-fixer.qa.generated.php';

$report->header($paths, $dryRun);
$scannedFiles = $scanner->count($paths);
$logger->progress($dryRun ? '  » Inspecting codebase & license headers...' : '  » Formatting codebase & applying headers...');

try {
	(new PhpCsFixerConfig())->write($paths, $configPath);
	$result = (new PhpCsFixerRunner(new ProcessRunner(), $projectRoot))->run($configPath, $dryRun);
} finally {
	if (is_file($configPath)) {
		@unlink($configPath);
	}
}

$logger->clearProgress(60);
if ($result['stderr'] !== '' && $result['exitCode'] !== 0) {
	$logger->error($result['stderr']);
}

$report->changes($result['files']);
$report->summary($scannedFiles, count($result['files']), $result['time'], $dryRun);

$hasViolations = $result['files'] !== [];
$failed = ($dryRun && $hasViolations) || (!$dryRun && $result['exitCode'] !== 0);
exit($failed ? 1 : 0);
