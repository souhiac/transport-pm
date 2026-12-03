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

require_once __DIR__ . '/../vendor/autoload.php';

require_once __DIR__ . '/bootstrap.php';

use Transport\Build\Support\CliArguments;
use Transport\Build\Support\ConsoleStyle as Style;
use Transport\Build\Support\PhpFileScanner;
use Transport\Build\Support\ProcessRunner;

/**
 * Scans PHP files for foreach loops missing an explicit key (e.g., foreach ($arr as $val)).
 *
 * @param  string[]                                                     $paths The directory paths to scan.
 * @return array<string, array<int, array{line: int, message: string}>>
 */
function scan_foreach_loops(array $paths) : array
{
	$violations = [];
	$scanner = new PhpFileScanner();

	foreach ($scanner->files($paths) as $file) {
		$filePath = $file->getPathname();
		$content = file_get_contents($filePath);
		if ($content === false) {
			continue;
		}

		$tokens = token_get_all($content);
		$numTokens = count($tokens);

		for ($i = 0; $i < $numTokens; $i++) {
			if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FOREACH) {
				continue;
			}

			$line = $tokens[$i][2];
			$parenDepth = 0;
			$asFound = false;
			$arrowFound = false;
			$inParens = false;

			for ($j = $i + 1; $j < $numTokens; $j++) {
				$t = $tokens[$j];
				if (is_string($t)) {
					if ($t === '(') {
						if (!$inParens) {
							$inParens = true;
							$parenDepth = 1;
						} else {
							$parenDepth++;
						}
					} elseif ($t === ')') {
						$parenDepth--;
						if ($parenDepth === 0) {
							break;
						}
					}
				} else {
					if ($parenDepth === 1) {
						if ($t[0] === T_AS) {
							$asFound = true;
						} elseif ($asFound && $t[0] === T_DOUBLE_ARROW) {
							$arrowFound = true;
						}
					}
				}
			}

			if ($asFound && !$arrowFound) {
				$violations[$filePath][] = [
					'line' => $line,
					'message' => 'Foreach loop must explicitly define both a key and a value (e.g., foreach ($array as $key => $value)).',
				];
			}
		}
	}

	return $violations;
}

/**
 * Executes the PHPStan binary and retrieves the JSON results.
 *
 * @param  string[]                $paths
 * @return array{0: int, 1: array}
 */
function execute_phpstan(array $paths) : array
{
	$isWin = DIRECTORY_SEPARATOR === '\\';
	$binPath = getcwd() . ($isWin ? '\\vendor\\bin\\phpstan.bat' : '/vendor/bin/phpstan');

	if (!file_exists($binPath)) {
		echo "\n" . format_text("[ERROR] PHPStan executable not found.\n", Style::Red, Style::Bold);
		echo format_text("        Run: composer require --dev phpstan/phpstan\n", Style::Dim);
		return [1, []];
	}

	$command = escapeshellarg($isWin ? $binPath : PHP_BINARY) . ($isWin ? '' : ' ' . escapeshellarg($binPath));
	$command .= ' analyse ' . implode(' ', array_map('escapeshellarg', $paths)) . ' --error-format=json';
	$result = (new ProcessRunner())->run($command, getcwd() ?: null);

	$data = json_decode($result->stdout, true);
	if (!is_array($data)) {
		return [$result->exitCode, []];
	}

	return [$result->exitCode, $data];
}

/**
 * Prints the CLI header.
 *
 * @param  string[] $paths
 * @param  bool     $dryRun
 * @return void
 */
function print_header(array $paths, bool $dryRun) : void
{
	echo "\n";
	$mode = $dryRun ? " TRANSPORT STATIC ANALYSIS (CHECK) " : " TRANSPORT STATIC ANALYSIS ";
	echo format_text($mode, Style::Bold, Style::Cyan);
	echo sprintf(" Target: %s\n\n", format_text(implode(', ', $paths), Style::Bold, Style::Cyan));
}

/**
 * Displays the grouped errors with a clean CLI interface.
 *
 * @param  array $phpstanData
 * @param  array $foreachViolations
 * @return void
 */
function print_analysis_results(array $phpstanData, array $foreachViolations) : void
{
	$hasErrors = !empty($phpstanData['files']) || !empty($foreachViolations);
	if (!$hasErrors) {
		return;
	}

	echo format_text("  [VIOLATIONS]", Style::Bold) . "\n";

	// 1. Display PHPStan violations
	if (!empty($phpstanData['files'])) {
		foreach ($phpstanData['files'] as $absolutePath => $fileData) {
			$path = get_relative_path($absolutePath);
			echo "    " . format_text($path, Style::Cyan, Style::Bold) . "\n";

			foreach ($fileData['messages'] as $error) {
				$line = $error['line'] ?? '?';
				$message = $error['message'] ?? 'Unknown error';
				$lineStr = str_pad("Line $line", 10, " ", STR_PAD_RIGHT);

				echo "      " . format_text($lineStr, Style::Dim) . " | " . format_text($message, Style::Yellow) . "\n";
			}

			echo "\n";
		}
	}

	// 2. Display custom Foreach without key violations
	if (!empty($foreachViolations)) {
		foreach ($foreachViolations as $absolutePath => $messages) {
			$path = get_relative_path($absolutePath);
			echo "    " . format_text($path, Style::Cyan, Style::Bold) . "\n";

			foreach ($messages as $error) {
				$lineStr = str_pad("Line {$error['line']}", 10, " ", STR_PAD_RIGHT);

				echo "      " . format_text($lineStr, Style::Dim) . " | " . format_text($error['message'], Style::Yellow) . "\n";
			}

			echo "\n";
		}
	}
}

/**
 * Prints the final execution summary.
 *
 * @param  int   $totalErrors
 * @param  float $executionTime
 * @param  bool  $dryRun
 * @return void
 */
function print_summary(int $totalErrors, float $executionTime, bool $dryRun) : void
{
	$totalTime = number_format($executionTime, 2);
	$label = $dryRun ? "Violations" : "Errors";

	echo format_text("  [SUMMARY]", Style::Bold, Style::Cyan) . "\n";
	echo format_text("    $label    : ", Style::Dim) . format_text((string) $totalErrors, $totalErrors > 0 ? Style::Red : Style::Green) . "\n";
	echo format_text("    Time      : ", Style::Dim) . format_text($totalTime . "s", Style::Cyan) . "\n";

	if ($totalErrors === 0) {
		echo "\n  " . format_text("✓ Codebase is fully strictly typed and valid.", Style::Green) . "\n\n";
	} else {
		$msg = $dryRun ? "✖ Static analysis check failed ($totalErrors error(s))." : "✖ $totalErrors violation(s) found.";
		echo "\n  " . format_text($msg, Style::Red) . "\n\n";
	}
}

/**
 * Transforms an absolute path into a path relative to the current working directory.
 *
 * @param  string $path
 * @return string
 */
function get_relative_path(string $path) : string
{
	return (new PhpFileScanner())->relativePath($path);
}

// Bootstrap execution
$options = CliArguments::paths(array_slice($argv, 1), ['src']);
$paths = $options['paths'];
$dryRun = $options['dryRun'];

print_header($paths, $dryRun);
$statusMsg = $dryRun ? "  » Inspecting code semantics (Dry-Run)..." : "  » Analyzing code semantics...";
echo format_text($statusMsg, Style::Dim) . "\r";

$startTime = microtime(true);

// Run PHPStan & Custom Foreach checks concurrently/sequentially
[$exitCode, $phpstanData] = execute_phpstan($paths);
$foreachViolations = scan_foreach_loops($paths);

$endTime = microtime(true);

echo str_repeat(" ", 60) . "\r";

$phpstanErrorsCount = $phpstanData['totals']['file_errors'] ?? 0;
$foreachErrorsCount = array_sum(array_map('count', $foreachViolations));
$totalErrors = $phpstanErrorsCount + $foreachErrorsCount;

print_analysis_results($phpstanData, $foreachViolations);
print_summary($totalErrors, $endTime - $startTime, $dryRun);

exit(($exitCode === 0 && $totalErrors === 0) ? 0 : 1);
