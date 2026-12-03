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

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use function getcwd;
use function is_dir;
use function realpath;
use function rtrim;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;

/**
 * Shared PHP file traversal with the project's generated and vendored paths excluded.
 */
final class PhpFileScanner
{
	/**
	 * @param  list<string>          $paths
	 * @return iterable<SplFileInfo>
	 */
	public function files(array $paths, bool $excludeLibraries = true, bool $excludeGeneratedLanguage = true) : iterable
	{
		$generatedLanguagePath = $excludeGeneratedLanguage ? realpath('src/lang') : false;
		$generatedLanguagePath = $generatedLanguagePath === false
			? null
			: rtrim(str_replace('\\', '/', $generatedLanguagePath), '/');

		foreach ($paths as $path) {
			if (!is_dir($path)) {
				continue;
			}

			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
			);

			/** @var SplFileInfo $file */
			foreach ($iterator as $file) {
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}

				$realPath = $file->getRealPath();
				$normalizedPath = str_replace('\\', '/', $realPath === false ? $file->getPathname() : $realPath);
				if ($excludeLibraries && str_contains($normalizedPath, '/lib/')) {
					continue;
				}
				if ($generatedLanguagePath !== null && str_starts_with($normalizedPath, $generatedLanguagePath . '/')) {
					continue;
				}

				yield $file;
			}
		}
	}

	/**
	 * @param list<string> $paths
	 */
	public function count(array $paths, bool $excludeLibraries = true, bool $excludeGeneratedLanguage = true) : int
	{
		$count = 0;
		foreach ($this->files($paths, $excludeLibraries, $excludeGeneratedLanguage) as $_file) {
			++$count;
		}

		return $count;
	}

	public function relativePath(string $path) : string
	{
		$basePath = realpath(getcwd());
		$normalizedPath = str_replace('\\', '/', $path);
		if ($basePath === false) {
			return $normalizedPath;
		}

		$normalizedBasePath = rtrim(str_replace('\\', '/', $basePath), '/') . '/';
		return str_starts_with($normalizedPath, $normalizedBasePath)
			? substr($normalizedPath, strlen($normalizedBasePath))
			: $normalizedPath;
	}
}
