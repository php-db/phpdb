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

    /** @var list<string>|null The parts of a qualified name, without any trailing `*`; null for a fragment */
    private ?array $parts;

    /** Whether the qualified name ends in `.*` */
    private bool $wildcard;

    /** @var list<string|IdentifierChain> The fragment, or empty for a qualified name */
    private array $tokens;

    /** The text the identifier was created from, or its parts joined with dots */
    private string $identifier;

    /**
     * @throws Exception\InvalidArgumentException When the identifier is empty, has an empty qualifier
     *     part, or opens a quote it never closes.
     */
    public function __construct(string|IdentifierChain $identifier)
    {
        if (! is_string($identifier)) {
            $this->tokens     = [];
            $this->parts      = $identifier->parts;
            $this->wildcard   = $identifier->wildcard;
            $this->identifier = $identifier->name();

            return;
        }

        $this->identifier = $identifier;

        if (1 === preg_match(self::PLAIN_CHAIN, $identifier)) {
            $this->tokens   = [];
            $parts          = explode('.', $identifier);
            $this->wildcard = str_ends_with($identifier, '*');
            if ($this->wildcard) {
                array_pop($parts);
            }

            $this->parts = $parts;

            return;
        }

        $tokens = IdentifierTokenizer::tokenize($identifier);
        $first  = $tokens[0] ?? null;

        if (1 === count($tokens) && $first instanceof IdentifierChain) {
            $this->tokens   = [];
            $this->parts    = $first->parts;
            $this->wildcard = $first->wildcard;

            return;
        }

        $this->parts    = null;
        $this->wildcard = false;
        $this->tokens   = $tokens;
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
            $this->parts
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
        return $this->identifier;
    }

    /**
     * Whether the identifier is one qualified name rather than a fragment of SQL
     */
    public function isChain(): bool
    {
        return null !== $this->parts;
    }

    public function quote(PlatformInterface $platform): string
    {
        if (null !== $this->parts) {
            return IdentifierChain::quoteParts($this->parts, $this->wildcard, $platform);
        }

        $sql = '';
        foreach ($this->tokens as $token) {
            $sql .= $token instanceof IdentifierChain ? $token->quote($platform) : $token;
        }

        return $sql;
    }
}
