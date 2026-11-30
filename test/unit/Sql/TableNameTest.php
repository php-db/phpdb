<?php

declare(strict_types=1);

namespace PhpDbTest\Sql;

use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\Delete;
use PhpDb\Sql\Insert;
use PhpDb\Sql\Join;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;
use PhpDb\Sql\TableIdentifier;
use PhpDb\Sql\Update;
use PhpDbTest\TestAsset\TrustingMysqlPlatform;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversMethod(AbstractSql::class, 'resolveTable')]
#[CoversMethod(AbstractSql::class, 'processJoin')]
#[CoversMethod(AbstractSql::class, 'quoteJoinTableIdentifier')]
#[CoversMethod(Join::class, 'join')]
final class TableNameTest extends TestCase
{
    /** @return array<string, array{SqlInterface, string}> */
    public static function tableStringProvider(): array
    {
        return [
            'select from schema table' => [new Select('s.t'), 'SELECT "s"."t".* FROM "s"."t"'],
            'select from three parts'  => [new Select('db.s.t'), 'SELECT "db"."s"."t".* FROM "db"."s"."t"'],
            'select from spaced name'  => [new Select('my table'), 'SELECT "my table".* FROM "my table"'],
            'delete from schema table' => [new Delete('s.t'), 'DELETE FROM "s"."t"'],
            'update schema table'      => [(new Update('s.t'))->set(['a' => 1]), 'UPDATE "s"."t" SET "a" = \'1\''],
            'insert into schema table' => [
                (new Insert('s.t'))->values(['a' => 1]),
                'INSERT INTO "s"."t" ("a") VALUES (\'1\')',
            ],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function joinOnProvider(): array
    {
        return [
            'equality'          => ['a.id = b.a_id', '"a"."id" = "b"."a_id"'],
            'grouped condition' => [
                'a.id = b.a_id AND (b.active = 1 OR b.deleted_at IS NULL)',
                '"a"."id" = "b"."a_id" AND ("b"."active" = 1 OR "b"."deleted_at" IS NULL)',
            ],
            'string literal'    => ["a.id = b.a_id AND b.type = 'x'", '"a"."id" = "b"."a_id" AND "b"."type" = \'x\''],
            'function'          => ['LOWER(a.code) = b.code', 'LOWER("a"."code") = "b"."code"'],
            'between'           => ['b.n BETWEEN 1 AND 5', '"b"."n" BETWEEN 1 AND 5'],
        ];
    }

    #[Test]
    public function joinsATableIdentifierWithItsSchema(): void
    {
        $select = (new Select('a'))->columns([])->join(new TableIdentifier('t', 's'), 'a.id = t.a_id', []);

        self::assertSame(
            'SELECT  FROM "a" INNER JOIN "s"."t" ON "a"."id" = "t"."a_id"',
            $select->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function joinsIdentifierColumns(): void
    {
        $select = (new Select('a'))->columns([])->join('b', 'a.id = b.a_id', Identifier::fromParts('name'));

        self::assertSame(
            'SELECT `b`.`name` AS `name` FROM `a` INNER JOIN `b` ON `a`.`id` = `b`.`a_id`',
            $select->getSqlString(new TrustingMysqlPlatform()),
        );
    }

    #[Test]
    #[DataProvider('joinOnProvider')]
    public function quotesOnlyTheNamesOfAJoinCondition(string $on, string $expected): void
    {
        $select = (new Select('a'))->columns([])->join('b', $on, []);

        self::assertSame(
            "SELECT  FROM \"a\" INNER JOIN \"b\" ON {$expected}",
            $select->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function splitsAQualifiedJoinName(): void
    {
        $select = (new Select('a'))->columns([])->join(['x' => 's.t'], 'a.id = x.a_id', []);

        self::assertSame(
            'SELECT  FROM "a" INNER JOIN "s"."t" AS "x" ON "a"."id" = "x"."a_id"',
            $select->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    #[DataProvider('tableStringProvider')]
    public function splitsAQualifiedTableString(SqlInterface $sql, string $expected): void
    {
        self::assertSame($expected, $sql->getSqlString(new TrustingSql92Platform()));
    }
}
