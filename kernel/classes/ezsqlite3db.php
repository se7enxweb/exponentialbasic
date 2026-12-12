<?php
//
// $Id: ezsqlite3db.php 9473 2025-08-08 20:20:00Z gb $
//
// Definition of eZSQLite3DB class
//
// Created on: <08-Aug-2025 16:09:31 gb>
//
// This source file is part of Exponential Basic, publishing software.
//
// Copyright (C) 1999-2025 7x and eZ Systems.  All rights reserved.
//
// This program is free software; you can redistribute it and/or
// modify it under the terms of the GNU General Public License
// as published by the Free Software Foundation; either version 2
// of the License, or (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with this program; if not, write to the Free Software
// Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, US
//

//!! eZCommon
//! The eZSQLite3DB class provides database functions.
/*!
  eZSQLite3DB implementes SQLite specific database code.

*/

class eZSQLite3DB
{
    function __construct( $databaseFileName  )
    {
        $this->DB = null;
        $this->Type = 'sqlite';
        $this->DatabaseFileName = $databaseFileName;
        $this->TransactionDepth = 0;

        $ini = eZINI::instance( 'site.ini' );
        // $databaseFilePath = $ini->variable( "site", "DabaseSQLiteFile" );

        // A database file that is not there is an error, not an empty site:
        // a missing or unmounted directory, or a wrong path, must not let the
        // site start on a new, empty database. Only an install sets
        // site.ini [site] DatabaseSQLiteCreate=enabled to have it created.
        $fullPath = eZSQLite3DB::databasePath( $ini->variable( 'site', 'DatabaseSQLitePath' ), $this->DatabaseFileName );
        $create = $ini->hasVariable( 'site', 'DatabaseSQLiteCreate' ) &&
                  $ini->variable( 'site', 'DatabaseSQLiteCreate' ) == 'enabled';
        if ( $fullPath !== ':memory:' && !file_exists( $fullPath ) && !$create )
        {
            eZSQLite3DB::missingDatabase( $fullPath );
        }
        $this->DatabasePath = $fullPath;

        $this->Database = $this->connect( $this->DatabaseFileName );
        $numAttempts = 1;
        while ( $this->Database == false && $numAttempts < 5 )
        {
            sleep(5);
            $this->Database = $this->connect( $this->DatabaseFileName );
            $numAttempts++;
        }

        if ( $this->Database == false )
        {
            // No reason to continue as nothing will work.
            print( "<H1>Couldn't connect to database</H1>Please try again later or inform the system administrator." );
            exit;
        }

        // WAL mode has better control over concurrency.
        // Source: https://www.sqlite.org/wal.html
        // Non-fatal: if WAL PRAGMA fails (e.g., locked by concurrent writers),
        // the database still works in rollback-journal mode.  Calling exit here
        // would abort in-progress downloads and serve an HTML error page instead
        // of the binary file, causing 0-byte or truncated downloads in browsers.
        $this->query( 'PRAGMA journal_mode = wal;' );
    }

    /*!
     \private
     Opens a new connection to a SQLite database and returns the connection
    */
    private function connect( $fileName )
    {
/*
        print( $sql . PHP_EOL . PHP_EOL );

        $backtrace = debug_backtrace();
        $cleanedBackTrace = array();
        foreach ( $backtrace as $call )
        {
            $item = '';
            if ( isset( $call['class'] ) )
            {
                $item .= $call['class'];
            }

            if ( isset( $call['type'] ) )
            {
                $item .= $call['type'];
            }

            $item .= $call['function'] . " in file " . $call['file'] . " line " . $call['line'];

            //$item .= var_export( $call['args'], true );
            $cleanedBacktrace[] = $item;
        }

        print( implode( PHP_EOL, $cleanedBacktrace ) . PHP_EOL . PHP_EOL );
*/
        $connection = false;
        $error = 0;

        $maxAttempts = $this->connectRetryCount() + 1;
        $waitTime = $this->connectRetryWaitTime();
        $numAttempts = 1;

        $ini = eZINI::instance( 'site.ini' );
        $fullPath = eZSQLite3DB::databasePath( $ini->variable( 'site', 'DatabaseSQLitePath' ), $fileName );
        $create = $ini->hasVariable( 'site', 'DatabaseSQLiteCreate' ) &&
                  $ini->variable( 'site', 'DatabaseSQLiteCreate' ) == 'enabled';

        while ( ( $connection == false || $error !== 0 ) && $numAttempts <= $maxAttempts )
        {
            if ( $fullPath !== ':memory:' && !file_exists( $fullPath ) )
            {
                if ( !$create )
                {
                    eZSQLite3DB::missingDatabase( $fullPath );
                }
                $directoryPath = dirname( $fullPath );
                if ( !is_dir( $directoryPath ) )
                    @mkdir( $directoryPath, 0775, true );
            }

            // Without SQLITE3_OPEN_CREATE a missing file is never created here.
            $flags = SQLITE3_OPEN_READWRITE | ( $create ? SQLITE3_OPEN_CREATE : 0 );
            try
            {
                $connection = new SQLite3( $fullPath, $flags );
                $error = $connection->lastErrorCode();
            }
            catch ( \Exception $e )
            {
                $connection = false;
                $error = -1;
                $this->ErrorMessage = $e->getMessage();
            }
            $numAttempts++;
        }

        // var_dump( $error ); echo '<hr>';

        if ( $error !== 0 )
        {
            $this->ErrorNumber = $error;
            if ( $connection )
                $this->ErrorMessage = $connection->lastErrorMsg();
            $connection = false;
            eZDebug::writeError( "Connection error: Couldn't connect to database. Please try again later or inform the system administrator.", "eZSQLite3DB" );
            $this->IsConnected = false;
        }
        else
        {
            // Set busy timeout on the connection object directly — this takes effect
            // immediately, before any PRAGMA statements, so journal_mode=wal and
            // other PRAGMAs won't fail with SQLITE_BUSY under concurrent load.
            $connection->busyTimeout( 30000 );
            $connection->createFunction( 'md5', array( $this, 'md5UDF' ) );
            $this->IsConnected = true;
        }

        return $connection;
    }

    /*!
      \static
      Returns the path of the database file: site.ini [site] DatabaseSQLitePath
      and DatabaseSQLiteFile. A path without a trailing slash gets one; when
      only the old joined form exists ("var/site/db/demo" + "site.db" =
      "var/site/db/demosite.db"), that file is used, as before.
    */
    static function databasePath( $directoryPath, $fileName )
    {
        if ( $fileName == ':memory:' )
            return $fileName;

        $directoryPath = (string) $directoryPath;
        if ( $directoryPath === '' || substr( $directoryPath, -1 ) === '/' )
            return $directoryPath . $fileName;

        $path = $directoryPath . '/' . $fileName;
        $legacyPath = $directoryPath . $fileName;
        if ( !file_exists( $path ) && file_exists( $legacyPath ) )
            return $legacyPath;
        return $path;
    }

    /*!
      \static
      Ends the request because the database file does not exist. The full
      path is written to the PHP error log and shown on the command line,
      never to a web visitor.
    */
    static function missingDatabase( $fullPath )
    {
        $message = "Exponential Basic: the SQLite database file \"$fullPath\" does not exist. " .
                   "Check site.ini [site] DatabaseSQLitePath and DatabaseSQLiteFile, and that the directory is mounted. " .
                   "To create a new, empty database on purpose (installation only), set DatabaseSQLiteCreate=enabled.";
        error_log( $message );

        if ( PHP_SAPI == 'cli' )
        {
            fwrite( STDERR, $message . "\n" );
            exit( 1 );
        }

        if ( !headers_sent() )
        {
            header( ( $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1' ) . ' 503 Service Unavailable', true, 503 );
            header( 'Retry-After: 60' );
            header( 'Cache-Control: no-store' );
        }
        print( "<H1>Database not available</H1>The site database could not be found. Please try again later or inform the system administrator." );
        exit;
    }

    /*!
      Returns the driver type.
    */
    function isA()
    {
        return "sqlite";
    }

    function error()
    {
        return $this->Database->lastErrorMsg();
    }

    /*!
      Execute a query on the global MySQL database link.  If it returns an error,
      the script is halted and the attempted SQL query and MySQL error message are printed.
    */
    function query( $sql, $print=false, $debug=false )
    {
        $GLOBALS['_db_query_count'] = ( $GLOBALS['_db_query_count'] ?? 0 ) + 1;
        $_t = hrtime( true );

        // Use @ to suppress E_WARNING from SQLite3::exec() when the database is
        // locked — the extension emits the warning before returning false, which
        // would print raw text into the HTML response.  We handle the error below.
        // For SQLITE_BUSY (5) / SQLITE_LOCKED (6) we also do a short PHP-level
        // retry loop as a safety net beyond busyTimeout().
        $maxRetries = 5;
        $attempt    = 0;
        do {
            $result   = @$this->Database->exec( $sql );
            $errCode  = $result === false ? $this->Database->lastErrorCode() : 0;
            $isBusy   = ( $errCode === 5 || $errCode === 6 );  // SQLITE_BUSY / SQLITE_LOCKED
            if ( $isBusy && $attempt < $maxRetries )
                usleep( 100000 * ( $attempt + 1 ) );  // 100 ms, 200 ms, 300 ms …
            $attempt++;
        } while ( $isBusy && $attempt <= $maxRetries );

        $GLOBALS['_db_query_ms'] = ( $GLOBALS['_db_query_ms'] ?? 0.0 ) + ( hrtime( true ) - $_t ) / 1e6;

        // Cache debug flags statically so we don't call eZINI on every query
        static $debugOutput = null, $debugDatabaseTransactions = null;
        if ( $debugOutput === null )
        {
            $ini = eZINI::instance( 'site.ini' );
            $debugOutput              = $ini->variable( 'site', 'DebugOutput' ) == 'enabled';
            $debugDatabaseTransactions = $ini->variable( 'site', 'DebugDatabaseTransactions' ) == 'enabled';
        }
        $debug = $debugOutput;

        if ( $result === false )
        {
            $errorNum = $this->Database->lastErrorCode();
            $errorMsg = $this->Database->lastErrorMsg();
            
            if ( $debugDatabaseTransactions )
            {
                echo "<hr>";
                var_dump( $errorNum, $errorMsg );
                echo "<hr>";
                echo $sql;
                echo "<hr>";   
            }
        }
        else
        {
            $errorNum = 0;
            $errorMsg = '';
            if ( $debug && $debugDatabaseTransactions )
            {
                echo "<hr> Last: <br>";
                echo $sql;
                echo "<hr>";
            }
        }

        if ( $print )
        {
            if ( $debug )
            {
                print( $sql . "<hr>");
            }
        }

        if ( $result == true )
        {
            return $result;
        }
        else
        {
            $this->unlock();
            $this->Error = "<code>" . htmlentities( $sql ) . "</code><br>\n<b>" . htmlentities($this->error( $this->Database)) . "</b>\n" ;
            if ( $debug )
            {
                print( "<b>MySQL Query Error</b>: " . htmlentities( $sql ) . "<br><b> Error number:</b>" . $errorNum . "<br><b> Error message:</b> ". $errorMsg ."<br>" );
            }
            return false;
        }
    }

    /*!
      Executes a SELECT query that returns multiple rows and puts the results into the passed
      array as an indexed associative array.  The array is cleared first.  The results start with
      the array start at 0, and the number of results can be found with the count() function.
      The minimum and maximum expected rows can be set by supplying $min and $max,
      default is to allow zero or more rows.
      If a string is supplied to $column it is used for extracting a specific column from the
      query into the resulting array, this is useful when you just want one column from
      the query and don't want to iterate over it afterwards to extract the column.
    */
    function array_query( &$array, $sql, $min = 0, $max = -1, $column = false )
    {
        $array = array();
        $results = $this->array_query_append( $array, $sql, $min, $max, $column );
        return $array;
    }

    /*!
      Same as array_query() but expects to recieve 1 row only (no array), no more no less.
      $column is the same as in array_query().
    */
    function query_single( &$row, $sql, $column = false )
    {
        $array = array();
        $ret = $this->array_query_append( $array, $sql, 1, 1, $column );
        if ( isset( $array[0] ) )
            $row = $array[0];
        else
            $row = "";
        return $row;
    }

    /*!
      Differs from the above function only by not creating av empty array,
      but simply appends to the array passed as an argument.
     */
    function array_query_append( &$array, $sql, $min = 0, $max = -1, $column = false )
    {
        $limit = -1;
        $offset = 0;
        $retArray = array();
        // echo $sql . "<hr><hr>";
        // check for array parameters
        if ( is_array( $min ) )
        {
            $params = $min;

            if ( isset( $params["Limit"] ) and is_numeric( $params["Limit"] ) )
            {
                $limit = $params["Limit"];
            }

            if ( isset( $params["Offset"] ) and is_numeric( $params["Offset"] ) )
            {
                $offset = $params["Offset"];
            }
        }

        if ( $limit != -1 )
        {
            $sql .= $this->limitSQL( $limit, $offset );
        }
        $GLOBALS['_db_query_count'] = ( $GLOBALS['_db_query_count'] ?? 0 ) + 1;
        $_t = hrtime( true );
        $results = $this->Database->query( $sql );
        $GLOBALS['_db_query_ms'] = ( $GLOBALS['_db_query_ms'] ?? 0.0 ) + ( hrtime( true ) - $_t ) / 1e6;

        if ( $results == false )
        {
            $this->Error = $this->Database->lastErrorCode();
            // print( $this->Error );
            // eZPBLog::writeWarning( $this->Error );
            // return false;
        }

        $offset = count( $array );
        if ( $results || is_array( $results ) && count( $results ) > 0 )
        {
            $i = 0;
            while ( $row = $results->fetchArray( SQLITE3_ASSOC ) )
            {
                // eZDebug::accumulatorStart( 'sqlite3_loop', 'sqlite3_total', 'Looping result' );

                // SQLite sometimes gives back column names prefixed with the table name
                // we need to transform the row so that there are no table names
                $transformedRow = array();
                foreach ( $row as $identifier => $value )
                {
                    if ( strpos( $identifier, '.' ) !== false )
                    {
                        $parts = explode( '.', $identifier );
                        $newIdentifier = array_pop( $parts );
                    }
                    else
                    {
                        $newIdentifier = $identifier;
                    }

                    $transformedRow[$newIdentifier] = $value;
                }

                $array[$i + $offset] = is_string( $column ) ? $transformedRow[$column] : $transformedRow;
                $i++;
                // eZDebug::accumulatorStop( 'sqlite3_loop' );
            }
            // $results->finalize();

            if ( count( $array ) < $min )
            {
                $this->Error = "<code>" . htmlentities( $sql ) . "</code><br>\n<b>" .
                                        htmlentities( "Received " . count( $array ) . " rows, minimum is " . (int) $min ) . "</b>\n" ;
            }
            if ( $max >= 0 )
            {
                if ( count( $array ) > $max )
                {
                    $this->Error = "<code>" . htmlentities( $sql ) . "</code><br>\n<b>" .
                                            htmlentities( "Received " . count( $array ) . " rows, maximum is $max" ) . "</b>\n" ;
                }
            }
        }

        // var_dump($array); echo "<HR>";echo "<HR>";
        //die('this solution suffers from the same problem.');
        return $array;
    }


    function dateToNative( &$date )
    {
        $ret = false;
        if ( is_a( $date, "eZDate" ) )
        {
            $ret = $date->year() . "-" . eZDate::addZero( $date->month() ) . "-" . eZDate::addZero( $date->day() );
        }
        else
            print( "Wrong date type, must be an eZDate object." );

        return $ret;
    }

    /*!
      Locks a table
    */
    function lock( $table )
    {
        //$this->query( "BEGIN IMMEDIATE TRANSACTION;" );
    }

    /*!
      Releases table locks.
    */
    function unlock()
    {
        //$this->query( "UNLOCK TABLES" );
    }

    /*!
      Starts a new transaction.
    */
    function begin()
    {
        if ( $this->TransactionDepth === 0 )
            $this->query( "BEGIN TRANSACTION;" );
        $this->TransactionDepth++;
    }

    /*!
      Commits the transaction.
    */
    function commit()
    {
        if ( $this->TransactionDepth > 0 )
            $this->TransactionDepth--;
        if ( $this->TransactionDepth === 0 )
            $this->query( "COMMIT;" );
    }

    /*!
      Cancels the transaction.
    */
    function rollback()
    {
        $this->TransactionDepth = 0;
        $this->query( "ROLLBACK;" );
    }

    /*!
      Returns the next value which can be used as a unique index value.

      Remeber to lock the table before using this function and inserting the value.
    */
    function insertID()
    {
        return $this->Database->lastInsertRowID();
    }

    function nextID( $table, $field="ID" )
    {
        $results = array();
        $query = "SELECT max($field) as ID FROM $table Order BY $field DESC LIMIT 1";
        $result = $this->array_query( $results, $query );

        $id = null;
        if ( !is_bool( $result ) )
        {
            if ( !$this->Database->changes() == 0 )
            {
                // $array = $result->fetchArray( SQLITE3_ASSOC );
                // $id = $array[0];
                // $id++;

                $array = $result[0];
                $id = $array["ID"] + 1;
            }
            else
            {
                $array = $result[0];
                $id = $array["ID"] + 1;
            }
        }
        return $id;
    }

    /*!
      Returns the LIMIT clause for $limit rows starting at row $offset,
      in the form SQLite, MySQL and PostgreSQL all accept.
    */
    function limitSQL( $limit, $offset = 0 )
    {
        return " LIMIT " . max( 0, (int) $limit ) . " OFFSET " . max( 0, (int) $offset ) . " ";
    }

    /*!
      Will escape a string so it's ready to be inserted in the database.
    */
    function escapeString( $str )
    {
        if( is_null( $str ) )
            return false;
        return $this->Database->escapeString( $str );
    }

    /*!
      \static
      Will just return the field name.
    */
    function fieldName( $str )
    {
        return $str;
    }

    /*!
      Will close the database connection.
    */
    function close()
    {
        $this->Database->close();
    }

    function printConnection()
    {
        print "DatabaseFile: " . $this->Server . "<br>\n";
        print "Database: " . $this->DB . "<br>\n";
        print "Username: " . $this->User . "<br>\n";
        print "Password: " . $this->Password . "<br>\n";
    }

    function counter()
    {
        return $this->Counter;
    }

    function md5( $str )
    {
        return " MD5( $str ) ";
    }

    function md5UDF( $str )
    {
        return md5( $str );
    }

    /**
     * Returns the number of times the db handler should try to reconnect if it fails.
     *
     * @return int
     */
    function connectRetryCount()
    {
        return $this->ConnectRetries;
    }

    /**
     * Returns the number of seconds the db handler should wait before rereconnecting.
     *
     * @return int
     */
    function connectRetryWaitTime()
    {
        return 3;
    }

    var $Server;
    var $DB;
    var $User;
    var $Password;
    var $Database;
    var $Error;
    var $Counter;
    var $DatabaseFileName;
    var $DatabaseSQLitePath;
    var $DatabasePath;
    var $ErrorNumber;
    var $ErrorMessage;
    var $IsConnected;
    var $ConnectRetries;
    var $TransactionDepth = 0;
    public $Type;

}

?>