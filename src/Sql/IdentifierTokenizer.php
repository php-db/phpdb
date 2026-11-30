<?php

declare(strict_types=1);

namespace PhpDb\Sql;

use function explode;
use function preg_match;
use function preg_replace;
use function preg_split;
use function str_contains;
use function strpbrk;
use function trim;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * Reads an identifier string as qualified names and the SQL around them
 *
 * Names are returned as IdentifierChain instances for the platform to quote. Everything else (operators,
 * keywords, function names, numbers, string literals, placeholders, casts and whitespace) is returned as
 * the text it was written with, so the string renders as written apart from the quotes added to its names.
 * The reading depends on no platform: it runs once, when an Identifier is created.
 *
 * A name is a word or a quoted name (`"…"`, `` `…` ``, `[…]`), with further parts after qualifier dots, and
 * may end in `.*`. A `-`, `"` or `` ` `` between word characters is part of the word. Words separated only
 * by whitespace are one name (`my col`). A keyword, or a word directly followed by `(`, is left bare unless
 * a qualifier dot follows it, and the type after a `::` cast is left bare. A string of one word is a name.
 *
 * @internal
 */
final class IdentifierTokenizer
{
    /** A word; a `-`, `"` or `` ` `` between word characters is part of it */
    private const string W = '[\p{L}\p{N}_$]++(?:[-"`][\p{L}\p{N}_$]++)*+';

    /** A quoted name */
    private const string Q = '(?:"(?:[^"]|"")*+"|`(?:[^`]|``)*+`|\[(?:[^\]]|\]\])*+\])';

    /** A keyword */
    private const string K = '(?i:and|as|asc|between|case|desc|distinct|else|end|false|in|is|like|not|null|or|then'
        . '|true|when)(?![\p{L}\p{N}_$])';

    /** A word that is neither a keyword nor a function name */
    private const string P = '(?!' . self::K . ')' . self::W . '(?!\()';

    /**
     * Splits a string on its names, capturing each name; literals, casts, placeholders, numbers, keywords
     * and function names are skipped over so that no name is read inside them
     *
     * Built from the parts above rather than with (?(DEFINE)) subroutines, which PCRE runs more slowly.
     */
    private const string NAMES = '~'
        . "(?:'(?:[^']|'')*'|::\\s*" . self::W . '|\?|:[\p{L}_][\p{L}\p{N}_]*|\d+(?:\.\d+)?(?![\p{L}\p{N}_$]))'
        . '(*SKIP)(*FAIL)'
        . '|((?:' . self::Q . '|' . self::W . '(?=\s*\.)|' . self::P . '(?:\s+' . self::P . ')*+)'
        . '(?:\s*\.\s*(?:' . self::Q . '|' . self::W . '(?:\s+' . self::P . ')*+))*+'
        . '(?:\s*\.\s*\*)?)'
        . '|' . self::W . '(*SKIP)(*FAIL)'
        . '~su';

    /** String literals and decimal numbers, the only bare text that may hold a dot or a quote */
    private const string LITERALS = "~'(?:[^']|'')*'|\\d+\\.\\d+~";

    /**
     * Two qualified names compared, as in a join condition (`a.id = b.a_id`), read without the main pattern;
     * each part starts with a letter or underscore, so none is a number or a lone keyword
     */
    private const string COMPARISON = '/^([a-z_]\w*(?:\.[a-z_]\w*)+)(\s*(?:=|<>|!=|<=|>=|<|>)\s*)([a-z_]\w*(?:\.[a-z_]\w*)+)\z/i';

    private const string WORD = '/^[\p{L}\p{N}_$]+(?:[-"`][\p{L}\p{N}_$]+)*\z/u';

    /**
     * preg_split leaves an empty string before a name at the start and after one at the end, which the
     * analyzer does not allow for
     *
     * @return list<string|IdentifierChain>
     * @throws Exception\InvalidArgumentException When the string is empty, has an empty qualifier part,
     *     or opens a quote it never closes.
     *
     * @mago-expect analysis:redundant-condition
     */
    public static function tokenize(string $identifier): array
    {
        $trimmed = trim($identifier);
        if ('' === $trimmed) {
            throw Exception\InvalidArgumentException::forEmptyIdentifierPart($identifier);
        }

        if (1 === preg_match(self::WORD, $trimmed)) {
            return [new IdentifierChain([$trimmed])];
        }

        $comparison = [];
        if (1 === preg_match(self::COMPARISON, $trimmed, $comparison)) {
            return [
                new IdentifierChain(explode('.', $comparison[1] ?? '')),
                $comparison[2] ?? '',
                new IdentifierChain(explode('.', $comparison[3] ?? '')),
            ];
        }

        $pieces = preg_split(self::NAMES, $trimmed, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pieces = false === $pieces ? [$trimmed] : $pieces;

        $tokens = [];
        foreach ($pieces as $i => $piece) {
            if (1 === $i % 2) {
                $tokens[] = IdentifierChain::fromName($piece);
                continue;
            }

            if ('' !== $piece) {
                $tokens[] = self::bare($piece, $identifier);
            }
        }

        return $tokens;
    }

    /**
     * @throws Exception\InvalidArgumentException When the text holds a stray qualifier dot or an unclosed quote.
     */
    private static function bare(string $bare, string $identifier): string
    {
        if (false === strpbrk($bare, characters: '."`\'')) {
            return $bare;
        }

        $outside = (string) preg_replace(self::LITERALS, replacement: '', subject: $bare);

        return match (true) {
            str_contains($outside, '.') => throw Exception\InvalidArgumentException::forEmptyIdentifierPart($identifier),
            false !== strpbrk($outside, characters: '"`\'') => throw Exception\InvalidArgumentException::forUnterminatedIdentifierQuote(
                $identifier,
            ),
            default => $bare,
        };
    }
}
