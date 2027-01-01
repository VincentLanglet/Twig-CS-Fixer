<?php

declare(strict_types=1);

namespace TwigCsFixer\Report;

/**
 * Index the ignored violations by line to avoid checking every one of them for each violation.
 */
final class IgnoredViolations
{
    /**
     * Ignored violations restricted to some lines, indexed by every line they can match.
     *
     * @var array<int, list<IgnoredViolationId>>
     */
    private array $ignoredViolationsByLine = [];

    /**
     * Ignored violations for the whole file, or without an end line when the last line is unknown,
     * which can match any line, indexed by lowercase rule identifier ('' for any rule).
     *
     * @var array<string, list<IgnoredViolationId>>
     */
    private array $otherIgnoredViolations = [];

    /**
     * @param list<IgnoredViolationId> $ignoredViolations
     * @param int|null                 $lastLine          Used to index the ignored violations without an end line
     */
    public function __construct(array $ignoredViolations = [], ?int $lastLine = null)
    {
        foreach ($ignoredViolations as $ignoredViolation) {
            $startLine = $ignoredViolation->getStartLine();
            $endLine = $ignoredViolation->getEndLine();
            if (null !== $startLine && null === $endLine) {
                // A range without an end line applies until the last line.
                $endLine = $lastLine;
            }

            if (null === $endLine) {
                $this->otherIgnoredViolations[strtolower($ignoredViolation->getRuleIdentifier() ?? '')][] = $ignoredViolation;

                continue;
            }

            for ($line = $startLine ?? 1; $line <= $endLine; ++$line) {
                $this->ignoredViolationsByLine[$line][] = $ignoredViolation;
            }
        }
    }

    public function match(ViolationId $violationId): bool
    {
        $line = $violationId->getLine();
        if (null !== $line) {
            foreach ($this->ignoredViolationsByLine[$line] ?? [] as $ignoredViolation) {
                if ($ignoredViolation->match($violationId)) {
                    return true;
                }
            }
        }

        // An ignored violation can only match its own rule unless it has no rule.
        $ruleIdentifiers = array_unique(['', strtolower($violationId->getRuleIdentifier() ?? '')]);
        foreach ($ruleIdentifiers as $ruleIdentifier) {
            foreach ($this->otherIgnoredViolations[$ruleIdentifier] ?? [] as $ignoredViolation) {
                if ($ignoredViolation->match($violationId)) {
                    return true;
                }
            }
        }

        return false;
    }
}
