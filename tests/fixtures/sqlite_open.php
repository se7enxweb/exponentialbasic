<?php
//
// Opens an SQLite database through eZSQLite3DB in a process of its own, so
// a test can see the exit code and message of a missing database.
//
// Usage: php tests/fixtures/sqlite_open.php <DatabaseSQLitePath> <DatabaseSQLiteFile> <DatabaseSQLiteCreate>
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

chdir( dirname( __DIR__, 2 ) );
error_reporting( E_ALL );
// The message under test goes to STDERR; keep the PHP error log out of it.
ini_set( 'error_log', dirname( __DIR__, 2 ) . '/var/tmp/ebtest-error.log' );
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require_once dirname( __DIR__, 2 ) . '/autoload.php';

$ini = eZINI::instance( 'site.ini' );
$ini->setVariable( 'site', 'DatabaseImplementation', 'sqlite' );
$ini->setVariable( 'site', 'DatabaseSQLitePath', $argv[1] );
$ini->setVariable( 'site', 'DatabaseSQLiteFile', $argv[2] );
$ini->setVariable( 'site', 'DatabaseSQLiteCreate', $argv[3] );

$db = eZDB::globalDatabase();
$rows = array();
$db->array_query( $rows, "SELECT 1 AS One" );
echo ( isset( $rows[0]['One'] ) && $rows[0]['One'] == 1 ) ? "OK\n" : "FAILED\n";
$db->close();
exit( 0 );
