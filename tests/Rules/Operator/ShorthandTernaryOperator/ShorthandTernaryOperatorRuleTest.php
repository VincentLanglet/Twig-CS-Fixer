<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Operator\ShorthandTernaryOperator;

use TwigCsFixer\Rules\Operator\ShorthandTernaryOperatorRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class ShorthandTernaryOperatorRuleTest extends AbstractRuleTestCase
{
    public function testRule(): void
    {
        $this->checkRule(new ShorthandTernaryOperatorRule(), [
            'ShorthandTernaryOperator.Error:1:19' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:2:19' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:9:22' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:10:20' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:11:25' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:12:19' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:12:25' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:13:29' => 'Shorthand ternary operator should be used where possible.',
            'ShorthandTernaryOperator.Error:16:5' => 'Shorthand ternary operator should be used where possible.',
        ]);
    }
}
