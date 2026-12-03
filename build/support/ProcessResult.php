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

final class ProcessResult
{
	public function __construct(
		public readonly int    $exitCode,
		public readonly string $stdout,
		public readonly string $stderr,
	) {
	}

	public function succeeded() : bool
	{
		return $this->exitCode === 0;
	}
}
