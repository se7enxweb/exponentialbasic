<?php
//
// Empty strings where a number is expected: MySQL in strict mode (the
// default of MySQL 5.7+ and MariaDB 10.2+) refuses them, PostgreSQL always
// does. The kernel casts what it writes into numeric columns, and the
// drivers store 0 for what is left, as MySQL without strict mode did.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class EmptyNumberTest extends TestCase
{
    private $db;
    private $createdHitTable = false;

    protected function setUp(): void
    {
        $this->db = EBTestDatabase::connect();
        $this->db->query( "DROP TABLE IF EXISTS ebtest_number" );
        $this->assertNotFalse( $this->db->query( "CREATE TABLE ebtest_number ( ID int NOT NULL, Num int DEFAULT 0, Price decimal(10,2) DEFAULT 0, PRIMARY KEY (ID) )" ) );
    }

    protected function tearDown(): void
    {
        $this->db->query( "DROP TABLE IF EXISTS ebtest_number" );
        if ( $this->createdHitTable )
            $this->db->query( "DROP TABLE IF EXISTS eZLink_Hit" );
    }

    private function value( $column, $id = 1 )
    {
        $rows = array();
        $this->db->array_query( $rows, "SELECT $column AS V FROM ebtest_number WHERE ID=$id" );
        $this->assertCount( 1, $rows );
        return $rows[0][$this->db->fieldName( "V" )];
    }

    public function testEmptyStringInsertedIntoNumbersIsZero()
    {
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_number ( ID, Num, Price ) VALUES ( 1, '', '' )" ) );
        $this->assertEquals( 0, (int) $this->value( "Num" ) );
        $this->assertEquals( 0, (float) $this->value( "Price" ) );
    }

    public function testEmptyStringUpdatedIntoNumbersIsZero()
    {
        $this->db->query( "INSERT INTO ebtest_number ( ID, Num, Price ) VALUES ( 1, 5, 2.5 )" );
        $this->assertNotFalse( $this->db->query( "UPDATE ebtest_number SET Num='', Price='' WHERE ID='1'" ) );
        $this->assertEquals( 0, (int) $this->value( "Num" ) );
        $this->assertEquals( 0, (float) $this->value( "Price" ) );
    }

    public function testInsideATransaction()
    {
        $this->db->begin();
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_number ( ID, Num ) VALUES ( 1, '' )" ) );
        $this->assertNotFalse( $this->db->query( "INSERT INTO ebtest_number ( ID, Num ) VALUES ( 2, 7 )" ) );
        $this->db->commit();
        $this->assertEquals( 0, (int) $this->value( "Num", 1 ) );
        $this->assertEquals( 7, (int) $this->value( "Num", 2 ) );
    }

    /*!
      Strict mode stays on for everything else, and other bad values still
      fail.
    */
    public function testMySQLKeepsStrictModeForOtherStatements()
    {
        if ( EBTestDatabase::engine() != 'mysql' )
            $this->markTestSkipped( 'MySQL only' );

        $rows = array();
        $this->db->array_query( $rows, "SELECT @@SESSION.sql_mode AS M" );
        $before = $rows[0]['M'];
        if ( strpos( $before, 'STRICT_' ) === false )
            $this->markTestSkipped( 'the test server does not run in strict mode' );

        $this->db->query( "INSERT INTO ebtest_number ( ID, Num ) VALUES ( 1, '' )" );
        $rows = array();
        $this->db->array_query( $rows, "SELECT @@SESSION.sql_mode AS M" );
        $this->assertSame( $before, $rows[0]['M'] );

        $failed = false;
        try
        {
            $failed = $this->db->query( "INSERT INTO ebtest_number ( ID, Num ) VALUES ( 2, 'abc' )" ) === false;
        }
        catch ( \mysqli_sql_exception $e )
        {
            $failed = true;
        }
        $this->assertTrue( $failed, "'abc' must still be refused for an integer column" );
    }

    /*!
      The link hit that gave a 500 on MySQL in strict mode: a hit without a
      link ID is stored with Link 0.
    */
    public function testLinkHitWithoutLinkIsStored()
    {
        $rows = array();
        try
        {
            @$this->db->array_query( $rows, "SELECT COUNT(*) AS C FROM eZLink_Hit" );
            $exists = is_array( $rows ) && count( $rows ) > 0;
        }
        catch ( \Throwable $e )
        {
            $exists = false;
        }
        if ( !$exists )
        {
            $this->db->query( "CREATE TABLE eZLink_Hit ( ID int NOT NULL, Link int DEFAULT NULL, Time int NOT NULL DEFAULT 0, RemoteIP varchar(15) DEFAULT NULL, PRIMARY KEY (ID) )" );
            $this->createdHitTable = true;
        }

        $hit = new eZHit();
        $hit->Link = '';
        $hit->RemoteIP = '10.0.0.1';
        $hit->store();

        $rows = array();
        $this->db->array_query( $rows, "SELECT Link, RemoteIP FROM eZLink_Hit WHERE RemoteIP='10.0.0.1'" );
        $this->assertNotEmpty( $rows );
        $this->assertSame( 0, (int) $rows[0][$this->db->fieldName( "Link" )] );
        $this->db->query( "DELETE FROM eZLink_Hit WHERE RemoteIP='10.0.0.1'" );
    }

    /*!
      No module writes a PHP variable as '$value' into a numeric column
      without casting it (column types from kernel/<module>/sql/mysql/).
    */
    public function testModulesCastValuesForNumericColumns()
    {
        $types = array();
        foreach ( glob( 'kernel/*/sql/mysql/*.sql' ) as $file )
        {
            preg_match_all( '/CREATE TABLE\s+`?(\w+)`?\s*\((.*?)\n\);/s', file_get_contents( $file ), $tables, PREG_SET_ORDER );
            foreach ( $tables as $table )
            {
                foreach ( explode( "\n", $table[2] ) as $line )
                {
                    if ( preg_match( '/^\s*`?(\w+)`?\s+(\w+)/', $line, $m ) && !in_array( strtoupper( $m[1] ), array( 'PRIMARY', 'KEY', 'UNIQUE', 'INDEX' ) ) )
                        $types[strtolower( $table[1] )][strtolower( $m[1] )] = strtolower( $m[2] );
                }
            }
        }
        $numeric = array( 'int', 'tinyint', 'smallint', 'mediumint', 'bigint', 'float', 'double', 'decimal', 'real' );
        $variable = '/^\'\$(this->)?[A-Za-z_]\w*\'$/';

        $offenders = array();
        $files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( 'kernel', FilesystemIterator::SKIP_DOTS ) );
        foreach ( $files as $file )
        {
            $path = str_replace( '\\', '/', $file->getPathname() );
            if ( substr( $path, -4 ) !== '.php' || strpos( $path, 'kernel/private/' ) === 0 )
                continue;
            $source = file_get_contents( $path );

            preg_match_all( '/INSERT\s+INTO\s+(\w+)\s*\(([^)]*)\)\s*VALUES\s*\((.*?)\)\s*"/si', $source, $inserts, PREG_SET_ORDER );
            foreach ( $inserts as $insert )
            {
                $table = strtolower( $insert[1] );
                if ( !isset( $types[$table] ) )
                    continue;
                $columns = array_map( function( $c ) { return strtolower( trim( $c, " \t\r\n`" ) ); }, explode( ',', $insert[2] ) );
                $values = array_map( 'trim', preg_split( "/,(?=(?:[^']*'[^']*')*[^']*$)/", $insert[3] ) );
                if ( count( $columns ) != count( $values ) )
                    continue;
                foreach ( $columns as $i => $column )
                {
                    if ( in_array( $types[$table][$column] ?? '', $numeric ) && preg_match( $variable, $values[$i] ) )
                        $offenders[] = "$path: INSERT $table.$column = {$values[$i]}";
                }
            }

            preg_match_all( '/UPDATE\s+(\w+)\s+SET\s+(.*?)(?=WHERE|")/si', $source, $updates, PREG_SET_ORDER );
            foreach ( $updates as $update )
            {
                $table = strtolower( $update[1] );
                if ( !isset( $types[$table] ) )
                    continue;
                preg_match_all( '/\b(\w+)\s*=\s*(\'\$(?:this->)?[A-Za-z_]\w*\')/', $update[2], $pairs, PREG_SET_ORDER );
                foreach ( $pairs as $pair )
                {
                    if ( in_array( $types[$table][strtolower( $pair[1] )] ?? '', $numeric ) )
                        $offenders[] = "$path: UPDATE $table.{$pair[1]} = {$pair[2]}";
                }
            }
        }
        $this->assertSame( array(), $offenders );
    }
}
