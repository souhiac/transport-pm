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

use Transport\Build\Support\ProcessRunner;
use function escapeshellarg;
use function is_array;
use function is_file;
use function json_decode;
use function preg_replace;
use function strpos;
use function substr;
use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;

final class PhpCsFixerRunner
{
	public function __construct(
		private readonly ProcessRunner $processRunner,
		private readonly string        $projectRoot,
	) {
	}

	/**
	 * @return array{exitCode: int, files: array<int, mixed>, time: float, stderr: string}
	 */
	public function run(string $configPath, bool $dryRun) : array
	{
		$isWindows = DIRECTORY_SEPARATOR === '\\';
		$binary = $this->projectRoot . ($isWindows ? '\\vendor\\bin\\php-cs-fixer.bat' : '/vendor/bin/php-cs-fixer');
		if (!is_file($binary)) {
			return [
				'exitCode' => 1,
				'files' => [],
				'time' => 0.0,
				'stderr' => 'PHP-CS-Fixer executable not found: ' . $binary,
			];
		}

		$command = $isWindows
			? escapeshellarg($binary)
			: escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($binary);
		$command .= ' fix'
			. ' --config=' . escapeshellarg($configPath)
			. ' --allow-risky=yes'
			. ' --allow-unsupported-php-version=yes'
			. ' --using-cache=no'
			. ' --show-progress=none'
			. ' --format=json'
			. ' --diff'
			. ($dryRun ? ' --dry-run' : '');

		$result = $this->processRunner->run($command, $this->projectRoot);
		$stderr = preg_replace(
			'~You are running PHP CS Fixer on PHP .*?It is recommended to run PHP CS Fixer on PHP .*?\.\s*If you need help while solving warnings, ask at https://github\.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!\s*~s',
			'',
			$result->stderr
		) ?? $result->stderr;
		$jsonStart = strpos($result->stdout, '{');
		$data = $jsonStart === false ? null : json_decode(substr($result->stdout, $jsonStart), true);

		return [
			'exitCode' => $result->exitCode,
			'files' => is_array($data) && isset($data['files']) && is_array($data['files']) ? $data['files'] : [],
			'time' => is_array($data) ? (float) ($data['time']['total'] ?? 0.0) : 0.0,
			'stderr' => $stderr,
		];
	}
}
