<?php
//
// Escaping and paging through the database driver, on the engine named by
// EB_TEST_DB (sqlite, mysql or postgresql).
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class DatabaseDriverTest extends TestCase
{
    private $db;

    protected function setUp(): void
    {
        $this->db = EBTestDatabase::connect();
        $this->db->query( "DROP TABLE IF EXISTS ebtest_value" );
        $this->assertNotFalse( $this->db->query( "CREATE TABLE ebtest_value ( ID int NOT NULL, Value text, PRIMARY KEY (ID) )" ) );
    }

    protected function tearDown(): void
    {
        $this->db->query( "DROP TABLE IF EXISTS ebtest_value" );
    }

    public static function values()
    {
        return array(
            'apostrophe'          => array( "O'Reilly" ),
            'two apostrophes'     => array( "it's Bob's" ),
            'double quotes'       => array( 'say "hello"' ),
            'backslash'           => array( 'C:\\new\\table' ),
            'backslash and quote' => array( "it\\'s" ),
            'trailing backslash'  => array( 'end\\' ),
            'newlines'            => array( "line one\nline two\r\n" ),
            'utf-8'               => array( "Blåbærsyltetøy – ok" ),
        );
    }

    /**
     * @dataProvider values
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('values')]
    public function testEscapedValueIsStoredUnchanged( $value )
    {
        $escaped = $this->db->escapeString( $value );
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_value ( ID, Value ) VALUES ( 1, '$escaped' )" ),
                               "INSERT failed for " . var_export( $value, true ) );

        $rows = array();
        $this->db->array_query( $rows, "SELECT Value FROM ebtest_value WHERE ID=1" );
        $this->assertCount( 1, $rows );
        $this->assertSame( $value, $rows[0][$this->db->fieldName( "Value" )] );

        // The escaped value also finds the row again.
        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM ebtest_value WHERE Value='$escaped'" );
        $this->assertCount( 1, $rows );
    }

    private function fillRows( $count )
    {
        for ( $i = 1; $i <= $count; $i++ )
            $this->db->query( "INSERT INTO ebtest_value ( ID, Value ) VALUES ( $i, 'row $i' )" );
    }

    private function ids( $rows )
    {
        $field = $this->db->fieldName( "ID" );
        return array_map( function( $row ) use ( $field ) { return (int) $row[$field]; }, $rows );
    }

    public function testLimitAndOffsetParameters()
    {
        $this->fillRows( 10 );
        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM ebtest_value ORDER BY ID", array( "Limit" => 3, "Offset" => 4 ) );
        $this->assertSame( array( 5, 6, 7 ), $this->ids( $rows ) );
    }

    public function testLimitSQL()
    {
        $this->fillRows( 10 );
        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM ebtest_value ORDER BY ID" . $this->db->limitSQL( 2, 8 ) );
        $this->assertSame( array( 9, 10 ), $this->ids( $rows ) );

        $rows = array();
        $this->db->array_query( $rows, "SELECT ID FROM ebtest_value ORDER BY ID" . $this->db->limitSQL( "3", "0" ) );
        $this->assertSame( array( 1, 2, 3 ), $this->ids( $rows ) );
    }

    public function testLimitSQLCastsToIntegers()
    {
        $this->assertSame( " LIMIT 5 OFFSET 0 ", $this->db->limitSQL( "5; DROP TABLE x", "-3" ) );
    }

    /*!
      No module builds the MySQL-only "LIMIT offset, count" itself; paging goes
      through the driver's limitSQL().
    */
    public function testNoMySQLOnlyLimitSyntaxInModules()
    {
        $offenders = array();
        $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( 'kernel', FilesystemIterator::SKIP_DOTS ) );
        foreach ( $iterator as $file )
        {
            $path = str_replace( '\\', '/', $file->getPathname() );
            if ( substr( $path, -4 ) !== '.php' )
                continue;
            // The MongoDB driver translates this form itself; the cluster
            // file handlers are MySQL-only by design.
            if ( preg_match( '#kernel/classes/ezmongodb\.php$|/clusterfilehandlers/#', $path ) )
                continue;
            foreach ( file( $path ) as $number => $line )
            {
                if ( preg_match( '/LIMIT\s+\$\w+\s*,\s*\$\w+/', $line ) )
                    $offenders[] = $path . ':' . ( $number + 1 );
            }
        }
        $this->assertSame( array(), $offenders );
    }

    /*!
      A module paging query runs on the engine (the table comes from the
      module's schema, created here when the test database has none).
    */
    public function testModulePagingQueryRuns()
    {
        $this->db->query( "DROP TABLE IF EXISTS ebtest_formdict" );
        $this->db->query( "CREATE TABLE ebtest_formdict ( ID int NOT NULL, PRIMARY KEY (ID) )" );
        for ( $i = 1; $i <= 5; $i++ )
            $this->db->query( "INSERT INTO ebtest_formdict ( ID ) VALUES ( $i )" );

        $rows = array();
        $this->db->array_query( $rows, "SELECT ID
                                        FROM ebtest_formdict
                                        ORDER BY ID" . $this->db->limitSQL( 2, 3 ) );
        $this->assertSame( array( 4, 5 ), $this->ids( $rows ) );
        $this->db->query( "DROP TABLE IF EXISTS ebtest_formdict" );
    }

    /*!
      MySQL reads '' as 0 where a number is expected, and the kernel relies
      on it (WHERE ID=''); the PostgreSQL driver does the same.
    */
    public function testEmptyStringComparedWithNumber()
    {
        $this->fillRows( 3 );
        $rows = array();
        $result = $this->db->array_query( $rows, "SELECT ID FROM ebtest_value WHERE ID='' AND Value<>''" );
        $this->assertNotFalse( $result );
        $this->assertSame( array(), $rows );
    }

    public function testEmptyStringAsNumberInsideTransaction()
    {
        if ( EBTestDatabase::engine() != 'postgresql' )
            $this->markTestSkipped( 'PostgreSQL only' );

        $this->db->begin();
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_value ( ID, Value ) VALUES ( '', 'it''s empty' )" ) );
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_value ( ID, Value ) VALUES ( 7, '' )" ) );
        $this->db->commit();

        $rows = array();
        $this->db->array_query( $rows, "SELECT ID, Value FROM ebtest_value ORDER BY ID" );
        $this->assertSame( array( 0, 7 ), $this->ids( $rows ) );
        $this->assertSame( "it's empty", $rows[0][$this->db->fieldName( "Value" )] );
        $this->assertSame( "", $rows[1][$this->db->fieldName( "Value" )] );
    }

    public function testReplaceEmptyLiteralAt()
    {
        $sql = "SELECT * FROM T WHERE Name='' AND ID=''";
        $this->assertSame( "SELECT * FROM T WHERE Name='' AND ID='0'", eZPostgreSQLDB::replaceEmptyLiteralAt( $sql, 38 ) );
        $this->assertFalse( eZPostgreSQLDB::replaceEmptyLiteralAt( $sql, 5 ) );
        // Positions count characters, not bytes.
        $this->assertSame( "SELECT 'ø' WHERE ID='0'", eZPostgreSQLDB::replaceEmptyLiteralAt( "SELECT 'ø' WHERE ID=''", 21 ) );
        // '' inside a literal such as 'it''s' is never touched.
        $this->assertFalse( eZPostgreSQLDB::replaceEmptyLiteralAt( "SELECT 'it''s'", 11 ) );
    }
}
