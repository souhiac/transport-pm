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

use function file_put_contents;
use function sprintf;
use function var_export;

final class PhpCsFixerConfig
{
	/**
	 * @param list<string> $paths
	 */
	public function write(array $paths, string $configPath) : void
	{
		$customFixerPaths = [
			__DIR__ . '/BlankLineAfterControlStructureFixer.php',
			__DIR__ . '/ExplicitForeachKeyFixer.php',
			__DIR__ . '/MultilineArrayFixer.php',
			__DIR__ . '/MultilineFunctionParametersFixer.php',
		];
		$customFixerRequires = sprintf(
			"require_once %s;\nrequire_once %s;\nrequire_once %s;\nrequire_once %s;",
			var_export($customFixerPaths[0], true),
			var_export($customFixerPaths[1], true),
			var_export($customFixerPaths[2], true),
			var_export($customFixerPaths[3], true),
		);
		$config = sprintf(
			"<?php\n%s\n\$finder = PhpCsFixer\\Finder::create()\n\t->in(%s)\n\t->exclude('lib')\n\t->notPath('#^lang(?:/|$)#');\n\nreturn (new PhpCsFixer\\Config())\n\t->setRiskyAllowed(true)\n\t->registerCustomFixers([\n\t\tnew \\Iridia\\Build\\Fixer\\BlankLineAfterControlStructureFixer(),\n\t\tnew \\Iridia\\Build\\Fixer\\ExplicitForeachKeyFixer(),\n\t\tnew \\Iridia\\Build\\Fixer\\MultilineArrayFixer(),\n\t\tnew \\Iridia\\Build\\Fixer\\MultilineFunctionParametersFixer(),\n\t])\n\t->setRules(%s)\n\t->setFinder(\$finder)\n\t->setIndent(\"\\t\")\n\t->setLineEnding(\"\\n\");\n",
			$customFixerRequires,
			var_export($paths, true),
			var_export(PhpCsFixerRules::all(), true)
		);

		if (file_put_contents($configPath, $config) === false) {
			throw new \RuntimeException('Unable to create the PHP-CS-Fixer configuration.');
		}
	}
}
