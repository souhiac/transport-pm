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

use function fwrite;
use function getenv;
use function str_repeat;
use const PHP_EOL;
use const STDERR;

/**
 * Small, shared console logger for every build tool.
 */
final class Logger
{
	private static ?self $shared = null;

	public function __construct(private readonly bool $colors = true)
	{
	}

	public static function auto() : self
	{
		return new self(getenv('TRANSPORT_NO_COLOR') !== '1');
	}

	public static function shared() : self
	{
		return self::$shared ??= self::auto();
	}

	public function format(string $message, ConsoleStyle ...$styles) : string
	{
		if (!$this->colors || $styles === []) {
			return $message;
		}

		$prefix = '';
		foreach ($styles as $style) {
			$prefix .= $style->value;
		}

		return $prefix . $message . ConsoleStyle::Reset->value;
	}

	public function write(string $message) : void
	{
		echo $message;
	}

	public function line(string $message = '') : void
	{
		$this->write($message . PHP_EOL);
	}

	public function info(string $message, ConsoleStyle ...$styles) : void
	{
		$this->line($this->format($message, ...$styles));
	}

	public function step(string $message) : void
	{
		$this->info($message, ConsoleStyle::Yellow, ConsoleStyle::Bold);
	}

	public function detail(string $message) : void
	{
		$this->info($message, ConsoleStyle::Dim);
	}

	public function success(string $message) : void
	{
		$this->info($message, ConsoleStyle::Green);
	}

	public function warning(string $message) : void
	{
		$this->info($message, ConsoleStyle::Yellow);
	}

	public function value(string $message) : void
	{
		$this->info($message, ConsoleStyle::Cyan);
	}

	public function path(string $message) : void
	{
		$this->info($message, ConsoleStyle::Blue);
	}

	public function error(string $message) : void
	{
		fwrite(STDERR, $this->format($message, ConsoleStyle::Red, ConsoleStyle::Bold) . PHP_EOL);
	}

	public function header(string $title, ?string $target = null, bool $boldTarget = true) : void
	{
		$this->line();
		$this->write($this->format($title, ConsoleStyle::Bold, ConsoleStyle::Cyan));
		if ($target !== null) {
			$targetStyles = $boldTarget
				? [ConsoleStyle::Bold, ConsoleStyle::Cyan]
				: [ConsoleStyle::Cyan];
			$this->line(' Target: ' . $this->format($target, ...$targetStyles));
			$this->line();
			return;
		}

		$this->line();
		$this->line();
	}

	public function progress(string $message) : void
	{
		$this->write($this->format($message, ConsoleStyle::Dim) . "\r");
	}

	public function clearProgress(int $width = 80) : void
	{
		$this->write(str_repeat(' ', $width) . "\r");
	}
}
