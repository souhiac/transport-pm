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

final class PhpCsFixerRules
{
	/**
	 * @return array<string, mixed>
	 */
	public static function all() : array
	{
		return [
			'align_multiline_comment' => [
				'comment_type' => 'phpdocs_only',
			],
			'array_indentation' => true,
			'array_syntax' => [
				'syntax' => 'short',
			],
			'binary_operator_spaces' => [
				'default' => 'single_space',
			],
			'Iridia/blank_line_after_control_structure' => true,
			'Iridia/explicit_foreach_key' => true,
			'Iridia/multiline_array' => true,
			'Iridia/multiline_function_parameters' => true,
			'blank_line_after_namespace' => true,
			'blank_line_after_opening_tag' => true,
			'blank_line_before_statement' => [
				'statements' => ['declare'],
			],
			'cast_spaces' => [
				'space' => 'single',
			],
			'concat_space' => [
				'spacing' => 'one',
			],
			'braces' => [
				'position_after_functions_and_oop_constructs' => 'next',
				'position_after_control_structures' => 'same',
			],
			'declare_strict_types' => false,
			'elseif' => true,
			'fully_qualified_strict_types' => true,
			'global_namespace_import' => [
				'import_constants' => true,
				'import_functions' => true,
				'import_classes' => null,
			],
			'header_comment' => [
				'comment_type' => 'comment',
				'header' => self::header(),
				'location' => 'after_open',
			],
			'indentation_type' => true,
			'logical_operators' => true,
			'native_constant_invocation' => [
				'scope' => 'namespaced',
			],
			'native_function_invocation' => [
				'scope' => 'namespaced',
				'include' => ['@all'],
			],
			'new_with_braces' => [
				'named_class' => true,
				'anonymous_class' => false,
			],
			'no_closing_tag' => true,
			'no_empty_phpdoc' => true,
			'no_extra_blank_lines' => true,
			'no_trailing_whitespace' => true,
			'no_trailing_whitespace_in_comment' => true,
			'no_whitespace_in_blank_line' => true,
			'no_unused_imports' => true,
			'ordered_imports' => [
				'imports_order' => ['class', 'function', 'const'],
				'sort_algorithm' => 'alpha',
			],
			'phpdoc_align' => [
				'align' => 'vertical',
				'tags' => ['param', 'property', 'property-read', 'property-write', 'return', 'throws', 'var'],
			],
			'phpdoc_line_span' => [
				'property' => 'single',
				'method' => null,
				'const' => null,
			],
			'phpdoc_trim' => true,
			'phpdoc_trim_consecutive_blank_line_separation' => true,
			'return_type_declaration' => [
				'space_before' => 'one',
			],
			'single_blank_line_at_eof' => true,
			'single_import_per_statement' => true,
			'strict_param' => true,
			'unary_operator_spaces' => true,
		];
	}

	private static function header() : string
	{
		return <<<'HEADER'
This file is part of the Transport package.

(C) Transport Project

@author Zwuiix <https://github.com/Zwuiix-cmd>

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.

This project is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
HEADER;
	}
}
