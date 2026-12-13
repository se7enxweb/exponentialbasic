<?php
//
// Definition of eZDBUpgrade class
//
// This source file is part of Exponential Basic, publishing software.
//
// Copyright (C) 7x. All rights reserved.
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
//! Runs the versioned database upgrades of update/database/upgrade/.
/*!
  An upgrade is one SQL file per database engine:

    update/database/upgrade/<engine>/<version>-<NNN>-<name>.sql

  <engine> is what eZDB::isA() returns: mysql (MySQL and MariaDB), postgresql,
  sqlite or informix. <version> is the release that brings the upgrade
  (2.4.0.10), <NNN> orders the upgrades of one release. Every engine has a file
  of the same name.

  Upgrades run in the order of their version (version_compare()) and number.
  Each one that ran is recorded in the table eZSchema_Upgrade (made on the
  first run), so it runs once. Running again is safe even when an upgrade
  stopped half way (MySQL commits every ALTER TABLE at once): before a
  statement runs it is checked against the database, and

  - ALTER TABLE t ADD [COLUMN] c ... is skipped when t has a column c,
  - CREATE TABLE t ... is skipped when the table t exists,
  - CREATE [UNIQUE] INDEX i ON t ... is skipped when t has an index i.

  Every other statement (UPDATE, ...) must be written so that running it twice
  does no harm.

  Statements end with a semicolon at the end of a line; lines starting with --
  are comments.

  \code
  $upgrade = new eZDBUpgrade();
  foreach ( $upgrade->pending() as $name ) print( "$name\n" );
  $report = $upgrade->run();      // array( name => array( 'status' => ..., 'statements' => ... ) )
  \endcode

  bin/shell/php/ezupgradedatabase.php is the command line for it.
*/

class eZDBUpgrade
{
    const REGISTRY = "eZSchema_Upgrade";

    /*!
      \a $db: the database (the global one by default).
      \a $directory: the upgrade directory (update/database/upgrade by default).
    */
    function __construct( $db = false, $directory = false )
    {
        $this->DB = $db ? $db : eZDB::globalDatabase();
        $this->Directory = $directory ? rtrim( $directory, "/" ) : "update/database/upgrade";
    }

    /*!
      The engine directory name of the database.
    */
    function engine()
    {
        return $this->DB->isA();
    }

    /*!
      The names (file names without .sql) of every upgrade for this engine, in
      the order they run.
    */
    function available()
    {
        $dir = $this->Directory . "/" . $this->engine();
        $names = array();
        if ( is_dir( $dir ) )
        {
            foreach ( scandir( $dir ) as $file )
            {
                if ( preg_match( '/^(\d+(?:\.\d+)*)-(\d+)-[A-Za-z0-9_.-]+\.sql$/', $file ) )
                    $names[] = substr( $file, 0, -4 );
            }
        }
        usort( $names, array( "eZDBUpgrade", "compareNames" ) );
        return $names;
    }

    /*!
      \static
      Orders upgrade names by version, then by number, then by name.
    */
    static function compareNames( $a, $b )
    {
        preg_match( '/^(\d+(?:\.\d+)*)-(\d+)-/', $a, $ma );
        preg_match( '/^(\d+(?:\.\d+)*)-(\d+)-/', $b, $mb );
        $cmp = version_compare( $ma[1], $mb[1] );
        if ( $cmp == 0 )
            $cmp = (int) $ma[2] <=> (int) $mb[2];
        if ( $cmp == 0 )
            $cmp = strcmp( $a, $b );
        return $cmp;
    }

    /*!
      The names of the upgrades recorded as done.
    */
    function applied()
    {
        if ( !$this->tableExists( self::REGISTRY ) )
            return array();
        $rows = array();
        $this->DB->array_query( $rows, "SELECT Identifier FROM " . self::REGISTRY );
        $names = array();
        foreach ( (array) $rows as $row )
            $names[] = $row[$this->DB->fieldName( "Identifier" )];
        return $names;
    }

    /*!
      Whether the upgrade \a $name is recorded as done.
    */
    function isApplied( $name )
    {
        return in_array( $name, $this->applied(), true );
    }

    /*!
      The names of the upgrades not done yet, in the order they run.
    */
    function pending()
    {
        return array_values( array_diff( $this->available(), $this->applied() ) );
    }

    /*!
      Runs every pending upgrade (or, with \a $dryRun, only says what it would do).
      Stops at the first statement that fails.

      Returns array( name => array( 'status' => 'done'|'would run'|'failed',
                                    'statements' => array( array( 'sql' => ..., 'action' => 'ran'|'skipped'|'would run'|'failed', 'reason' => ... ) ),
                                    'error' => ... ) ).
    */
    function run( $dryRun = false )
    {
        $report = array();
        if ( !$dryRun )
            $this->createRegistry();

        foreach ( $this->pending() as $name )
        {
            $entry = $this->runOne( $name, $dryRun );
            $report[$name] = $entry;
            if ( $entry['status'] == 'failed' )
                break;
        }
        return $report;
    }

    /*!
      \private
      Runs the upgrade \a $name.
    */
    function runOne( $name, $dryRun )
    {
        $file = $this->Directory . "/" . $this->engine() . "/" . $name . ".sql";
        $entry = array( 'status' => $dryRun ? 'would run' : 'done', 'statements' => array(), 'error' => '' );

        $statements = self::splitStatements( (string) file_get_contents( $file ) );

        foreach ( $statements as $sql )
        {
            $skip = $this->skipReason( $sql );
            if ( $skip !== false )
            {
                $entry['statements'][] = array( 'sql' => $sql, 'action' => 'skipped', 'reason' => $skip );
                continue;
            }
            if ( $dryRun )
            {
                $entry['statements'][] = array( 'sql' => $sql, 'action' => 'would run', 'reason' => '' );
                continue;
            }

            $result = $this->DB->query( $sql );
            if ( $result === false )
            {
                $error = method_exists( $this->DB, "error" ) ? (string) $this->DB->error() : "";
                if ( $error === "" )
                    $error = strip_tags( (string) $this->DB->Error );
                $entry['statements'][] = array( 'sql' => $sql, 'action' => 'failed', 'reason' => $error );
                $entry['status'] = 'failed';
                $entry['error'] = $error;
                return $entry;
            }
            $entry['statements'][] = array( 'sql' => $sql, 'action' => 'ran', 'reason' => '' );
        }

        if ( !$dryRun )
        {
            $identifier = $this->DB->escapeString( $name );
            $this->DB->query( "DELETE FROM " . self::REGISTRY . " WHERE Identifier='$identifier'" );
            $ok = $this->DB->query( "INSERT INTO " . self::REGISTRY . " ( Identifier, Applied )
                                     VALUES ( '$identifier', '" . (int) time() . "' )" );
            if ( $ok === false )
            {
                $entry['status'] = 'failed';
                $entry['error'] = "could not record the upgrade in " . self::REGISTRY;
            }
        }
        return $entry;
    }

    /*!
      \static
      The statements of an upgrade file: ended by a semicolon at the end of a
      line, without -- comment lines.
    */
    static function splitStatements( $text )
    {
        $statements = array();
        $current = "";
        foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line )
        {
            if ( preg_match( '/^\s*--/', $line ) || trim( $line ) === "" )
                continue;
            $current .= ( $current === "" ? "" : "\n" ) . rtrim( $line );
            if ( substr( $current, -1 ) === ";" )
            {
                $statements[] = trim( substr( $current, 0, -1 ) );
                $current = "";
            }
        }
        if ( trim( $current ) !== "" )
            $statements[] = trim( $current );
        return $statements;
    }

    /*!
      Why \a $sql need not run (the column, table or index is there already),
      or false when it must run.
    */
    function skipReason( $sql )
    {
        $flat = preg_replace( '/\s+/', ' ', $sql );
        if ( preg_match( '/^ALTER TABLE [`"]?(\w+)[`"]? ADD (?:COLUMN )?[`"]?(\w+)[`"]?/i', $flat, $m ) &&
             !preg_match( '/^ALTER TABLE \S+ ADD (CONSTRAINT|PRIMARY|UNIQUE|INDEX|KEY|FOREIGN)\b/i', $flat ) )
        {
            if ( $this->columnExists( $m[1], $m[2] ) )
                return "column $m[1].$m[2] exists";
            return false;
        }
        if ( preg_match( '/^CREATE TABLE (?:IF NOT EXISTS )?[`"]?(\w+)[`"]?/i', $flat, $m ) )
        {
            if ( $this->tableExists( $m[1] ) )
                return "table $m[1] exists";
            return false;
        }
        if ( preg_match( '/^CREATE (?:UNIQUE )?INDEX (?:IF NOT EXISTS )?[`"]?(\w+)[`"]? ON [`"]?(\w+)[`"]?/i', $flat, $m ) )
        {
            if ( $this->indexExists( $m[2], $m[1] ) )
                return "index $m[1] on $m[2] exists";
            return false;
        }
        return false;
    }

    /*!
      Makes the table that records the upgrades done, when it is not there.
    */
    function createRegistry()
    {
        if ( $this->tableExists( self::REGISTRY ) )
            return true;

        switch ( $this->engine() )
        {
            case "mysql":
                $sql = "CREATE TABLE " . self::REGISTRY . " ( Identifier varchar(150) NOT NULL DEFAULT '',
                        Applied int(11) NOT NULL DEFAULT 0, PRIMARY KEY (Identifier) )";
                break;
            case "informix":
                $sql = "CREATE TABLE " . self::REGISTRY . " ( Identifier varchar(150) NOT NULL,
                        Applied integer DEFAULT 0 NOT NULL, PRIMARY KEY (Identifier) )";
                break;
            default:
                $sql = "CREATE TABLE " . self::REGISTRY . " ( Identifier varchar(150) NOT NULL DEFAULT '',
                        Applied integer NOT NULL DEFAULT 0, PRIMARY KEY (Identifier) )";
                break;
        }
        return $this->DB->query( $sql ) !== false;
    }

    /*!
      Whether the table \a $table exists (names compared without case).
    */
    function tableExists( $table )
    {
        $table = $this->DB->escapeString( $table );
        switch ( $this->engine() )
        {
            case "sqlite":
                $sql = "SELECT name AS Name FROM sqlite_master WHERE type='table' AND lower(name)=lower('$table')";
                break;
            case "mysql":
                $sql = "SELECT TABLE_NAME AS Name FROM information_schema.TABLES
                        WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)=LOWER('$table')";
                break;
            case "postgresql":
                $sql = "SELECT table_name AS Name FROM information_schema.tables
                        WHERE table_schema=current_schema() AND table_name=lower('$table')";
                break;
            case "informix":
                $sql = "SELECT tabname AS Name FROM systables WHERE tabname=lower('$table')";
                break;
            default:
                return false;
        }
        return count( $this->rows( $sql ) ) > 0;
    }

    /*!
      Whether the table \a $table has a column \a $column (names compared without case).
    */
    function columnExists( $table, $column )
    {
        $tableEsc = $this->DB->escapeString( $table );
        $columnEsc = $this->DB->escapeString( $column );
        switch ( $this->engine() )
        {
            case "sqlite":
                if ( !$this->tableExists( $table ) )
                    return false;
                foreach ( $this->rows( "PRAGMA table_info('$tableEsc')" ) as $row )
                {
                    if ( isset( $row['name'] ) && strtolower( $row['name'] ) == strtolower( $column ) )
                        return true;
                }
                return false;
            case "mysql":
                $sql = "SELECT COLUMN_NAME AS Name FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)=LOWER('$tableEsc')
                        AND LOWER(COLUMN_NAME)=LOWER('$columnEsc')";
                break;
            case "postgresql":
                $sql = "SELECT column_name AS Name FROM information_schema.columns
                        WHERE table_schema=current_schema() AND table_name=lower('$tableEsc')
                        AND column_name=lower('$columnEsc')";
                break;
            case "informix":
                $sql = "SELECT c.colname AS Name FROM syscolumns c, systables t
                        WHERE c.tabid=t.tabid AND t.tabname=lower('$tableEsc') AND c.colname=lower('$columnEsc')";
                break;
            default:
                return false;
        }
        return count( $this->rows( $sql ) ) > 0;
    }

    /*!
      Whether the table \a $table has an index \a $index (names compared without case).
    */
    function indexExists( $table, $index )
    {
        $tableEsc = $this->DB->escapeString( $table );
        $indexEsc = $this->DB->escapeString( $index );
        switch ( $this->engine() )
        {
            case "sqlite":
                $sql = "SELECT name AS Name FROM sqlite_master WHERE type='index'
                        AND lower(tbl_name)=lower('$tableEsc') AND lower(name)=lower('$indexEsc')";
                break;
            case "mysql":
                $sql = "SELECT INDEX_NAME AS Name FROM information_schema.STATISTICS
                        WHERE TABLE_SCHEMA=DATABASE() AND LOWER(TABLE_NAME)=LOWER('$tableEsc')
                        AND LOWER(INDEX_NAME)=LOWER('$indexEsc')";
                break;
            case "postgresql":
                $sql = "SELECT indexname AS Name FROM pg_indexes
                        WHERE schemaname=current_schema() AND tablename=lower('$tableEsc') AND indexname=lower('$indexEsc')";
                break;
            case "informix":
                $sql = "SELECT i.idxname AS Name FROM sysindexes i, systables t
                        WHERE i.tabid=t.tabid AND t.tabname=lower('$tableEsc') AND i.idxname=lower('$indexEsc')";
                break;
            default:
                return false;
        }
        return count( $this->rows( $sql ) ) > 0;
    }

    /*!
      \private
      The rows of a SELECT, an empty array when it fails.
    */
    function rows( $sql )
    {
        $rows = array();
        $this->DB->array_query( $rows, $sql );
        return is_array( $rows ) ? $rows : array();
    }

    /// The database
    var $DB;
    /// The upgrade directory
    var $Directory;
}

?>
