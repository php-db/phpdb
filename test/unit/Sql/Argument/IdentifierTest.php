<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Argument;

use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\ArgumentType;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\IdentifierChain;
use PhpDbTest\TestAsset\TestSql92Platform;
use PhpDbTest\TestAsset\TrustingMysqlPlatform;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(Identifier::class)]
#[CoversClass(IdentifierChain::class)]
final class IdentifierTest extends TestCase
{
    /** @return array<string, array{list<string>, string}> */
    public static function emptyPartsProvider(): array
    {
        return [
            'no parts'   => [[], ''],
            'empty part' => [['t', ''], 't.'],
        ];
    }

    /** @return array<string, array{string, list<string>}> */
    public static function partsProvider(): array
    {
        return [
            'plain'           => ['a', ['a']],
            'qualified'       => ['t.a', ['t', 'a']],
            'qualified star'  => ['t.*', ['t']],
            'spaced name'     => ['t.my col', ['t', 'my col']],
            'quoted with dot' => ['"my.table".col', ['my.table', 'col']],
        ];
    }

    #[Test]
    public function fromPartsKeepsADotInsideAPart(): void
    {
        static::assertSame('`my.table`.`col`', Identifier::fromParts('my.table', 'col')->quote(new TrustingMysqlPlatform()));
    }

    #[Test]
    public function fromPartsReadsAFinalStarAsEveryColumn(): void
    {
        static::assertSame('"t".*', Identifier::fromParts('t', '*')->quote(new TrustingSql92Platform()));
    }

    /** @param list<string> $parts */
    #[Test]
    #[DataProvider('emptyPartsProvider')]
    public function fromPartsRejectsAnEmptyPart(array $parts, string $name): void
    {
        $this->expectExceptionObject(InvalidArgumentException::forEmptyIdentifierPart($name));

        Identifier::fromParts(...$parts);
    }

    #[Test]
    public function getPartsRejectsAFragmentOfSql(): void
    {
        $this->expectExceptionObject(InvalidArgumentException::forIdentifierNotAName('a + b'));

        (new Identifier('a + b'))->getParts();
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('partsProvider')]
    public function getPartsReturnsTheNameParts(string $identifier, array $expected): void
    {
        static::assertSame($expected, (new Identifier($identifier))->getParts());
    }

    #[Test]
    public function getSpecificationIsOnePlaceholder(): void
    {
        static::assertSame('%s', (new Identifier('a'))->getSpecification());
    }

    #[Test]
    public function getTypeIsIdentifier(): void
    {
        static::assertSame(ArgumentType::Identifier, (new Identifier('a'))->getType());
    }

    #[Test]
    public function getValueReturnsTheStringAsGiven(): void
    {
        static::assertSame('price * qty', (new Identifier('price * qty'))->getValue());
    }

    #[Test]
    public function getValueOfPartsJoinsThemWithDots(): void
    {
        static::assertSame('t.*', Identifier::fromParts('t', '*')->getValue());
    }

    #[Test]
    public function isChainIsFalseForAFragmentOfSql(): void
    {
        static::assertFalse((new Identifier('COUNT(id)'))->isChain());
    }

    #[Test]
    public function isChainIsTrueForOneQualifiedName(): void
    {
        static::assertTrue((new Identifier('t.my col'))->isChain());
    }

    #[Test]
    public function quoteLeavesABareStarBare(): void
    {
        static::assertSame('*', (new Identifier(new IdentifierChain([], wildcard: true)))->quote(new TrustingSql92Platform()));
    }

    #[Test]
    public function quoteLeavesNamesBareWhenThePlatformDoesNotQuote(): void
    {
        $platform = new TestSql92Platform(quoteIdentifiers: false);

        static::assertSame('t.x-y * 2', (new Identifier('t.x-y * 2'))->quote($platform));
    }

    #[Test]
    public function quoteUsesThePlatformQuoteCharacters(): void
    {
        static::assertSame('`t`.`a` + 1', (new Identifier('t.a + 1'))->quote(new TrustingMysqlPlatform()));
    }
}
