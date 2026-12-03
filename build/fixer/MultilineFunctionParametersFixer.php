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
use function array_merge;
use function array_reverse;
use function max;
use function str_contains;
use function str_repeat;
use function strlen;
use function strrpos;
use function strtolower;
use function substr;
use const T_FUNCTION;
use const T_STRING;
use const T_VARIABLE;
use const T_WHITESPACE;

final class MultilineFunctionParametersFixer extends AbstractFixer implements WhitespacesAwareFixerInterface
{
	private const MAX_SIGNATURE_LENGTH = 120;

	public function getName() : string
	{
		return 'Iridia/multiline_function_parameters';
	}

	public function getDefinition() : FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Constructors and long function signatures must declare one parameter per line and align parameter variables.',
			[],
		);
	}

	public function getPriority() : int
	{
		return 40;
	}

	public function isCandidate(Tokens $tokens) : bool
	{
		return $tokens->isAnyTokenKindsFound([T_FUNCTION]);
	}

	protected function applyFix(SplFileInfo $file, Tokens $tokens) : void
	{
		for ($index = $tokens->count() - 1; $index >= 0; --$index) {
			if (!$tokens[$index]->isGivenKind(T_FUNCTION)) {
				continue;
			}

			$nameIndex = $tokens->getNextMeaningfulToken($index);
			if ($nameIndex === null) {
				continue;
			}
			if ($tokens[$nameIndex]->equals('&')) {
				$nameIndex = $tokens->getNextMeaningfulToken($nameIndex);
			}
			if ($nameIndex === null || !$tokens[$nameIndex]->isGivenKind(T_STRING)) {
				continue;
			}

			$isConstructor = strtolower($tokens[$nameIndex]->getContent()) === '__construct';

			$openParenthesis = $tokens->getNextTokenOfKind($nameIndex, ['(']);
			if ($openParenthesis === null) {
				continue;
			}

			$closeParenthesis = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $openParenthesis);
			$commas = $this->getTopLevelCommas($tokens, $openParenthesis, $closeParenthesis);
			$firstParameter = $tokens->getNextMeaningfulToken($openParenthesis);
			if ($firstParameter === null || $firstParameter === $closeParenthesis) {
				continue;
			}

			$hasLineBreak = $this->hasLineBreak($tokens, $openParenthesis, $closeParenthesis);
			$shouldBeMultiline = $isConstructor || (!$hasLineBreak && $this->isLongSignature($tokens, $index, $closeParenthesis));
			if (!$shouldBeMultiline && !$hasLineBreak) {
				continue;
			}

			if ($shouldBeMultiline && !$hasLineBreak) {
				$lineEnding = $this->whitespacesConfig->getLineEnding();
				$functionIndent = $this->getLineIndent($tokens, $index);
				$parameterIndent = $functionIndent . $this->whitespacesConfig->getIndent();

				foreach (array_reverse($commas) as $commaIndex) {
					$this->setWhitespaceAfter($tokens, $commaIndex, $lineEnding . $parameterIndent);
				}

				$this->setWhitespaceAfter($tokens, $openParenthesis, $lineEnding . $parameterIndent);
				$closeParenthesis = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $openParenthesis);
				$previousMeaningful = $tokens->getPrevMeaningfulToken($closeParenthesis);
				if ($previousMeaningful !== null && !$tokens[$previousMeaningful]->equals(',')) {
					$tokens->insertAt($previousMeaningful + 1, new Token(','));
					++$closeParenthesis;
				}

				$this->setWhitespaceBefore($tokens, $closeParenthesis, $lineEnding . $functionIndent);
			}

			$closeParenthesis = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $openParenthesis);
			$this->alignParameters($tokens, $openParenthesis, $closeParenthesis);
		}
	}

	private function alignParameters(Tokens $tokens, int $openParenthesis, int $closeParenthesis) : void
	{
		$parameterAlignments = [];
		$parameterStart = $openParenthesis + 1;
		foreach (array_merge($this->getTopLevelCommas($tokens, $openParenthesis, $closeParenthesis), [$closeParenthesis]) as $parameterEnd) {
			$firstMeaningful = $tokens->getNextMeaningfulToken($parameterStart);
			if ($firstMeaningful !== null && $firstMeaningful < $parameterEnd) {
				$variableIndex = $this->findParameterVariable($tokens, $firstMeaningful, $parameterEnd);
				if ($variableIndex !== null) {
					$spacingIndex = $variableIndex - 1;
					$prefixEnd = $spacingIndex;
					if ($tokens[$spacingIndex]->isGivenKind(T_WHITESPACE)) {
						if (str_contains($tokens[$spacingIndex]->getContent(), "\n")) {
							$parameterStart = $parameterEnd + 1;
							continue;
						}

						--$prefixEnd;
					} else {
						$spacingIndex = null;
					}

					$prefixLength = 0;
					for ($index = $firstMeaningful; $index <= $prefixEnd; ++$index) {
						$prefixLength += strlen($tokens[$index]->getContent());
					}

					$parameterAlignments[] = [$variableIndex, $spacingIndex, $prefixLength];
				}
			}

			$parameterStart = $parameterEnd + 1;
		}

		$maximumPrefixLength = 0;
		foreach ($parameterAlignments as $alignment) {
			$maximumPrefixLength = max($maximumPrefixLength, $alignment[2]);
		}

		foreach ($parameterAlignments as [$variableIndex, $spacingIndex, $prefixLength]) {
			$spacing = str_repeat(' ', $maximumPrefixLength - $prefixLength + 1);
			if ($spacingIndex !== null) {
				$tokens[$spacingIndex] = new Token([T_WHITESPACE, $spacing]);
			} else {
				$tokens->insertAt($variableIndex, new Token([T_WHITESPACE, $spacing]));
			}
		}
	}

	private function findParameterVariable(Tokens $tokens, int $start, int $end) : ?int
	{
		for ($index = $start; $index < $end; ++$index) {
			if ($tokens[$index]->isGivenKind(T_VARIABLE)) {
				return $index;
			}
		}

		return null;
	}

	private function hasLineBreak(Tokens $tokens, int $start, int $end) : bool
	{
		for ($index = $start; $index <= $end; ++$index) {
			if ($tokens[$index]->isGivenKind(T_WHITESPACE) && str_contains($tokens[$index]->getContent(), "\n")) {
				return true;
			}
		}

		return false;
	}

	private function isLongSignature(Tokens $tokens, int $functionIndex, int $closeParenthesis) : bool
	{
		$lineStart = $functionIndex;
		for ($index = $functionIndex - 1; $index >= 0; --$index) {
			if (!$tokens[$index]->isGivenKind(T_WHITESPACE)) {
				continue;
			}

			if (str_contains($tokens[$index]->getContent(), "\n")) {
				$lineStart = $index + 1;
				break;
			}
		}

		$length = strlen($this->getLineIndent($tokens, $functionIndex));
		for ($index = $lineStart; $index < $tokens->count(); ++$index) {
			$content = $tokens[$index]->getContent();
			if ($index > $closeParenthesis && str_contains($content, "\n")) {
				break;
			}
			if ($index <= $closeParenthesis && str_contains($content, "\n")) {
				return false;
			}

			$length += strlen($content);
			if ($index >= $closeParenthesis && $tokens[$index]->equalsAny(['{', ';'])) {
				break;
			}
		}

		return $length > self::MAX_SIGNATURE_LENGTH;
	}

	/**
	 * @return list<int>
	 */
	private function getTopLevelCommas(Tokens $tokens, int $openParenthesis, int $closeParenthesis) : array
	{
		$commas = [];
		$depth = 0;
		for ($index = $openParenthesis + 1; $index < $closeParenthesis; ++$index) {
			if ($tokens[$index]->equalsAny(['(', '[', '{'])) {
				++$depth;
				continue;
			}

			if ($tokens[$index]->equalsAny([')', ']', '}'])) {
				--$depth;
				continue;
			}

			if ($depth === 0 && $tokens[$index]->equals(',')) {
				$commas[] = $index;
			}
		}

		return $commas;
	}

	private function setWhitespaceAfter(Tokens $tokens, int $index, string $content) : void
	{
		$next = $index + 1;
		if ($next < $tokens->count() && $tokens[$next]->isGivenKind(T_WHITESPACE)) {
			$tokens[$next] = new Token([T_WHITESPACE, $content]);
			return;
		}

		$tokens->insertAt($next, new Token([T_WHITESPACE, $content]));
	}

	private function setWhitespaceBefore(Tokens $tokens, int $index, string $content) : void
	{
		$previous = $index - 1;
		if ($previous >= 0 && $tokens[$previous]->isGivenKind(T_WHITESPACE)) {
			$tokens[$previous] = new Token([T_WHITESPACE, $content]);
			return;
		}

		$tokens->insertAt($index, new Token([T_WHITESPACE, $content]));
	}

	private function getLineIndent(Tokens $tokens, int $index) : string
	{
		for ($current = $index - 1; $current >= 0; --$current) {
			if (!$tokens[$current]->isGivenKind(T_WHITESPACE)) {
				continue;
			}

			$content = $tokens[$current]->getContent();
			$lineBreak = strrpos($content, "\n");
			if ($lineBreak !== false) {
				return substr($content, $lineBreak + 1);
			}
		}

		return '';
	}
}
