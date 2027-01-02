<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Delimiter\DelimiterSpacing;

use TwigCsFixer\Rules\Delimiter\DelimiterSpacingRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class DelimiterSpacingRuleTest extends AbstractRuleTestCase
{
    public function testConfiguration(): void
    {
        static::assertSame(
            [
                'before' => [],
                'after' => [],
                'skipIfNewLine' => true,
            ],
            (new DelimiterSpacingRule())->getConfiguration()
        );
        static::assertSame(
            [
                'before' => ['#}' => 2],
                'after' => ['{#' => 2],
                'skipIfNewLine' => false,
            ],
            (new DelimiterSpacingRule(
                ['#}' => 2],
                ['{#' => 2],
                false,
            ))->getConfiguration()
        );
    }

    public function testRule(): void
    {
        $this->checkRule(new DelimiterSpacingRule(), [
            'DelimiterSpacing.After:15:1' => 'Expecting 1 whitespace after "{%-"; found 0.',
            'DelimiterSpacing.Before:15:12' => 'Expecting 1 whitespace before "-%}"; found 2.',
            'DelimiterSpacing.After:15:15' => 'Expecting 1 whitespace after "{%-"; found 2.',
            'DelimiterSpacing.Before:15:25' => 'Expecting 1 whitespace before "-%}"; found 0.',
            'DelimiterSpacing.After:42:1' => 'Expecting 0 whitespace after "{#"; found 1.',
            'DelimiterSpacing.Before:42:4' => 'Expecting 0 whitespace before "#}"; found 1.',
            'DelimiterSpacing.After:44:1' => 'Expecting 0 whitespace after "{#-"; found 1.',
            'DelimiterSpacing.Before:44:5' => 'Expecting 0 whitespace before "-#}"; found 1.',
            'DelimiterSpacing.After:52:1' => 'Expecting 1 whitespace after "{##"; found 2.',
            'DelimiterSpacing.After:53:1' => 'Expecting 1 whitespace after "{##"; found 0.',
            'DelimiterSpacing.Before:54:8' => 'Expecting 1 whitespace before "#}"; found 0.',
        ]);
    }

    public function testRuleWithoutSkipIfNewLine(): void
    {
        $this->checkRule(new DelimiterSpacingRule(skipIfNewLine: false), [
            'DelimiterSpacing.After:9:1' => 'Expecting 1 whitespace after "{{"; found newline.',
            'DelimiterSpacing.Before:11:1' => 'Expecting 1 whitespace before "}}"; found newline.',
            'DelimiterSpacing.After:12:1' => 'Expecting 1 whitespace after "{#"; found newline.',
            'DelimiterSpacing.Before:14:1' => 'Expecting 1 whitespace before "#}"; found newline.',
            'DelimiterSpacing.After:15:1' => 'Expecting 1 whitespace after "{%-"; found 0.',
            'DelimiterSpacing.Before:15:12' => 'Expecting 1 whitespace before "-%}"; found 2.',
            'DelimiterSpacing.After:15:15' => 'Expecting 1 whitespace after "{%-"; found 2.',
            'DelimiterSpacing.Before:15:25' => 'Expecting 1 whitespace before "-%}"; found 0.',
            'DelimiterSpacing.After:20:5' => 'Expecting 1 whitespace after "{{"; found newline.',
            'DelimiterSpacing.Before:22:5' => 'Expecting 1 whitespace before "}}"; found newline.',
            'DelimiterSpacing.After:33:1' => 'Expecting 1 whitespace after "{%"; found newline.',
            'DelimiterSpacing.Before:39:2' => 'Expecting 1 whitespace before "%}"; found newline.',
            'DelimiterSpacing.After:42:1' => 'Expecting 0 whitespace after "{#"; found 1.',
            'DelimiterSpacing.Before:42:4' => 'Expecting 0 whitespace before "#}"; found 1.',
            'DelimiterSpacing.After:44:1' => 'Expecting 0 whitespace after "{#-"; found 1.',
            'DelimiterSpacing.Before:44:5' => 'Expecting 0 whitespace before "-#}"; found 1.',
            'DelimiterSpacing.After:52:1' => 'Expecting 1 whitespace after "{##"; found 2.',
            'DelimiterSpacing.After:53:1' => 'Expecting 1 whitespace after "{##"; found 0.',
            'DelimiterSpacing.Before:54:8' => 'Expecting 1 whitespace before "#}"; found 0.',
        ], fixedFilePath: __DIR__.'/DelimiterSpacingRuleTest.fixed2.twig');
    }

    public function testRuleWithZeroOverride(): void
    {
        $this->checkRule(
            new DelimiterSpacingRule(['}}' => 0, '#}' => 0, '-#}' => 0], ['{{' => 0, '{#' => 0, '{#-' => 0]),
            [
                'DelimiterSpacing.Before:1:9' => 'Expecting 0 whitespace before "}}"; found 1.',
                'DelimiterSpacing.Before:2:7' => 'Expecting 0 whitespace before "}}"; found 1.',
                'DelimiterSpacing.Before:3:9' => 'Expecting 0 whitespace before "#}"; found 1.',
                'DelimiterSpacing.After:4:1' => 'Expecting 0 whitespace after "{#"; found 1.',
                'DelimiterSpacing.After:6:1' => 'Expecting 0 whitespace after "{#-"; found 1.',
                'DelimiterSpacing.Before:6:5' => 'Expecting 0 whitespace before "-#}"; found 1.',
                'DelimiterSpacing.After:7:1' => 'Expecting 0 whitespace after "{{"; found 1.',
                'DelimiterSpacing.Before:7:6' => 'Expecting 0 whitespace before "}}"; found 1.',
            ],
            __DIR__.'/DelimiterSpacingRuleTest.zero.twig',
        );
    }

    public function testRuleWithOverride(): void
    {
        $this->checkRule(new DelimiterSpacingRule(
            ['-%}' => null],
            ['{%-' => null],
        ), [
            'DelimiterSpacing.After:42:1' => 'Expecting 0 whitespace after "{#"; found 1.',
            'DelimiterSpacing.Before:42:4' => 'Expecting 0 whitespace before "#}"; found 1.',
            'DelimiterSpacing.After:44:1' => 'Expecting 0 whitespace after "{#-"; found 1.',
            'DelimiterSpacing.Before:44:5' => 'Expecting 0 whitespace before "-#}"; found 1.',
            'DelimiterSpacing.After:52:1' => 'Expecting 1 whitespace after "{##"; found 2.',
            'DelimiterSpacing.After:53:1' => 'Expecting 1 whitespace after "{##"; found 0.',
            'DelimiterSpacing.Before:54:8' => 'Expecting 1 whitespace before "#}"; found 0.',
        ], fixedFilePath: false);
    }
}
