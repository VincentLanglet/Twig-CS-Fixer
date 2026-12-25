<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Operator\CompactTernary;

use TwigCsFixer\Rules\Operator\CompactTernaryRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class CompactTernaryRuleTest extends AbstractRuleTestCase
{
    public function testRule(): void
    {
        $this->checkRule(new CompactTernaryRule(), [
            'CompactTernary.Error:1:19' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:2:19' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:9:22' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:10:20' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:11:25' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:12:19' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:12:25' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:13:29' => 'Ternary operator with an empty else branch should be compacted.',
            'CompactTernary.Error:16:5' => 'Ternary operator with an empty else branch should be compacted.',
        ]);
    }
}
