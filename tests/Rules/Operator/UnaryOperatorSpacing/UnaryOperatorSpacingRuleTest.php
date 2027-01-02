<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Operator\TernaryOperatorSpacing;

use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Rules\Operator\UnaryOperatorSpacingRule;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Runner\Fixer;
use TwigCsFixer\Test\AbstractRuleTestCase;
use TwigCsFixer\Tests\Token\Tokenizer\Fixtures\CustomTwigExtension;
use TwigCsFixer\Token\Tokenizer;

final class UnaryOperatorSpacingRuleTest extends AbstractRuleTestCase
{
    public function testRule(): void
    {
        $this->checkRule(new UnaryOperatorSpacingRule(), [
            'UnaryOperatorSpacing.After:1:4' => 'Expecting 1 whitespace after "not"; found 3.',
            'UnaryOperatorSpacing.After:4:15' => 'Expecting 0 whitespace after "-"; found 1.',
            'UnaryOperatorSpacing.After:5:4' => 'Expecting 0 whitespace after "..."; found 1.',
            'UnaryOperatorSpacing.After:6:5' => 'Expecting 0 whitespace after "..."; found 1.',
        ]);
    }

    public function testRuleWithCustomUnaryOperator(): void
    {
        $tokenizer = new Tokenizer(new StubbedEnvironment([new CustomTwigExtension()]));
        $ruleset = new Ruleset();
        $ruleset->addRule(new UnaryOperatorSpacingRule());

        static::assertSame('{{ n0t foo }}', (new Fixer($tokenizer))->fixFile('{{ n0t  foo }}', $ruleset));
    }
}
