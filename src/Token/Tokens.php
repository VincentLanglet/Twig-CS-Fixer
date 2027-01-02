<?php

declare(strict_types=1);

namespace TwigCsFixer\Token;

use TwigCsFixer\Environment\Grammar;
use TwigCsFixer\Report\IgnoredViolationId;
use TwigCsFixer\Report\IgnoredViolations;

final class Tokens
{
    /**
     * @var list<Token>
     */
    private array $tokens = [];

    /**
     * @var int<0, max>
     */
    private int $tokenCount = 0;

    /**
     * @var array<int, int>
     */
    private array $indexes = [];

    /**
     * @var array<string, list<int>>
     */
    private array $indexesByType = [];

    /**
     * @var list<IgnoredViolationId>
     */
    private array $ignoredViolationIds = [];

    /**
     * Built once when the tokens become read-only.
     */
    private ?IgnoredViolations $ignoredViolations = null;

    private bool $readOnly = false;

    private readonly Grammar $grammar;

    /**
     * @param array<Token> $tokens
     */
    public function __construct(
        array $tokens = [],
        ?Grammar $grammar = null,
    ) {
        $this->grammar = $grammar ?? Grammar::default();

        foreach ($tokens as $token) {
            $this->add($token);
        }
    }

    public function getGrammar(): Grammar
    {
        return $this->grammar;
    }

    public function setReadOnly(): self
    {
        $this->readOnly = true;
        $this->ignoredViolations = $this->buildIgnoredViolations();

        return $this;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function add(Token $token): self
    {
        if ($this->readOnly) {
            throw new \LogicException('Cannot add token because the tokens are in read-only mode.');
        }

        $this->tokens[] = $token;
        $this->indexes[spl_object_id($token)] = $this->tokenCount;
        $this->indexesByType[$token->getType()][] = $this->tokenCount;
        ++$this->tokenCount;

        return $this;
    }

    public function get(int $index): Token
    {
        return $this->tokens[$index]
            ?? throw new \OutOfRangeException(\sprintf('There is no token for the index "%s".', $index));
    }

    public function getIndex(Token $token): int
    {
        $id = spl_object_id($token);
        if (!isset($this->indexes[$id])) {
            throw new \InvalidArgumentException('This token is not in the collection.');
        }

        return $this->indexes[$id];
    }

    public function has(int $index): bool
    {
        return isset($this->tokens[$index]);
    }

    /**
     * @return list<Token>
     */
    public function toArray(): array
    {
        return $this->tokens;
    }

    /**
     * @param string|string[] $type
     *
     * @return list<int>
     */
    public function findAll(string|array $type): array
    {
        if (\is_string($type)) {
            return $this->indexesByType[$type] ?? [];
        }

        $lists = [];
        foreach ($type as $value) {
            if (isset($this->indexesByType[$value])) {
                $lists[] = $this->indexesByType[$value];
            }
        }

        $indexes = array_merge(...$lists);
        if (\count($lists) > 1) {
            // Each list is already sorted, so a sort is only needed when several lists are merged.
            sort($indexes);
        }

        return $indexes;
    }

    /**
     * @param string|string[] $type
     */
    public function findNext(string|array $type, int $start, ?int $end = null, bool $exclude = false): int|false
    {
        $end ??= $this->tokenCount;
        for ($i = $start; $i < $end; ++$i) {
            if ($exclude !== $this->get($i)->isMatching($type)) {
                return $i;
            }
        }

        return false;
    }

    /**
     * @param string|string[] $type
     */
    public function findPrevious(string|array $type, int $start, int $end = 0, bool $exclude = false): int|false
    {
        for ($i = $start; $i >= $end; --$i) {
            if ($exclude !== $this->get($i)->isMatching($type)) {
                return $i;
            }
        }

        return false;
    }

    public function addIgnoredViolation(IgnoredViolationId $violationId): self
    {
        if ($this->readOnly) {
            throw new \LogicException('Cannot add ignored violation because the tokens are in read-only mode.');
        }

        $this->ignoredViolationIds[] = $violationId;

        return $this;
    }

    public function getIgnoredViolations(): IgnoredViolations
    {
        return $this->ignoredViolations ?? $this->buildIgnoredViolations();
    }

    private function buildIgnoredViolations(): IgnoredViolations
    {
        return new IgnoredViolations(
            $this->ignoredViolationIds,
            ($this->tokens[$this->tokenCount - 1] ?? null)?->getLine(),
        );
    }
}
