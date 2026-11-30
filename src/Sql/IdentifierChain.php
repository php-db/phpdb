<?php

declare(strict_types=1);

namespace PhpDb\Sql;

use PhpDb\Adapter\Platform\PlatformInterface;

use function array_pop;
use function end;
use function implode;
use function is_string;
use function preg_match_all;
use function preg_split;
use function str_replace;
use function strpbrk;

use const PREG_SET_ORDER;
use const PREG_UNMATCHED_AS_NULL;

/**
 * One qualified name, held as its parts, with an optional trailing `*`
 *
 * Build one with {@see \PhpDb\Sql\Argument\Identifier::fromParts()}.
 */
final readonly class IdentifierChain
{
    /** One part of a name: a quoted name with its quotes, or the unquoted text up to the next dot */
    private const string PART = <<<'REGEX'
        ~
          "((?:[^"]|"")*)"
        | `((?:[^`]|``)*)`
        | \[((?:[^\]]|\]\])*)\]
        | ([^.\s"`\[][^."`\[]*?)(?=\s*(?:\.|\z))
        ~xsu
        REGEX;

    /**
     * @param list<string> $parts Empty only for a bare `*`.
     */
    public function __construct(
        public array $parts,
        public bool $wildcard = false,
    ) {}

    /**
     * The chain a name read by IdentifierTokenizer stands for, its quoted parts unquoted
     *
     * @internal
     */
    public static function fromName(string $name): self
    {
        $parts = false === strpbrk($name, characters: '"`[') ? preg_split('/\s*\.\s*/', $name) : self::quotedParts($name);
        $parts = false === $parts ? [$name] : $parts;

        if ('*' !== end($parts)) {
            return new self($parts);
        }

        array_pop($parts);

        return new self($parts, wildcard: true);
    }

    /**
     * The name as written with dots, unquoted
     */
    public function name(): string
    {
        return implode('.', $this->wildcard ? [...$this->parts, '*'] : $this->parts);
    }

    public function quote(PlatformInterface $platform): string
    {
        return self::quoteParts($this->parts, $this->wildcard, $platform);
    }

    /**
     * Quote the parts of a name for the platform, leaving a trailing `*` bare
     *
     * @param list<string> $parts Empty only for a bare `*`.
     */
    public static function quoteParts(array $parts, bool $wildcard, PlatformInterface $platform): string
    {
        if (! $wildcard) {
            return $platform->quoteIdentifierChain($parts);
        }

        return [] === $parts
            ? '*'
            : "{$platform->quoteIdentifierChain($parts)}{$platform->getIdentifierSeparator()}*";
    }

    /**
     * @return list<string>
     */
    private static function quotedParts(string $name): array
    {
        $matches = [];
        preg_match_all(self::PART, $name, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $parts = [];
        foreach ($matches as $match) {
            $parts[] = match (true) {
                is_string($match[1] ?? null) => str_replace('""', replace: '"', subject: $match[1]),
                is_string($match[2] ?? null) => str_replace('``', replace: '`', subject: $match[2]),
                is_string($match[3] ?? null) => str_replace(']]', replace: ']', subject: $match[3]),
                default                      => $match[4] ?? '',
            };
        }

        return [] === $parts ? [$name] : $parts;
    }
}
