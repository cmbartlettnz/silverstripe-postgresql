<?php

namespace SilverStripe\PostgreSQL\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\Connect\DatabaseException;
use SilverStripe\ORM\Connect\DuplicateEntryException;
use SilverStripe\ORM\DB;
use SilverStripe\PostgreSQL\PostgreSQLConnector;
use SilverStripe\PostgreSQL\Tests\PostgreSQLConnectorTest\UniqueIndexObject;

class PostgreSQLConnectorTest extends SapphireTest
{
    protected static $extra_dataobjects = [
        UniqueIndexObject::class,
    ];

    public function testSubstitutesPlaceholders()
    {
        $connector = new PostgreSQLConnector();

        // basic case
        $this->assertEquals(
            "SELECT * FROM Table WHERE ID = $1",
            $connector->replacePlaceholders("SELECT * FROM Table WHERE ID = ?")
        );

        // Multiple variables
        $this->assertEquals(
            "SELECT * FROM Table WHERE ID = $1 AND Name = $2",
            $connector->replacePlaceholders("SELECT * FROM Table WHERE ID = ? AND Name = ?")
        );

        // Ignoring question mark placeholders within string literals
        $this->assertEquals(
            "SELECT * FROM Table WHERE ID = $1 AND Name = $2 AND Content = '<p>What is love?</p>'",
            $connector->replacePlaceholders(
                "SELECT * FROM Table WHERE ID = ? AND Name = ? AND Content = '<p>What is love?</p>'"
            )
        );

        // Ignoring question mark placeholders within string literals with escaped slashes
        $this->assertEquals(
            "SELECT * FROM Table WHERE ID = $1 AND Title = '\\'' AND Content = '<p>What is love?</p>' AND Name = $2",
            $connector->replacePlaceholders(
                "SELECT * FROM Table WHERE ID = ? AND Title = '\\'' AND Content = '<p>What is love?</p>' AND Name = ?"
            )
        );

        // same as above, but use double single quote escape syntax
        $this->assertEquals(
            "SELECT * FROM Table WHERE ID = $1 AND Title = '''' AND Content = '<p>What is love?</p>' AND Name = $2",
            $connector->replacePlaceholders(
                "SELECT * FROM Table WHERE ID = ? AND Title = '''' AND Content = '<p>What is love?</p>' AND Name = ?"
            )
        );
    }

    public static function provideUniqueIndexViolation(): array
    {
        return [
            'violate SingleFieldIndex only' => [
                'fieldsRecordOne' => ['SingleField' => 'Same Value', 'Name' => 'Value1', 'Code' => 'Value1'],
                'fieldsRecordTwo' => ['SingleField' => 'Same Value', 'Name' => 'Value2', 'Code' => 'Value2'],
                'expectedMessage' => 'Cannot create duplicate Unique Index Object with "Single field" set to "Same Value"',
            ],
            'violate MultiFieldIndex only' => [
                'fieldsRecordOne' => ['SingleField' => 'Value1', 'Name' => 'Name Value', 'Code' => 'Code Value'],
                'fieldsRecordTwo' => ['SingleField' => 'Value2', 'Name' => 'Name Value', 'Code' => 'Code Value'],
                'expectedMessage' => 'Cannot create duplicate Unique Index Object - at least one of the following fields need to be changed: Name, Code',
            ],
        ];
    }

    #[DataProvider('provideUniqueIndexViolation')]
    public function testUniqueIndexViolationIsValidationException(
        array $fieldsRecordOne,
        array $fieldsRecordTwo,
        string $expectedMessage
    ): void {
        UniqueIndexObject::create($fieldsRecordOne)->write();
        $record2 = UniqueIndexObject::create($fieldsRecordTwo);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($expectedMessage);
        $record2->write();
    }

    public function testUniqueIndexViolationInsideTransaction(): void
    {
        // After an error inside a transaction, postgres refuses every query until rollback,
        // so the index name has to be worked out without asking the database.
        $conn = DB::get_conn();
        $conn->transactionStart();
        try {
            UniqueIndexObject::create(['SingleField' => 'In Transaction', 'Name' => 'A', 'Code' => 'A'])->write();
            UniqueIndexObject::create(['SingleField' => 'In Transaction', 'Name' => 'B', 'Code' => 'B'])->write();
            $this->fail('Expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('with "Single field" set to "In Transaction"', $e->getMessage());
        } finally {
            $conn->transactionRollback();
        }
    }

    public function testUniqueIndexViolationThrowsDuplicateEntryException(): void
    {
        $table = 'PostgreSQLConnectorTest_UniqueIndexObject';
        $insert = "INSERT INTO \"$table\" (\"ClassName\", \"SingleField\") VALUES (?, ?)";
        DB::prepared_query($insert, [UniqueIndexObject::class, "O'Brien (Bali)"]);
        try {
            DB::prepared_query($insert, [UniqueIndexObject::class, "O'Brien (Bali)"]);
            $this->fail('Expected a DuplicateEntryException');
        } catch (DuplicateEntryException $e) {
            $this->assertSame('SingleFieldIndex', $e->getKeyName());
            $this->assertSame("O'Brien (Bali)", $e->getDuplicatedValue());
            $this->assertStringContainsString('Couldn\'t run query', $e->getMessage());
        }
    }

    public function testOtherErrorsAreGenericDatabaseExceptions(): void
    {
        try {
            DB::query('SELECT * FROM "NoSuchTable_PostgreSQLConnectorTest"');
            $this->fail('Expected a DatabaseException');
        } catch (DatabaseException $e) {
            $this->assertNotInstanceOf(DuplicateEntryException::class, $e);
            $this->assertStringContainsString('NoSuchTable_PostgreSQLConnectorTest', $e->getMessage());
        }
    }

    public function testErrorInLaterStatementOfMultiStatementQuery(): void
    {
        // pg_query() ran every statement in a multi-statement string and reported the first error;
        // make sure that still holds, and that the connection stays usable afterwards.
        $inTransaction = DB::get_conn()->transactionDepth() > 0;
        if ($inTransaction) {
            DB::get_conn()->transactionSavepoint('multistatement');
        }
        try {
            DB::query('SELECT 1; SELECT * FROM "NoSuchTable_PostgreSQLConnectorTest"; SELECT 2');
            $this->fail('Expected a DatabaseException');
        } catch (DatabaseException $e) {
            $this->assertStringContainsString('NoSuchTable_PostgreSQLConnectorTest', $e->getMessage());
        }
        if ($inTransaction) {
            DB::get_conn()->transactionRollback('multistatement');
        }
        $this->assertEquals(3, DB::query('SELECT 1; SELECT 3')->value());
    }
}
