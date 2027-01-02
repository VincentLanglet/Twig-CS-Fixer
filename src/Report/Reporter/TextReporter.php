<?php

declare(strict_types=1);

namespace TwigCsFixer\Report\Reporter;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TwigCsFixer\Report\Report;
use TwigCsFixer\Report\Violation;

/**
 * Human-readable output with context.
 */
final class TextReporter implements ReporterInterface
{
    public const NAME = 'text';

    private const ERROR_CURSOR_CHAR = '>>';
    private const ERROR_LINE_FORMAT = '%-5s| %s';
    private const ERROR_LINE_WIDTH = 120;

    public function getName(): string
    {
        return self::NAME;
    }

    public function display(
        OutputInterface $output,
        Report $report,
        ?string $level,
        bool $debug,
    ): void {
        $io = new SymfonyStyle(new ArrayInput([]), $output);

        if (
            $io->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE
            && [] !== $report->getFixedFiles()
        ) {
            $io->text('Changed:');
            $io->listing(\array_map($this->escape(...), $report->getFixedFiles()));
        }

        foreach ($report->getFiles() as $file) {
            $fileViolations = $report->getFileViolations($file, $level);
            if ([] === $fileViolations) {
                continue;
            }

            $io->text(\sprintf('<fg=red>KO</fg=red> %s', $this->escape($file)));

            $content = @file_get_contents($file);
            $lines = false !== $content ? preg_split("/\r\n?|\n/", $content) : false;

            $rows = [];
            foreach ($fileViolations as $violation) {
                $formattedText = [];
                $line = $violation->getLine();

                if (null === $line || false === $lines) {
                    $formattedText[] = $this->formatErrorMessage($violation, $debug);
                } else {
                    $context = $this->getContext($lines, $line);
                    foreach ($context as $no => $code) {
                        $formattedText[] = \sprintf(
                            self::ERROR_LINE_FORMAT,
                            $no,
                            $this->escape(wordwrap($code, self::ERROR_LINE_WIDTH, \PHP_EOL))
                        );

                        if ($no === $violation->getLine()) {
                            $formattedText[] = $this->formatErrorMessage($violation, $debug);
                        }
                    }
                }

                if (\count($rows) > 0) {
                    $rows[] = new TableSeparator();
                }

                $messageLevel = Violation::getLevelAsString($violation->getLevel());
                $rows[] = [
                    new TableCell(\sprintf('<comment>%s</comment>', $messageLevel)),
                    implode(\PHP_EOL, $formattedText),
                ];
            }

            $io->table([], $rows);
        }

        $summaryString = \sprintf(
            'Files linted: %d, notices: %d, warnings: %d, errors: %d',
            $report->getTotalFiles(),
            $report->getTotalNotices(),
            $report->getTotalWarnings(),
            $report->getTotalErrors()
        );

        if (0 < $report->getTotalErrors()) {
            $io->error($summaryString);
        } elseif (0 < $report->getTotalWarnings()) {
            $io->warning($summaryString);
        } else {
            $io->success($summaryString);
        }
    }

    /**
     * @param list<string> $templatesLines
     *
     * @return array<int, string>
     */
    private function getContext(array $templatesLines, int $line): array
    {
        $lineIndex = max(0, $line - 2);
        $max = min(\count($templatesLines), $line + 1);

        $result = [];
        $indents = [];

        do {
            preg_match('/^[\s\t]+/', $templatesLines[$lineIndex], $match);
            $indents[] = \strlen($match[0] ?? '');
            $result[$lineIndex + 1] = $templatesLines[$lineIndex];
            ++$lineIndex;
        } while ($lineIndex < $max);

        return \array_map(static fn (string $code): string => substr($code, min($indents)), $result);
    }

    private function formatErrorMessage(Violation $message, bool $debug): string
    {
        return \sprintf(
            \sprintf('<fg=red>%s</fg=red>', self::ERROR_LINE_FORMAT),
            self::ERROR_CURSOR_CHAR,
            $this->escape(wordwrap($message->getDebugMessage($debug), self::ERROR_LINE_WIDTH, \PHP_EOL))
        );
    }

    /**
     * The text comes from the templates, so it must be displayed as is,
     * without being interpreted by the formatter (e.g. `<href=...>`) or the terminal (e.g. `\e[2J`).
     */
    private function escape(string $text): string
    {
        // Control characters, except tabulations and new lines, are displayed as escape sequences, e.g. `\033`.
        return OutputFormatter::escape(addcslashes($text, "\0..\10\13..\37\177"));
    }
}
