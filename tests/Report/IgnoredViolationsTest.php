<?php

declare(strict_types=1);

namespace TwigCsFixer\Tests\Report;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TwigCsFixer\Report\IgnoredViolationId;
use TwigCsFixer\Report\IgnoredViolations;
use TwigCsFixer\Report\ViolationId;

final class IgnoredViolationsTest extends TestCase
{
    /**
     * @param list<IgnoredViolationId> $ignoredViolations
     *
     * @dataProvider matchDataProvider
     */
    #[DataProvider('matchDataProvider')]
    public function testMatch(
        array $ignoredViolations,
        string $violationId,
        bool $expected,
        ?int $lastLine = null,
    ): void {
        $ignoredViolations = new IgnoredViolations($ignoredViolations, $lastLine);

        static::assertSame($expected, $ignoredViolations->match(ViolationId::fromString($violationId)));
    }

    /**
     * @return iterable<string, array{0: list<IgnoredViolationId>, 1: string, 2: bool, 3?: int}>
     */
    public static function matchDataProvider(): iterable
    {
        yield 'no ignored violation' => [[], 'Rule.Error:1:1', false];

        yield 'whole file' => [[new IgnoredViolationId('Rule')], 'Rule.Error:1:1', true];
        yield 'whole file and violation without line' => [[new IgnoredViolationId('Rule')], 'Rule.Error', true];
        yield 'whole file for another rule' => [[new IgnoredViolationId('Other')], 'Rule.Error:1:1', false];
        yield 'whole file with another case' => [[new IgnoredViolationId('rule')], 'RULE.Error:1:1', true];
        yield 'whole file for any rule' => [[new IgnoredViolationId()], 'Rule.Error:1:1', true];
        yield 'whole file for any rule and violation without rule' => [[new IgnoredViolationId()], ':1:1', true];
        yield 'whole file and violation without rule' => [[new IgnoredViolationId('Rule')], ':1:1', false];
        yield 'whole file and single line' => [
            [new IgnoredViolationId('Other'), IgnoredViolationId::fromString('Rule', 2)],
            'Rule:2',
            true,
        ];

        yield 'single line' => [[IgnoredViolationId::fromString('Rule', 2)], 'Rule.Error:2:1', true];
        yield 'single line and other line' => [[IgnoredViolationId::fromString('Rule', 2)], 'Rule.Error:3:1', false];
        yield 'single line and violation without line' => [[IgnoredViolationId::fromString('Rule', 2)], 'Rule.Error', false];
        yield 'single line and position' => [[IgnoredViolationId::fromString('Rule::3', 2)], 'Rule:2:3', true];
        yield 'single line and other position' => [[IgnoredViolationId::fromString('Rule::3', 2)], 'Rule:2:4', false];
        yield 'single line and several candidates' => [
            [IgnoredViolationId::fromString('Other', 2), IgnoredViolationId::fromString('Rule', 2)],
            'Rule:2',
            true,
        ];

        yield 'range and line before' => [[new IgnoredViolationId(startLine: 2, endLine: 4)], 'Rule:1', false];
        yield 'range and first line' => [[new IgnoredViolationId(startLine: 2, endLine: 4)], 'Rule:2', true];
        yield 'range and middle line' => [[new IgnoredViolationId(startLine: 2, endLine: 4)], 'Rule:3', true];
        yield 'range and last line' => [[new IgnoredViolationId(startLine: 2, endLine: 4)], 'Rule:4', true];
        yield 'range and line after' => [[new IgnoredViolationId(startLine: 2, endLine: 4)], 'Rule:5', false];

        yield 'range without end and line before' => [[new IgnoredViolationId(startLine: 2)], 'Rule:1', false];
        yield 'range without end and line after' => [[new IgnoredViolationId(startLine: 2)], 'Rule:10', true];
        yield 'range without start and line before' => [[new IgnoredViolationId(endLine: 2)], 'Rule:1', true];
        yield 'range without start and line after' => [[new IgnoredViolationId(endLine: 2)], 'Rule:10', false];

        yield 'whole file with last line' => [[new IgnoredViolationId('Rule')], 'Rule.Error', true, 5];
        yield 'range without end with last line' => [[new IgnoredViolationId(startLine: 2)], 'Rule:5', true, 5];
        yield 'range without end with last line and line before' => [[new IgnoredViolationId(startLine: 2)], 'Rule:1', false, 5];
        yield 'range without end with last line and violation without line' => [[new IgnoredViolationId(startLine: 2)], 'Rule', false, 5];
    }
}
