<?php
//
// Connects the tests to the database engine named by EB_TEST_DB.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

class EBTestDatabase
{
    /*!
      The engine under test: sqlite (default), mysql or postgresql.
    */
    static function engine()
    {
        $engine = getenv( 'EB_TEST_DB' );
        return $engine ? $engine : 'sqlite';
    }

    static function env( $name, $default = '' )
    {
        $value = getenv( $name );
        return $value === false ? $default : $value;
    }

    /*!
      Directory for files the tests write; created when missing.
    */
    static function tmpDir( $sub = '' )
    {
        $dir = 'var/tmp/ebtest' . ( $sub !== '' ? '/' . $sub : '' );
        if ( !is_dir( $dir ) )
            mkdir( $dir, 0775, true );
        return $dir;
    }

    /*!
      Sets site.ini for the engine and returns a new global connection.
    */
    static function connect()
    {
        $ini = eZINI::instance( 'site.ini' );
        $engine = self::engine();
        $ini->setVariable( 'site', 'DatabaseImplementation', $engine );

        switch ( $engine )
        {
            case 'sqlite':
            {
                $dir = self::tmpDir( 'sqlite' ) . '/';
                $ini->setVariable( 'site', 'DatabaseSQLitePath', $dir );
                $ini->setVariable( 'site', 'DatabaseSQLiteFile', 'test.db' );
                $ini->setVariable( 'site', 'DatabaseSQLiteCreate', 'enabled' );
            } break;

            case 'mysql':
            case 'postgresql':
            {
                $ini->setVariable( 'site', 'Server', self::env( 'EB_TEST_DB_SERVER', '127.0.0.1' ) );
                $ini->setVariable( 'site', 'Port', self::env( 'EB_TEST_DB_PORT', '' ) );
                $ini->setVariable( 'site', 'MySQLSocket', self::env( 'EB_TEST_DB_SOCKET', 'disabled' ) );
                $ini->setVariable( 'site', 'Database', self::env( 'EB_TEST_DB_NAME' ) );
                $ini->setVariable( 'site', 'User', self::env( 'EB_TEST_DB_USER' ) );
                $ini->setVariable( 'site', 'Password', self::env( 'EB_TEST_DB_PASSWORD' ) );
            } break;
        }

        $GLOBALS['eZDB'] = null;
        return eZDB::globalDatabase();
    }
}
