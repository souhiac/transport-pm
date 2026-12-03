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

namespace Transport\Build\Fixer;

use Transport\Build\Support\ConsoleStyle;
use Transport\Build\Support\Logger;
use function count;
use function explode;
use function getcwd;
use function implode;
use function min;
use function number_format;
use function round;
use function rtrim;
use function str_pad;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use const STR_PAD_LEFT;

final class PhpCsFixerReport
{
	public function __construct(private readonly Logger $logger)
	{
	}

	/**
	 * @param list<string> $paths
	 */
	public function header(array $paths, bool $dryRun) : void
	{
		$mode = $dryRun ? ' TRANSPORT CODE QUALITY (CHECK) ' : ' TRANSPORT CODE QUALITY ';
		$this->logger->header($mode, implode(', ', $paths));
	}

	/**
	 * @param array<int, mixed> $files
	 */
	public function changes(array $files) : void
	{
		if ($files === []) {
			return;
		}

		$this->logger->info('  [CHANGES]', ConsoleStyle::Bold);
		$displayed = 0;
		foreach ($files as $fileData) {
			if ($displayed >= 50) {
				$this->logger->info('    ... and ' . (count($files) - 50) . ' more files', ConsoleStyle::Dim);
				break;
			}

			$additions = 0;
			$deletions = 0;
			foreach (explode("\n", (string) ($fileData['diff'] ?? '')) as $line) {
				if (str_starts_with($line, '---') || str_starts_with($line, '+++')) {
					continue;
				}

				$additions += str_starts_with($line, '+') ? 1 : 0;
				$deletions += str_starts_with($line, '-') ? 1 : 0;
			}

			$totalChanges = $additions + $deletions;
			$path = $this->relativePath((string) ($fileData['name'] ?? ''));
			if (strlen($path) > 45) {
				$path = '...' . substr($path, -42);
			}

			$path = str_pad($path, 46);
			$total = str_pad((string) $totalChanges, 4, ' ', STR_PAD_LEFT);
			$barMax = 10;
			$plus = $totalChanges > 0 ? min($barMax, (int) round(($additions / $totalChanges) * $barMax)) : 0;
			$minus = $totalChanges > 0 ? $barMax - $plus : 0;
			$bar = $this->logger->format(str_repeat('+', $plus), ConsoleStyle::Green)
				. $this->logger->format(str_repeat('-', $minus), ConsoleStyle::Red);
			$this->logger->line("    {$path} | {$total} {$bar}");
			++$displayed;
		}

		$this->logger->line();
	}

	public function summary(int $scannedFiles, int $fixCount, float $time, bool $dryRun) : void
	{
		$label = $dryRun ? 'Violations' : 'Updated';
		$this->logger->info('  [SUMMARY]', ConsoleStyle::Bold, ConsoleStyle::Cyan);
		$this->logger->line($this->logger->format('    Scanned   : ', ConsoleStyle::Dim) . $this->logger->format((string) $scannedFiles, ConsoleStyle::Cyan) . ' files');
		$this->logger->line($this->logger->format("    {$label} : ", ConsoleStyle::Dim) . $this->logger->format((string) $fixCount, $fixCount > 0 ? ConsoleStyle::Red : ConsoleStyle::Green));
		$this->logger->line($this->logger->format('    Time      : ', ConsoleStyle::Dim) . $this->logger->format(number_format($time, 2) . 's', ConsoleStyle::Cyan));

		if ($fixCount === 0) {
			$this->logger->success('  ✓ Code style and license headers are fully up to date.');
			$this->logger->line();
			return;
		}

		$this->logger->info('  ' . ($dryRun ? '✖ Style or license violations detected.' : '✓ Code formatting and license headers applied successfully.'), $dryRun ? ConsoleStyle::Red : ConsoleStyle::Green);
		$this->logger->line();
	}

	private function relativePath(string $path) : string
	{
		$cwd = rtrim(str_replace('\\', '/', getcwd() ?: ''), '/') . '/';
		$normalized = str_replace('\\', '/', $path);
		return str_starts_with($normalized, $cwd) ? substr($normalized, strlen($cwd)) : $normalized;
	}
}
