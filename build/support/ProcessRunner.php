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

namespace Transport\Build\Support;

use function fclose;
use function is_resource;
use function proc_close;
use function proc_open;
use function stream_get_contents;

/**
 * Runs child processes while keeping stdout and stderr available to callers.
 */
final class ProcessRunner
{
	public function run(string $command, ?string $workingDirectory = null) : ProcessResult
	{
		$descriptors = [
			1 => ['pipe', 'w'],
			2 => ['pipe', 'w'],
		];
		$pipes = [];
		$process = proc_open($command, $descriptors, $pipes, $workingDirectory);

		if (!is_resource($process)) {
			return new ProcessResult(1, '', 'Unable to start process.');
		}

		$stdout = stream_get_contents($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);

		return new ProcessResult(
			proc_close($process),
			(string) $stdout,
			(string) $stderr
		);
	}
}
