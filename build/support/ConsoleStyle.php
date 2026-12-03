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

/**
 * ANSI styles used by the Transport build tools.
 */
enum ConsoleStyle : string
{
	case Reset = "\033[0m";
	case Bold = "\033[1m";
	case Dim = "\033[2m";
	case Red = "\033[31m";
	case Green = "\033[32m";
	case Yellow = "\033[33m";
	case Blue = "\033[34m";
	case Magenta = "\033[35m";
	case Cyan = "\033[36m";
	case White = "\033[37m";
	case Gray = "\033[90m";
	case Underline = "\033[4m";
}
