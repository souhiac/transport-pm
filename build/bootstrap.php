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

require_once __DIR__ . '/support/ConsoleStyle.php';
require_once __DIR__ . '/support/Logger.php';
require_once __DIR__ . '/support/CliArguments.php';
require_once __DIR__ . '/support/ProcessResult.php';
require_once __DIR__ . '/support/ProcessRunner.php';
require_once __DIR__ . '/support/PhpFileScanner.php';

use Transport\Build\Support\ConsoleStyle;
use Transport\Build\Support\Logger;

if (!function_exists('format_text')) {
	function format_text(string $message, ConsoleStyle ...$styles) : string
	{
		return Logger::shared()->format($message, ...$styles);
	}
}
