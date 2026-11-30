<?php

declare(strict_types=1);

namespace PhpDbTest\Sql;

use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\IdentifierChain;
use PhpDb\Sql\IdentifierTokenizer;
use PhpDbTest\TestAsset\TrustingMysqlPlatform;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(IdentifierTokenizer::class)]
#[CoversClass(IdentifierChain::class)]
final class IdentifierTokenizerTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function emptyPartProvider(): array
    {
        return [
            'empty'           => [''],
            'spaces only'     => ['  '],
            'leading dot'     => ['.a'],
            'trailing dot'    => ['a.'],
            'double dot'      => ['a..b'],
            'spaced dots'     => ['x-y. .b'],
            'dot after sql'   => ['a + .b'],
            'dot then symbol' => ['a.+'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function nameProvider(): array
    {
        return [
            'plain'               => ['a', '"a"'],
            'qualified'           => ['t.a', '"t"."a"'],
            'schema qualified'    => ['s.t.a', '"s"."t"."a"'],
            'qualified star'      => ['t.*', '"t".*'],
            'trailing space'      => ['a ', '"a"'],
            'hyphen'              => ['x-y', '"x-y"'],
            'qualified hyphen'    => ['t-1.x-y', '"t-1"."x-y"'],
            'hyphen then star'    => ['x-y.*', '"x-y".*'],
            'spaced star'         => ['t. *', '"t".*'],
            'space'               => ['my col', '"my col"'],
            'qualified space'     => ['t.my col', '"t"."my col"'],
            'number in space'     => ['t 1.my col', '"t 1"."my col"'],
            'padded hyphen'       => [' x-y ', '"x-y"'],
            'spaced qualifier'    => ['t. x-y', '"t"."x-y"'],
            'keyword after dot'   => ['t.as', '"t"."as"'],
            'keyword before dot'  => ['end.x', '"end"."x"'],
            'keyword alone'       => ['as', '"as"'],
            'number alone'        => ['1', '"1"'],
            'number after dot'    => ['t.1', '"t"."1"'],
            'non-ascii letter'    => ['café', '"café"'],
            'quote inside a word' => ['a"b', '"a""b"'],
            'double quoted'       => ['"my.table".col', '"my.table"."col"'],
            'doubled quote'       => ['"a""b"', '"a""b"'],
            'backtick quoted'     => ['`t`.`c`', '"t"."c"'],
            'doubled backtick'    => ['`a``b`', '"a`b"'],
            'bracket quoted'      => ['[a]]b].c', '"a]b"."c"'],
            'quoted then word'    => ['"a" b', '"a" "b"'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function sqlProvider(): array
    {
        return [
            'star alone'         => ['*', '*'],
            'multiplication'     => ['price*qty', '"price"*"qty"'],
            'spaced'             => ['price * qty', '"price" * "qty"'],
            'alias'              => ['a as b', '"a" as "b"'],
            'function'           => ['COUNT(id)', 'COUNT("id")'],
            'function of star'   => ['COUNT(*)', 'COUNT(*)'],
            'spaced minus'       => ['a - b', '"a" - "b"'],
            'comparison'         => ['a=b', '"a"="b"'],
            'qualified comparison' => ['a.id <> b.a_id', '"a"."id" <> "b"."a_id"'],
            'number comparison' => ['a.id = 1.5', '"a"."id" = 1.5'],
            'number'             => ['x-y * 2', '"x-y" * 2'],
            'decimal'            => ['2.5 * a', '2.5 * "a"'],
            'hyphen product'     => ['price*x-y', '"price"*"x-y"'],
            'function alias'     => ['COUNT(id) as c', 'COUNT("id") as "c"'],
            'spaced alias'       => ['t.x-y AS my col', '"t"."x-y" AS "my col"'],
            'function arguments' => ['COALESCE(t.a, 0)', 'COALESCE("t"."a", 0)'],
            'comma list'         => ['a,b', '"a","b"'],
            'string literal'     => ["b.type = 'x'", '"b"."type" = \'x\''],
            'escaped string'     => ["a = 'it''s'", '"a" = \'it\'\'s\''],
            'join condition'     => [
                'a.id = b.a_id AND (b.active = 1 OR b.deleted_at IS NULL)',
                '"a"."id" = "b"."a_id" AND ("b"."active" = 1 OR "b"."deleted_at" IS NULL)',
            ],
            'cast'               => ['col::int', '"col"::int'],
            'positional'         => ['a = ?', '"a" = ?'],
            'named'              => ['a = :id', '"a" = :id'],
            'distinct'           => ['DISTINCT t.a', 'DISTINCT "t"."a"'],
            'case'               => ['CASE WHEN a > 1 THEN b ELSE c END', 'CASE WHEN "a" > 1 THEN "b" ELSE "c" END'],
            'function in space'  => ['a b(c)', '"a" b("c")'],
            'bracket not closed' => ['a[1', '"a"[1'],
            'keyword then word'  => ['end date', 'end "date"'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function unterminatedProvider(): array
    {
        return [
            'double quote' => ['"abc'],
            'backtick'     => ['`abc'],
            'single quote' => ["a = 'x"],
            'after a word' => ['a"'],
        ];
    }

    #[Test]
    #[DataProvider('nameProvider')]
    public function readsOneQualifiedName(string $identifier, string $expected): void
    {
        $tokens = IdentifierTokenizer::tokenize($identifier);

        static::assertSame($expected, $this->render($tokens));
    }

    #[Test]
    #[DataProvider('emptyPartProvider')]
    public function rejectsAnEmptyPart(string $identifier): void
    {
        $this->expectExceptionObject(InvalidArgumentException::forEmptyIdentifierPart($identifier));

        IdentifierTokenizer::tokenize($identifier);
    }

    #[Test]
    #[DataProvider('unterminatedProvider')]
    public function rejectsAnUnterminatedQuote(string $identifier): void
    {
        $this->expectExceptionObject(InvalidArgumentException::forUnterminatedIdentifierQuote($identifier));

        IdentifierTokenizer::tokenize($identifier);
    }

    #[Test]
    #[DataProvider('sqlProvider')]
    public function rendersSqlAsWrittenWithOnlyItsNamesQuoted(string $identifier, string $expected): void
    {
        static::assertSame($expected, $this->render(IdentifierTokenizer::tokenize($identifier)));
    }

    #[Test]
    public function requotesQuotedNamesForThePlatform(): void
    {
        static::assertSame('`t`.`c`', (new Identifier('"t"."c"'))->quote(new TrustingMysqlPlatform()));
    }

    /** @param list<string|IdentifierChain> $tokens */
    private function render(array $tokens): string
    {
        $platform = new TrustingSql92Platform();
        $sql      = '';
        foreach ($tokens as $token) {
            $sql .= $token instanceof IdentifierChain ? $token->quote($platform) : $token;
        }

        return $sql;
    }
}
