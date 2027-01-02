<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Rules\Node\ForbiddenFilter;

use TwigCsFixer\Rules\Node\ForbiddenFilterRule;
use TwigCsFixer\Test\AbstractRuleTestCase;

final class ForbiddenFilterRuleTest extends AbstractRuleTestCase
{
    public function testConfiguration(): void
    {
        static::assertSame(
            [
                'filters' => ['foo'],
            ],
            (new ForbiddenFilterRule(['foo']))->getConfiguration()
        );
    }

    public function testRule(): void
    {
        $this->checkRule(new ForbiddenFilterRule(['trans']), [
            'ForbiddenFilter.Error:2' => 'Filter "trans" is not allowed.',
            'ForbiddenFilter.Error:5' => 'Filter "trans" is not allowed.',
        ]);
    }

    public function testRuleWithImplicitFilters(): void
    {
        $this->checkRule(new ForbiddenFilterRule(['escape', 'default']), [
            'ForbiddenFilter.Error:2' => 'Filter "escape" is not allowed.',
            'ForbiddenFilter.Error:5' => 'Filter "escape" is not allowed.',
            'ForbiddenFilter.Error:7' => 'Filter "default" is not allowed.',
            'ForbiddenFilter.Error:8' => 'Filter "default" is not allowed.',
        ], __DIR__.'/ForbiddenFilterRuleTest.escape.twig');
    }
}
