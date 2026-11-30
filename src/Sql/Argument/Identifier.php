<?php

declare(strict_types=1);

namespace PhpDb\Sql\Argument;

use Override;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\ArgumentInterface;
use PhpDb\Sql\ArgumentType;
use PhpDb\Sql\Exception;
use PhpDb\Sql\IdentifierChain;
use PhpDb\Sql\IdentifierTokenizer;

use function array_pop;
use function count;
use function end;
use function explode;
use function implode;
use function in_array;
use function is_string;
use function preg_match;
use function str_ends_with;

/**
 * A SQL identifier: a column, table or alias name, or a fragment of SQL holding names
 *
 * A string is read once, when the identifier is created. A plain qualified name (`t.col`) becomes a chain
 * of parts that the platform quotes; any other string keeps its operators, keywords, functions, literals
 * and spacing as written and has only its names quoted, so `price*qty` renders as `"price"*"qty"`.
 * {@see self::fromParts()} builds a chain from its parts directly and reads nothing, so it is the faster
 * way to name a column or table.
 */
final readonly class Identifier implements ArgumentInterface
{
    private const string PLAIN_CHAIN = '/^\w+(?:\.\w+)*(?:\.\*)?\z/';

    /** The name when it is one qualified name, or null for a fragment of SQL */
    private ?IdentifierChain $chain;

    /** @var list<string|IdentifierChain> The fragment, or empty for a chain */
    private array $tokens;

    /** The text the identifier was created from, or null when built from parts */
    private ?string $identifier;

    /**
     * @throws Exception\InvalidArgumentException When the identifier is empty, has an empty qualifier
     *     part, or opens a quote it never closes.
     */
    public function __construct(string|IdentifierChain $identifier)
    {
        if (! is_string($identifier)) {
            $this->chain      = $identifier;
            $this->tokens     = [];
            $this->identifier = null;

            return;
        }

        $this->identifier = $identifier;

        if (1 === preg_match(self::PLAIN_CHAIN, $identifier)) {
            $parts    = explode('.', $identifier);
            $wildcard = str_ends_with($identifier, '*');
            if ($wildcard) {
                array_pop($parts);
            }

            $this->chain  = new IdentifierChain($parts, $wildcard);
            $this->tokens = [];

            return;
        }

        $tokens = IdentifierTokenizer::tokenize($identifier);
        $first  = $tokens[0] ?? null;

        $this->chain  = 1 === count($tokens) && $first instanceof IdentifierChain ? $first : null;
        $this->tokens = null === $this->chain ? $tokens : [];
    }

    /**
     * Build a qualified name from its parts, reading none of them; a final `*` part selects every column
     *
     * @throws Exception\InvalidArgumentException When no parts or an empty part is given.
     */
    public static function fromParts(string ...$parts): self
    {
        if ([] === $parts || in_array('', $parts, strict: true)) {
            throw Exception\InvalidArgumentException::forEmptyIdentifierPart(implode('.', $parts));
        }

        /** @var non-empty-list<string> $parts */
        $wildcard = '*' === end($parts);
        if ($wildcard) {
            array_pop($parts);
        }

        return new self(new IdentifierChain($parts, $wildcard));
    }

    /**
     * The parts of a qualified name, without any trailing `*`
     *
     * @return list<string>
     * @throws Exception\InvalidArgumentException When the identifier is a fragment of SQL, not one name.
     */
    public function getParts(): array
    {
        return (
            $this->chain->parts
                ?? throw Exception\InvalidArgumentException::forIdentifierNotAName($this->getValue())
        );
    }

    #[Override]
    public function getSpecification(): string
    {
        return '%s';
    }

    #[Override]
    public function getType(): ArgumentType
    {
        return ArgumentType::Identifier;
    }

    #[Override]
    public function getValue(): string
    {
        return $this->identifier ?? (string) $this->chain?->name();
    }

    /**
     * Whether the identifier is one qualified name rather than a fragment of SQL
     */
    public function isChain(): bool
    {
        return null !== $this->chain;
    }

    public function quote(PlatformInterface $platform): string
    {
        if (null !== $this->chain) {
            return $this->chain->quote($platform);
        }

        $sql = '';
        foreach ($this->tokens as $token) {
            $sql .= $token instanceof IdentifierChain ? $token->quote($platform) : $token;
        }

        return $sql;
    }
}
