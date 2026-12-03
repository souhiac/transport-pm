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
use function preg_replace;
use function strrpos;
use function substr;
use function substr_count;
use const T_CATCH;
use const T_DECLARE;
use const T_DO;
use const T_ELSE;
use const T_ELSEIF;
use const T_FINALLY;
use const T_FOR;
use const T_FOREACH;
use const T_IF;
use const T_SWITCH;
use const T_TRY;
use const T_WHILE;
use const T_WHITESPACE;

final class BlankLineAfterControlStructureFixer extends AbstractFixer implements WhitespacesAwareFixerInterface
{
	private const CONTROL_STRUCTURE_TOKENS = [
		T_CATCH,
		T_DECLARE,
		T_DO,
		T_ELSE,
		T_ELSEIF,
		T_FINALLY,
		T_FOR,
		T_FOREACH,
		T_IF,
		T_SWITCH,
		T_TRY,
		T_WHILE,
	];

	public function getName() : string
	{
		return 'Iridia/blank_line_after_control_structure';
	}

	public function getDefinition() : FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Control structure blocks must be followed by an empty line when the next statement is not part of the same structure.',
			[],
		);
	}

	public function getPriority() : int
	{
		return -20;
	}

	public function isCandidate(Tokens $tokens) : bool
	{
		return $tokens->isAnyTokenKindsFound(self::CONTROL_STRUCTURE_TOKENS);
	}

	protected function applyFix(SplFileInfo $file, Tokens $tokens) : void
	{
		for ($index = $tokens->count() - 1; $index > 0; --$index) {
			if (!$tokens[$index]->equals('}')) {
				continue;
			}

			$openBrace = $tokens->findBlockStart(Tokens::BLOCK_TYPE_BRACE, $index);
			$previous = $tokens->getPrevMeaningfulToken($openBrace);
			if ($previous === null || !$this->isControlStructure($tokens, $previous)) {
				continue;
			}

			$next = $tokens->getNextMeaningfulToken($index);
			if ($next === null || $tokens[$next]->equalsAny(['}', ';'])) {
				continue;
			}
			if ($tokens[$next]->isGivenKind([
				T_ELSE,
				T_ELSEIF,
				T_CATCH,
				T_FINALLY,
				T_WHILE,
			])) {
				continue;
			}

			if ($tokens[$next]->isGivenKind(T_IF)) {
				$nextIfBlock = $this->getIfBlock($tokens, $next);
				if ($nextIfBlock !== null && $this->isCompactIfBlock($tokens, $openBrace, $index) && $this->isCompactIfBlock($tokens, $nextIfBlock[0], $nextIfBlock[1])) {
					$this->removeBlankLine($tokens, $index + 1);
					continue;
				}
			}

			$this->insertBlankLine($tokens, $index + 1);
		}
	}

	private function isControlStructure(Tokens $tokens, int $previous) : bool
	{
		if ($tokens[$previous]->isGivenKind(self::CONTROL_STRUCTURE_TOKENS)) {
			return true;
		}
		if (!$tokens[$previous]->equals(')')) {
			return false;
		}

		$parenthesisStart = $tokens->findBlockStart(Tokens::BLOCK_TYPE_PARENTHESIS, $previous);
		$controlStructure = $tokens->getPrevMeaningfulToken($parenthesisStart);

		return $controlStructure !== null && $tokens[$controlStructure]->isGivenKind(self::CONTROL_STRUCTURE_TOKENS);
	}

	private function insertBlankLine(Tokens $tokens, int $index) : void
	{
		$lineEnding = $this->whitespacesConfig->getLineEnding();
		if ($tokens[$index]->isWhitespace()) {
			$content = $tokens[$index]->getContent();
			if (substr_count($content, "\n") < 2) {
				$tokens[$index] = new Token([
					T_WHITESPACE,
					$lineEnding . $content,
				]);
			}

			return;
		}

		$indent = '';
		$indentToken = $index - 2;
		if ($indentToken >= 0 && $tokens[$indentToken]->isWhitespace()) {
			$content = $tokens[$indentToken]->getContent();
			$lastLineEnding = strrpos($content, "\n");
			$indent = $lastLineEnding === false ? $content : substr($content, $lastLineEnding + 1);
		}

		$tokens->insertAt($index, new Token([T_WHITESPACE, $lineEnding . $lineEnding . $indent]));
	}

	/**
	 * @return array{0: int, 1: int}|null
	 */
	private function getIfBlock(Tokens $tokens, int $ifIndex) : ?array
	{
		$openParenthesis = $tokens->getNextTokenOfKind($ifIndex, ['(']);
		if ($openParenthesis === null) {
			return null;
		}

		$closeParenthesis = $tokens->findBlockEnd(Tokens::BLOCK_TYPE_PARENTHESIS, $openParenthesis);
		$openBrace = $tokens->getNextMeaningfulToken($closeParenthesis);
		if ($openBrace === null || !$tokens[$openBrace]->equals('{')) {
			return null;
		}

		return [$openBrace, $tokens->findBlockEnd(Tokens::BLOCK_TYPE_BRACE, $openBrace)];
	}

	private function isCompactIfBlock(Tokens $tokens, int $openBrace, int $closeBrace) : bool
	{
		$statementCount = 0;
		for ($index = $openBrace + 1; $index < $closeBrace; ++$index) {
			if ($tokens[$index]->isGivenKind(self::CONTROL_STRUCTURE_TOKENS) || $tokens[$index]->equalsAny(['{', '}'])) {
				return false;
			}
			if ($tokens[$index]->equals(';')) {
				++$statementCount;
			}
		}

		return $statementCount === 1;
	}

	private function removeBlankLine(Tokens $tokens, int $index) : void
	{
		if (!$tokens[$index]->isWhitespace()) {
			return;
		}

		$content = $tokens[$index]->getContent();
		if (substr_count($content, "\n") < 2) {
			return;
		}

		$lineEnding = $this->whitespacesConfig->getLineEnding();
		$normalized = preg_replace('/(?:\r\n|\r|\n){2,}/', $lineEnding, $content);
		$tokens[$index] = new Token([T_WHITESPACE, $normalized ?? $content]);
	}
}
