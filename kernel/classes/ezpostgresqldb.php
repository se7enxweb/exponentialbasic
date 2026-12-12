<?php
// 
// $Id: ezpostgresqldb.php 9173 2002-02-07 11:23:42Z bf $
//
// Definition of eZPostgreSQLLDB class
//
// Created on: <19-Jun-2001 16:09:31 bf>
//
// This source file is part of Exponential Basic, publishing software.
//
// Copyright (C) 1999-2001 eZ Systems.  All rights reserved.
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
//! The eZPostgreSQLDB class provides database functions.
/*!
  eZPostgreSQLDB implementes PostgreSQLDB specific database code.   
*/

class eZPostgreSQLDB
{
    function __construct( $server, $db, $user, $password  )
    {
        $this->INI = eZINI::instance( "site.ini" );
        $connectString = eZPostgreSQLDB::connectString( $server, $db, $user, $password );
        if ( $this->INI->variable( "site", "DebugOutput" ) == "enabled")
        {
            $this->Database = pg_pconnect( $connectString );
            if ( !$this->Database )
                print( "PostgreSQL error: could not connect to database." );
        }
        else
        {
            $this->Database = @pg_pconnect( $connectString );
        }

        if ( $this->Database )
        {
            // A persistent connection can come back from an earlier request
            // in a failed or still open transaction; start from a clean one.
            if ( pg_transaction_status( $this->Database ) != PGSQL_TRANSACTION_IDLE )
                @pg_query( $this->Database, "ROLLBACK" );
        }
    }

    /*!
      \static
      Builds the libpq connection string. Server is passed as it is, so it
      may carry more keywords ("10.0.0.40 port=6432"); the database name, user
      and password are quoted, so they may contain spaces or quotes.
    */
    static function connectString( $server, $db, $user, $password )
    {
        $quote = function( $value )
        {
            return "'" . str_replace( array( "\\", "'" ), array( "\\\\", "\\'" ), (string) $value ) . "'";
        };
        return "host=$server dbname=" . $quote( $db ) . " user=" . $quote( $user ) . " password=" . $quote( $password );
    }

    /*!
      Returns the driver type.
    */
    function isA()
    {
        return "postgresql";
    }

    function query( $sql )
    {
        $result = false;
        if ( $this->Database )
        {
            $GLOBALS['_db_query_count'] = ( $GLOBALS['_db_query_count'] ?? 0 ) + 1;
            $_t = hrtime( true );
            $error = "";
            $result = $this->execute( $sql, $error );
            $GLOBALS['_db_query_ms'] = ( $GLOBALS['_db_query_ms'] ?? 0.0 ) + ( hrtime( true ) - $_t ) / 1e6;

            if ( !$result )
            {
                $this->Error = "<code>" . htmlentities( $sql ) . "</code><br>\n<b>" .
                               htmlentities( $error ) . "</b>\n";
                if ( $this->INI->variable( "site", "DebugOutput" ) == "enabled" )
                {
                    print( "PostgreSQL error: error executing query: $sql " . $error );
                }
            }
        }

        return $result;
    }

    /*!
      \private
      Runs one statement and returns its result, or false with $error set.

      The kernel was written for MySQL, which reads an empty string as 0 where
      a number is expected (WHERE ID='', VALUES ( '', ... ) for an integer
      column). PostgreSQL refuses that statement. When it does, the empty
      string PostgreSQL points at is replaced by '0' and the statement is run
      again; text columns compared with '' are left as they are. Inside a
      transaction such a statement runs under a savepoint, so the refusal does
      not abort the transaction.
    */
    private function execute( $sql, &$error )
    {
        $mayRetry = strpos( $sql, "''" ) !== false;
        $savepoint = $mayRetry && pg_transaction_status( $this->Database ) == PGSQL_TRANSACTION_INTRANS;

        for ( $attempt = 0; ; $attempt++ )
        {
            if ( $savepoint )
                @pg_query( $this->Database, "SAVEPOINT ezpb_statement" );

            if ( !@pg_send_query( $this->Database, $sql ) )
            {
                $error = pg_last_error( $this->Database );
                return false;
            }
            $result = pg_get_result( $this->Database );
            while ( ( $more = pg_get_result( $this->Database ) ) !== false )
                $result = $more;

            $status = $result ? pg_result_status( $result ) : PGSQL_FATAL_ERROR;
            if ( $status == PGSQL_COMMAND_OK || $status == PGSQL_TUPLES_OK )
            {
                if ( $savepoint )
                    @pg_query( $this->Database, "RELEASE SAVEPOINT ezpb_statement" );
                return $result;
            }

            $error = $result ? (string) pg_result_error( $result ) : pg_last_error( $this->Database );
            if ( $savepoint )
                @pg_query( $this->Database, "ROLLBACK TO SAVEPOINT ezpb_statement" );

            $fixed = ( $mayRetry && $result && $attempt < 50 ) ? eZPostgreSQLDB::emptyNumberFix( $sql, $result ) : false;
            if ( $fixed === false )
                return false;
            $sql = $fixed;
        }
    }

    /*!
      \static
      When $result is PostgreSQL refusing an empty string as a number, returns
      $sql with that empty string ('' at the error position) written as '0';
      otherwise false.
    */
    static function emptyNumberFix( $sql, $result )
    {
        if ( pg_result_error_field( $result, PGSQL_DIAG_SQLSTATE ) !== '22P02' )
            return false;
        $message = (string) pg_result_error_field( $result, PGSQL_DIAG_MESSAGE_PRIMARY );
        if ( !preg_match( '/^invalid input syntax for type (integer|smallint|bigint|numeric|real|double precision): ""$/', $message ) )
            return false;
        $position = (int) pg_result_error_field( $result, PGSQL_DIAG_STATEMENT_POSITION );
        return eZPostgreSQLDB::replaceEmptyLiteralAt( $sql, $position );
    }

    /*!
      \static
      Replaces the literal '' that starts at character $position (counted
      from 1, as PostgreSQL reports it) with '0'. Returns false when there is
      no '' at that place.
    */
    static function replaceEmptyLiteralAt( $sql, $position )
    {
        if ( $position < 1 )
            return false;
        $prefix = mb_substr( $sql, 0, $position - 1, 'UTF-8' );
        $offset = strlen( $prefix );
        if ( substr( $sql, $offset, 2 ) !== "''" )
            return false;
        // Only a '' of its own, never one inside a literal such as 'it''s'.
        if ( $offset > 0 && preg_match( "/[A-Za-z0-9_'\\x80-\\xff]/", $sql[$offset - 1] ) )
            return false;
        if ( isset( $sql[$offset + 2] ) && preg_match( "/[A-Za-z0-9_'\\x80-\\xff]/", $sql[$offset + 2] ) )
            return false;
        return substr( $sql, 0, $offset ) . "'0'" . substr( $sql, $offset + 2 );
    }

    function array_query( &$array, $sql, $min = 0, $max = -1, $column = false )
    {
        $array = array();
        return $this->array_query_append( $array, $sql, $min, $max, $column );
    }
    
    function array_query_append( &$array, $sql, $min = 0, $max = -1, $column = false )
    {
        $limit = -1;
        $offset = 0;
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

        $result = $this->query( $sql );

        if ( $result == false )
        {
            if ( $this->INI->variable( "site", "DebugOutput" ) == "enabled" )
            {
                print( $this->Error );
            }
            eZPBLog::writeWarning( $this->Error );
            return false;
        }

        $offset = count( $array );

        $rowCount = pg_num_rows( $result );
        if ( $rowCount > 0 )
        {
            if ( !is_string( $column ) )
            {
                for($i = 0; $i < $rowCount; $i++)
                {
                    $array[$i + $offset] = pg_fetch_array ( $result, $i );
                }
            }
            else
            {
                for($i = 0; $i < $rowCount; $i++)
                {
                    $tmp_row = pg_fetch_array ( $result, $i );
                    $array[$i + $offset] =& $tmp_row[$column];
                }
            }
        }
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
        return $ret;
    }
    

    /*!
      Locks a table
    */
    function lock( $table )
    {
        $this->query( "LOCK TABLE $table" );
    }

    /*!
      Releases table locks. Not needed for PostgreSQL.
    */
    function unlock()
    {
    }

    /*!
      Starts a new transaction.
    */
    function begin()
    {
        $this->query( "BEGIN WORK" );
    }

    /*!
      Commits the transaction.
    */
    function commit()
    {
        $this->query( "COMMIT WORK" );
    }

    /*!
      Cancels the transaction.
    */
    function rollback()
    {
        $this->query( "ROLLBACK WORK" );
    }
    
    /*!
      Returns the next value which can be used as a unique index value.

      Remeber to lock the table before using this function and inserting the value.
    */
    function nextID( $table, $field="ID" )
    {
        $result = @pg_query( $this->Database, "SELECT $field FROM $table Order BY $field DESC LIMIT 1" );

        $id = 1;
        if ( $result )
        {
            if ( !pg_num_rows( $result ) == 0 )
            {                
                $array = pg_fetch_row( $result, 0 );
                $id = $array[0];
                $id++;
            }
            else
                $id = 1;
        }
        
        return $id;
    }

    /*!
      Will escape a string so it's ready to be inserted in the database.
    */
    function escapeString( $str )
    {
        if ( is_null( $str ) )
            return "";
        // Quotes are doubled (''), the form PostgreSQL reads with its
        // default standard_conforming_strings=on; a backslash is kept as it is.
        if ( $this->Database )
            return pg_escape_string( $this->Database, (string) $str );
        return str_replace( "'", "''", (string) $str );
    }

    /*!
      Returns the LIMIT clause for $limit rows starting at row $offset,
      in the form PostgreSQL, MySQL and SQLite all accept.
    */
    function limitSQL( $limit, $offset = 0 )
    {
        return " LIMIT " . max( 0, (int) $limit ) . " OFFSET " . max( 0, (int) $offset ) . " ";
    }
    
    /*!
      \static
      Will convert the field name to lower case.
    */      
    function fieldName( $str )
    {
        return strToLower( $str );
    }

    /*!
      Closes the database connection.
    */
    function close()
    {
        if ( $this->Database )
            @pg_close( $this->Database );
    }

    /// database connection
    var $Database;
    var $INI;
    var $Error;
}



?>