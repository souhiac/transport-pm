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
use PhpCsFixer\Fixer\WhitespacesAwareFixerInterface;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use function array_key_last;
use function in_array;
use function str_contains;
use function strrpos;
use function strlen;
use function substr;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DNUMBER;
use const T_LNUMBER;
use const T_STRING;
use const T_VARIABLE;

final class MultilineArrayFixer extends AbstractFixer implements WhitespacesAwareFixerInterface
{
	private const MAX_LINE_LENGTH = 120;

	public function getName() : string
	{
		return 'Iridia/multiline_array';
	}

	public function getDefinition() : FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Array expressions are kept on one line when they fit and split when they are too long.',
			[],
		);
	}

	public function getPriority() : int
	{
		return 20;
	}

	public function isCandidate(Tokens $tokens) : bool
	{
		for ($index = 0; $index < $tokens->count(); ++$index) {
			if ($tokens[$index]->getContent() === '[') {
				return true;
			}
		}

		return false;
	}

	protected function applyFix(SplFileInfo $file, Tokens $tokens) : void
	{
		for ($index = $tokens->count() - 1; $index >= 0; --$index) {
			if ($tokens[$index]->getContent() !== '[' || !$this->isArrayExpression($tokens, $index)) {
				continue;
			}

			$closeBracket = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_ARRAY_BRACKET, $index);
			if ($closeBracket === null) {
				continue;
			}

			if ($this->hasLineBreak($tokens, $index, $closeBracket)) {
				if ($this->canCollapse($tokens, $index, $closeBracket)) {
					$this->collapse($tokens, $index, $closeBracket);
				}

				continue;
			}

			if (!$this->isLong($tokens, $index, $closeBracket)) {
				continue;
			}

			$firstItem = $tokens->getNextMeaningfulToken($index);
			if ($firstItem === null || $firstItem === $closeBracket) {
				continue;
			}

			$lineEnding = $this->whitespacesConfig->getLineEnding();
			$indent = $this->getLineIndent($tokens, $index);
			$itemIndent = $indent . $this->whitespacesConfig->getIndent();
			$commas = $this->getTopLevelCommas($tokens, $index, $closeBracket);

			foreach (array_reverse($commas) as $commaIndex) {
				$this->setWhitespaceAfter($tokens, $commaIndex, $lineEnding . $itemIndent);
			}

			$this->setWhitespaceAfter($tokens, $index, $lineEnding . $itemIndent);
			$closeBracket = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_ARRAY_BRACKET, $index);
			$previousMeaningful = $tokens->getPrevMeaningfulToken($closeBracket);
			if ($previousMeaningful !== null && !$tokens[$previousMeaningful]->equals(',')) {
				$tokens->insertAt($previousMeaningful + 1, new Token(','));
				++$closeBracket;
			}

			$this->setWhitespaceBefore($tokens, $closeBracket, $lineEnding . $indent);
		}
	}

	private function isArrayExpression(Tokens $tokens, int $index) : bool
	{
		$previous = $tokens->getPrevMeaningfulToken($index);
		if ($previous === null) {
			return true;
		}

		return !$tokens[$previous]->isGivenKind([
			T_CONSTANT_ENCAPSED_STRING,
			T_DNUMBER,
			T_LNUMBER,
			T_STRING,
			T_VARIABLE,
		]) && !in_array($tokens[$previous]->getContent(), [')', ']', '}'], true);
	}

	private function hasLineBreak(Tokens $tokens, int $start, int $end) : bool
	{
		for ($index = $start; $index <= $end; ++$index) {
			if ($tokens[$index]->isWhitespace() && str_contains($tokens[$index]->getContent(), "\n")) {
				return true;
			}
		}

		return false;
	}

	private function isLong(Tokens $tokens, int $start, int $end) : bool
	{
		$length = 0;
		for ($index = $start; $index <= $end; ++$index) {
			$length += strlen($tokens[$index]->getContent());
		}

		return $length > self::MAX_LINE_LENGTH;
	}

	private function canCollapse(Tokens $tokens, int $start, int $end) : bool
	{
		$commas = $this->getTopLevelCommas($tokens, $start, $end);
		$trailingComma = $this->getTrailingComma($tokens, $commas, $end);
		$length = 0;

		for ($index = $start; $index <= $end; ++$index) {
			if ($tokens[$index]->isComment()) {
				return false;
			}

			if ($tokens[$index]->isWhitespace()) {
				if (!str_contains($tokens[$index]->getContent(), "\n")) {
					$length += strlen($tokens[$index]->getContent());
					continue;
				}

				$previous = $tokens->getPrevMeaningfulToken($index);
				$next = $tokens->getNextMeaningfulToken($index);
				if ($previous === $start || $next === $end) {
					continue;
				}
				if ($previous === null || !$tokens[$previous]->equals(',')) {
					return false;
				}

				$length++;
				continue;
			}

			if ($index === $trailingComma) {
				continue;
			}

			$length += strlen($tokens[$index]->getContent());
		}

		return $length <= self::MAX_LINE_LENGTH;
	}

	private function collapse(Tokens $tokens, int $start, int $end) : void
	{
		$commas = $this->getTopLevelCommas($tokens, $start, $end);
		$trailingComma = $this->getTrailingComma($tokens, $commas, $end);

		if ($trailingComma !== null) {
			$tokens->clearAt($trailingComma);
		}

		$this->setWhitespaceAfter($tokens, $start, '');
		foreach ($commas as $commaIndex) {
			if ($commaIndex === $trailingComma) {
				continue;
			}

			$this->setWhitespaceAfter($tokens, $commaIndex, ' ');
		}
		$this->setWhitespaceBefore($tokens, $end, '');
	}

	/**
	 * @param list<int> $commas
	 */
	private function getTrailingComma(Tokens $tokens, array $commas, int $end) : ?int
	{
		if ($commas === []) {
			return null;
		}

		$lastComma = $commas[array_key_last($commas)];
		return $tokens->getNextMeaningfulToken($lastComma) === $end ? $lastComma : null;
	}

	private function getLineIndent(Tokens $tokens, int $index) : string
	{
		for (--$index; $index >= 0; --$index) {
			if (!$tokens[$index]->isWhitespace()) {
				continue;
			}

			$content = $tokens[$index]->getContent();
			$lineStart = strrpos($content, "\n");
			if ($lineStart !== false) {
				return substr($content, $lineStart + 1);
			}
		}

		return '';
	}

	private function setWhitespaceAfter(Tokens $tokens, int $index, string $whitespace) : void
	{
		$tokens->ensureWhitespaceAtIndex($index + 1, 0, $whitespace);
	}

	private function setWhitespaceBefore(Tokens $tokens, int $index, string $whitespace) : void
	{
		$previous = $index - 1;
		if ($tokens[$previous]->isWhitespace()) {
			$tokens->ensureWhitespaceAtIndex($previous, 0, $whitespace);
			return;
		}

		$tokens->ensureWhitespaceAtIndex($index, 0, $whitespace);
	}

	/**
	 * @return list<int>
	 */
	private function getTopLevelCommas(Tokens $tokens, int $openBracket, int $closeBracket) : array
	{
		$commas = [];
		$depth = 0;
		for ($index = $openBracket + 1; $index < $closeBracket; ++$index) {
			if (in_array($tokens[$index]->getContent(), ['(', '[', '{'], true)) {
				++$depth;
				continue;
			}
			if (in_array($tokens[$index]->getContent(), [')', ']', '}'], true)) {
				--$depth;
				continue;
			}
			if ($depth === 0 && $tokens[$index]->equals(',')) {
				$commas[] = $index;
			}
		}

		return $commas;
	}
}
