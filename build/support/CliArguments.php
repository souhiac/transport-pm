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

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function in_array;
use function str_starts_with;
use function substr;

/**
 * Common argument helpers for build tools.
 */
final class CliArguments
{
	/**
	 * @param  list<string>                             $arguments
	 * @param  list<string>                             $defaultPaths
	 * @return array{paths: list<string>, dryRun: bool}
	 */
	public static function paths(array $arguments, array $defaultPaths) : array
	{
		$paths = $defaultPaths;
		$dryRun = false;

		foreach ($arguments as $argument) {
			if ($argument === '--dry-run') {
				$dryRun = true;
				continue;
			}

			if (str_starts_with($argument, '--path=')) {
				$paths = array_values(array_filter(array_map('trim', explode(',', substr($argument, 7)))));
			}
		}

		return ['paths' => $paths, 'dryRun' => $dryRun];
	}

	public static function has(array $arguments, string $option) : bool
	{
		return in_array($option, $arguments, true);
	}
}
