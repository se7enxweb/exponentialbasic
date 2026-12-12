<?php
//
// Connection settings: MySQL Port and MySQLSocket, PostgreSQL connection
// string quoting, and the SQLite database path.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class ConnectionSettingsTest extends TestCase
{
    public function testMySQLConnectParameters()
    {
        $this->assertSame( array( 'db.example', 3308, null ), eZMySQLDB::connectParameters( 'db.example', '3308', 'disabled' ) );
        $this->assertSame( array( 'db.example', 3307, null ), eZMySQLDB::connectParameters( 'db.example:3307', '', '' ) );
        // Port wins over a port written in Server.
        $this->assertSame( array( 'db.example', 3309, null ), eZMySQLDB::connectParameters( 'db.example:3307', '3309', 'disabled' ) );
        $this->assertSame( array( 'localhost', null, '/run/mysqld/mysqld.sock' ), eZMySQLDB::connectParameters( 'localhost', '', '/run/mysqld/mysqld.sock' ) );
        $this->assertSame( array( 'localhost', null, null ), eZMySQLDB::connectParameters( 'localhost', 'none', ' disabled ' ) );
    }

    /*!
      Connects over TCP to the port in site.ini [site] Port, which is not
      the mysqli default.
    */
    public function testMySQLConnectsToConfiguredPort()
    {
        if ( EBTestDatabase::engine() != 'mysql' || EBTestDatabase::env( 'EB_TEST_DB_PORT' ) === '' )
            $this->markTestSkipped( 'needs EB_TEST_DB=mysql and EB_TEST_DB_PORT' );

        $port = (int) EBTestDatabase::env( 'EB_TEST_DB_PORT' );
        $this->assertNotEquals( (int) ini_get( 'mysqli.default_port' ), $port, 'use a port other than mysqli.default_port' );

        $ini = eZINI::instance( 'site.ini' );
        $ini->setVariable( 'site', 'Port', (string) $port );
        $ini->setVariable( 'site', 'MySQLSocket', 'disabled' );
        $db = new eZMySQLDB( '127.0.0.1', EBTestDatabase::env( 'EB_TEST_DB_NAME' ),
                             EBTestDatabase::env( 'EB_TEST_DB_USER' ), EBTestDatabase::env( 'EB_TEST_DB_PASSWORD' ) );
        $rows = array();
        $db->array_query( $rows, "SELECT @@port AS P" );
        $this->assertSame( $port, (int) $rows[0]['P'] );
        $db->close();
    }

    /*!
      Connects through the socket in site.ini [site] MySQLSocket.
    */
    public function testMySQLConnectsThroughConfiguredSocket()
    {
        if ( EBTestDatabase::engine() != 'mysql' || EBTestDatabase::env( 'EB_TEST_DB_SOCKET' ) === '' )
            $this->markTestSkipped( 'needs EB_TEST_DB=mysql and EB_TEST_DB_SOCKET' );

        $ini = eZINI::instance( 'site.ini' );
        $ini->setVariable( 'site', 'Port', '' );
        $ini->setVariable( 'site', 'MySQLSocket', EBTestDatabase::env( 'EB_TEST_DB_SOCKET' ) );
        $db = new eZMySQLDB( 'localhost', EBTestDatabase::env( 'EB_TEST_DB_NAME' ),
                             EBTestDatabase::env( 'EB_TEST_DB_USER' ), EBTestDatabase::env( 'EB_TEST_DB_PASSWORD' ) );
        $rows = array();
        $db->array_query( $rows, "SELECT @@socket AS S" );
        $this->assertSame( EBTestDatabase::env( 'EB_TEST_DB_SOCKET' ), $rows[0]['S'] );
        $this->assertStringContainsString( 'socket', strtolower( mysqli_get_host_info( $db->Database ) ) );
        $db->close();
    }

    public function testPostgreSQLConnectStringQuotesValues()
    {
        // libpq: a value in single quotes, with \' and \\ for a quote and a backslash.
        $this->assertSame( "host=10.0.0.40 port=6432 dbname='site' user='site_user' password='it\\'s a \\\\secret'",
                           eZPostgreSQLDB::connectString( '10.0.0.40 port=6432', 'site', 'site_user', "it's a \\secret" ) );
        $this->assertSame( "host=localhost dbname='a b' user='u' password='p\\'q'",
                           eZPostgreSQLDB::connectString( 'localhost', 'a b', 'u', "p'q" ) );
    }

    public function testSQLiteDatabasePath()
    {
        $dir = EBTestDatabase::tmpDir( 'path' );
        $this->assertSame( "$dir/site.db", eZSQLite3DB::databasePath( "$dir/", 'site.db' ) );
        $this->assertSame( "$dir/site.db", eZSQLite3DB::databasePath( $dir, 'site.db' ) );
        $this->assertSame( ':memory:', eZSQLite3DB::databasePath( $dir, ':memory:' ) );

        // A site that ran on the old joined name keeps its file.
        touch( "{$dir}legacy.db" );
        $this->assertSame( "{$dir}legacy.db", eZSQLite3DB::databasePath( $dir, 'legacy.db' ) );
        unlink( "{$dir}legacy.db" );
    }

    private function openSQLite( $path, $file, $create )
    {
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/../fixtures/sqlite_open.php' ) . ' ' .
                   escapeshellarg( $path ) . ' ' . escapeshellarg( $file ) . ' ' . escapeshellarg( $create ) . ' 2>&1';
        exec( $command, $output, $status );
        return array( $status, implode( "\n", $output ) );
    }

    public function testMissingSQLiteDatabaseIsAnError()
    {
        $dir = EBTestDatabase::tmpDir( 'missing' ) . '/';
        $file = 'absent-' . getmypid() . '.db';
        list( $status, $output ) = $this->openSQLite( $dir, $file, 'disabled' );

        $this->assertSame( 1, $status, $output );
        $this->assertStringContainsString( 'does not exist', $output );
        $this->assertFileDoesNotExist( $dir . $file );

        // A missing directory is not created either.
        list( $status, $output ) = $this->openSQLite( $dir . 'unmounted/', $file, 'disabled' );
        $this->assertSame( 1, $status, $output );
        $this->assertDirectoryDoesNotExist( $dir . 'unmounted' );
    }

    public function testSQLiteDatabaseIsCreatedOnlyInCreateMode()
    {
        $dir = EBTestDatabase::tmpDir( 'create' ) . '/';
        $file = 'new-' . getmypid() . '.db';
        list( $status, $output ) = $this->openSQLite( $dir . 'sub/', $file, 'enabled' );

        $this->assertSame( 0, $status, $output );
        $this->assertStringContainsString( 'OK', $output );
        $this->assertFileExists( $dir . 'sub/' . $file );

        // Once it exists it opens without create mode.
        list( $status, $output ) = $this->openSQLite( $dir . 'sub/', $file, 'disabled' );
        $this->assertSame( 0, $status, $output );

        foreach ( glob( $dir . 'sub/' . $file . '*' ) as $created )
            unlink( $created );
        rmdir( $dir . 'sub' );
    }
}
