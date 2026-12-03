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

use Transport\Build\Support\ConsoleStyle as Style;

echo "\n";
echo format_text(" TRANSPORT QA GATEWAY ", Style::Bold, Style::Cyan);
echo "\n\n";

if (!file_exists(__DIR__ . '/../vendor/autoload.php')) {
	echo format_text("  » Vendor directory not found. Resolving Composer dependencies...", Style::Dim) . "\n";
	passthru('composer update --no-interaction --prefer-dist --no-progress --ignore-platform-reqs', $composerExit);
	if ($composerExit !== 0) {
		echo format_text("  ✖ Failed to resolve composer dependencies.", Style::Red, Style::Bold) . "\n\n";
		exit(1);
	}

	echo format_text("  ✓ Dependencies resolved successfully.", Style::Green) . "\n\n";
}

$steps = [
	'Code Style (Fixer)' => 'php build/php-cs-fixer.php --dry-run',
	'Static Analysis' => 'php build/phpstan.php --dry-run',
];

$failed = false;

foreach ($steps as $title => $cmd) {
	echo format_text("  » Running $title...", Style::Dim) . "\r";

	passthru($cmd, $exitCode);

	echo str_repeat(" ", 50) . "\r";

	if ($exitCode !== 0) {
		echo format_text("  ✖ $title validation failed.", Style::Red, Style::Bold) . "\n\n";
		$failed = true;
		break;
	} else {
		echo format_text("  ✓ $title passed.", Style::Green) . "\n";
	}
}

echo "\n";

if ($failed) {
	echo format_text(" [ABORT] Commit rejected. Please fix the violations above before committing.", Style::Red, Style::Bold) . "\n\n";
	exit(1);
}

echo format_text(" [SUCCESS] All quality checks passed successfully according to your settings!", Style::Green, Style::Bold) . "\n\n";
exit(0);
