#!/usr/bin/env php
<?php
//
// Converts a MySQL-flavoured SQL file of Exponential Basic (a module schema
// in kernel/<module>/sql/mysql/ or the default content data in
// update/database/content/default/data_mysql.sql) to PostgreSQL.
//
// Usage:
//   php bin/shell/php/mysqltopostgresql.php <input.sql> [<output.sql>]
//
// What it changes:
// - a string literal that contains a backslash escape (\n, \r, \', \", \\)
//   becomes an E'...' literal, so PostgreSQL reads it the way MySQL does with
//   its default standard_conforming_strings=on; \' becomes '';
// - backquoted names lose their backquotes;
// - int(11), tinyint(1) and the like become int or smallint, AUTO_INCREMENT,
//   unsigned, ENGINE= and DEFAULT CHARSET= are dropped, enum(...) becomes a
//   varchar wide enough for its values, datetime becomes timestamp;
// - KEY lines inside CREATE TABLE are dropped (UNIQUE KEY becomes UNIQUE),
//   LOCK TABLES and UNLOCK TABLES lines are dropped, # comments become --;
// - float(M,D) becomes numeric(M,D), UNIX_TIMESTAMP('date') an EXTRACT(EPOCH);
// - char(10) and char(13) become chr(10) and chr(13).
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

if ( $argc < 2 )
{
    fwrite( STDERR, "Usage: php bin/shell/php/mysqltopostgresql.php <input.sql> [<output.sql>]\n" );
    exit( 2 );
}

$input = @file_get_contents( $argv[1] );
if ( $input === false )
{
    fwrite( STDERR, "Cannot read {$argv[1]}\n" );
    exit( 1 );
}

$output = expConvertMySQLToPostgreSQL( $input );

if ( isset( $argv[2] ) )
{
    if ( file_put_contents( $argv[2], $output ) === false )
    {
        fwrite( STDERR, "Cannot write {$argv[2]}\n" );
        exit( 1 );
    }
}
else
{
    echo $output;
}
exit( 0 );

/*!
  Converts the SQL text $sql. String literals are copied with their content
  intact; everything outside them is rewritten.
*/
function expConvertMySQLToPostgreSQL( $sql )
{
    // enum('Y','N') holds literals, so it is rewritten before the literals
    // are read: a varchar as wide as the longest value.
    $sql = preg_replace_callback( "/\\benum\\s*\\(((?:\\s*'[^']*'\\s*,?)+)\\)/i", function( $m )
    {
        preg_match_all( "/'([^']*)'/", $m[1], $values );
        $width = max( 1, max( array_map( 'strlen', $values[1] ) ) );
        return "varchar($width)";
    }, $sql );

    // UNIX_TIMESTAMP('2001-12-12') has a literal as its argument too.
    $sql = preg_replace( "/\\bUNIX_TIMESTAMP\\s*\\(\\s*'([^']*)'\\s*\\)/i",
                         "CAST(EXTRACT(EPOCH FROM TIMESTAMP '\\1') AS int)", $sql );

    $out = "";
    $code = "";
    $length = strlen( $sql );
    $i = 0;
    while ( $i < $length )
    {
        $c = $sql[$i];
        if ( $c === "'" )
        {
            $out .= expConvertCode( $code );
            $code = "";
            list( $literal, $i ) = expReadLiteral( $sql, $i );
            $out .= $literal;
            continue;
        }
        if ( $c === "#" && ( $i == 0 || $sql[$i - 1] === "\n" ) )
        {
            // A MySQL # comment line.
            $end = strpos( $sql, "\n", $i );
            if ( $end === false )
                $end = $length;
            $code .= "--" . substr( $sql, $i + 1, $end - $i - 1 );
            $i = $end;
            continue;
        }
        if ( $c === "-" && $i + 1 < $length && $sql[$i + 1] === "-" )
        {
            // A -- comment: copy as it is, quotes in it are not literals.
            $end = strpos( $sql, "\n", $i );
            if ( $end === false )
                $end = $length;
            $code .= substr( $sql, $i, $end - $i );
            $i = $end;
            continue;
        }
        $code .= $c;
        $i++;
    }
    $out .= expConvertCode( $code );

    // Lines that only make sense to MySQL.
    $out = preg_replace( '/^[ \t]*(UN)?LOCK TABLES[^;\n]*;[ \t]*\n/mi', '', $out );
    return $out;
}

/*!
  Reads the literal starting at $start (a quote) and returns
  array( converted literal, position after it ).
*/
function expReadLiteral( $sql, $start )
{
    $length = strlen( $sql );
    $i = $start + 1;
    $value = "";
    $hasEscape = false;
    while ( $i < $length )
    {
        $c = $sql[$i];
        if ( $c === "\\" && $i + 1 < $length )
        {
            $next = $sql[$i + 1];
            $hasEscape = true;
            switch ( $next )
            {
                case "'":  $value .= "''"; break;
                case "\"": $value .= "\""; break;
                case "n":  $value .= "\\n"; break;
                case "r":  $value .= "\\r"; break;
                case "t":  $value .= "\\t"; break;
                case "0":  $value .= ""; break;
                case "\\": $value .= "\\\\"; break;
                default:   $value .= $next; break;
            }
            $i += 2;
            continue;
        }
        if ( $c === "'" )
        {
            if ( $i + 1 < $length && $sql[$i + 1] === "'" )
            {
                $value .= "''";
                $i += 2;
                continue;
            }
            $i++;
            break;
        }
        $value .= $c;
        $i++;
    }
    // Only an E'' literal reads \n, \r, \t and \\ as escapes.
    $needsE = $hasEscape && preg_match( '/\\\\/', $value );
    return array( ( $needsE ? "E'" : "'" ) . $value . "'", $i );
}

/*!
  Rewrites SQL text that contains no string literal.
*/
function expConvertCode( $code )
{
    if ( $code === "" )
        return $code;

    $code = str_replace( "`", "", $code );
    $code = preg_replace( '/\btinyint\s*\(\s*\d+\s*\)/i', 'smallint', $code );
    $code = preg_replace( '/\bsmallint\s*\(\s*\d+\s*\)/i', 'smallint', $code );
    $code = preg_replace( '/\bmediumint\s*\(\s*\d+\s*\)/i', 'int', $code );
    $code = preg_replace( '/\bbigint\s*\(\s*\d+\s*\)/i', 'bigint', $code );
    $code = preg_replace( '/\bint\s*\(\s*\d+\s*\)/i', 'int', $code );
    $code = preg_replace( '/\b(float|double|real)\s*\(\s*(\d+)\s*,\s*(\d+)\s*\)/i', 'numeric($2,$3)', $code );
    $code = preg_replace( '/\bdouble\b(?!\s+precision)/i', 'double precision', $code );
    $code = preg_replace( '/\b(long|medium|tiny)text\b/i', 'text', $code );
    $code = preg_replace( '/\b(long|medium|tiny)?blob\b/i', 'bytea', $code );
    $code = preg_replace( '/\bdatetime\b/i', 'timestamp', $code );
    $code = preg_replace( '/\s+unsigned\b/i', '', $code );
    $code = preg_replace( '/\s+AUTO_INCREMENT\b(\s*=\s*\d+)?/i', '', $code );
    $code = preg_replace( '/\)\s*(ENGINE|TYPE)\s*=\s*\w+[^;]*;/i', ');', $code );
    // char(10) as a function argument (after a comma), not a column type.
    $code = preg_replace( '/,(\s*)char\s*\(\s*(\d+)\s*\)/i', ',$1chr($2)', $code );
    // KEY lines inside CREATE TABLE.
    $code = preg_replace( '/,\s*\n\s*UNIQUE\s+KEY\s+\w+\s*\(/i', ",\n  UNIQUE (", $code );
    $code = preg_replace( '/,\s*\n\s*(FULLTEXT\s+)?KEY\s+\w+\s*\([^)]*\)(?=\s*[,\n)])/i', '', $code );
    return $code;
}

?>
