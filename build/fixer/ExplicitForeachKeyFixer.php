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

use PhpCsFixer\AbstractFixer;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use const T_AS;
use const T_DOUBLE_ARROW;
use const T_FOREACH;
use const T_VARIABLE;
use const T_WHITESPACE;

final class ExplicitForeachKeyFixer extends AbstractFixer
{
	public function getName() : string
	{
		return 'Iridia/explicit_foreach_key';
	}

	public function getDefinition() : FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Foreach loops must explicitly declare both a key and a value.',
			[],
		);
	}

	public function getPriority() : int
	{
		return 30;
	}

	public function isCandidate(Tokens $tokens) : bool
	{
		return $tokens->isAnyTokenKindsFound([T_FOREACH]);
	}

	protected function applyFix(SplFileInfo $file, Tokens $tokens) : void
	{
		for ($index = $tokens->count() - 1; $index >= 0; --$index) {
			if (!$tokens[$index]->isGivenKind(T_FOREACH)) {
				continue;
			}

			$openParenthesis = $tokens->getNextTokenOfKind($index, ['(']);
			if ($openParenthesis === null) {
				continue;
			}

			$closeParenthesis = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $openParenthesis);
			$asIndex = null;
			$depth = 0;
			for ($cursor = $openParenthesis + 1; $cursor < $closeParenthesis; ++$cursor) {
				$token = $tokens[$cursor];
				if ($token->equalsAny(['(', '[', '{'])) {
					++$depth;
					continue;
				}
				if ($token->equalsAny([')', ']', '}'])) {
					--$depth;
					continue;
				}
				if ($depth === 0 && $token->isGivenKind(T_AS)) {
					$asIndex = $cursor;
					break;
				}
			}

			if ($asIndex === null) {
				continue;
			}

			$valueIndex = $tokens->getNextMeaningfulToken($asIndex);
			if ($valueIndex === null || $valueIndex >= $closeParenthesis) {
				continue;
			}

			$hasExplicitKey = false;
			$depth = 0;
			for ($cursor = $valueIndex; $cursor < $closeParenthesis; ++$cursor) {
				$token = $tokens[$cursor];
				if ($token->equalsAny(['(', '[', '{'])) {
					++$depth;
					continue;
				}
				if ($token->equalsAny([')', ']', '}'])) {
					--$depth;
					continue;
				}
				if ($depth === 0 && $token->isGivenKind(T_DOUBLE_ARROW)) {
					$hasExplicitKey = true;
					break;
				}
			}

			if ($hasExplicitKey) {
				continue;
			}

			$tokens->insertAt($valueIndex, [
				new Token([T_VARIABLE, '$_']),
				new Token([T_WHITESPACE, ' ']),
				new Token([T_DOUBLE_ARROW, '=>']),
				new Token([T_WHITESPACE, ' ']),
			]);
		}
	}
}
