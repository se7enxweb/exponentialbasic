#!/usr/bin/env php
<?php
//
// Password storage of the site's users: status, wrapping the legacy hashes, expiry.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//
// Usage, from anywhere (run bin/shell/php/ezupgradedatabase.php first):
//   php bin/shell/php/ezuserpasswords.php status
//       how many users have which kind of password hash
//   php bin/shell/php/ezuserpasswords.php wrap [--dry-run] [--batch=200]
//       wraps every legacy hash (MySQL PASSWORD() format or md5) in password_hash();
//       users keep their passwords, the next login stores them as plain password_hash()
//   php bin/shell/php/ezuserpasswords.php expire (--login=<login> | --id=<id> | --legacy | --all)
//       the user must choose a new password at the next login
//   php bin/shell/php/ezuserpasswords.php unexpire (--login=<login> | --id=<id> | --all)
//
// Exit status: 0 done, 1 failed, 2 wrong usage.
//

if ( PHP_SAPI !== 'cli' )
{
    exit( 1 );
}

$root = dirname( dirname( dirname( __DIR__ ) ) );
chdir( $root );
require_once $root . '/autoload.php';

function ezuserpasswords_usage()
{
    fwrite( STDERR, "Usage: php bin/shell/php/ezuserpasswords.php status\n" .
                    "       php bin/shell/php/ezuserpasswords.php wrap [--dry-run] [--batch=200]\n" .
                    "       php bin/shell/php/ezuserpasswords.php expire (--login=<login> | --id=<id> | --legacy | --all)\n" .
                    "       php bin/shell/php/ezuserpasswords.php unexpire (--login=<login> | --id=<id> | --all)\n" );
    exit( 2 );
}

$command = isset( $argv[1] ) ? $argv[1] : '';
$options = array();
foreach ( array_slice( $argv, 2 ) as $arg )
{
    if ( !preg_match( '/^--([a-z-]+)(?:=(.*))?$/', $arg, $m ) )
        ezuserpasswords_usage();
    $options[$m[1]] = isset( $m[2] ) ? $m[2] : true;
}

$db = eZDB::globalDatabase();
if ( !is_object( $db ) )
{
    fwrite( STDERR, "FAIL: no database connection (site.ini [site] DatabaseImplementation)\n" );
    exit( 1 );
}

if ( $command != 'status' && !eZUser::hasPasswordColumns( $db ) )
{
    fwrite( STDERR, "FAIL: eZUser_User has no password columns yet; run php bin/shell/php/ezupgradedatabase.php first\n" );
    exit( 1 );
}

switch ( $command )
{
    case 'status':
    {
        $status = eZUserPasswordUpgrade::status( $db );
        print( "Users: " . $status['total'] . "\n" );
        if ( !$status['columns'] )
            print( "The database has no password columns yet: run php bin/shell/php/ezupgradedatabase.php\n" );
        foreach ( $status['types'] as $name => $count )
            printf( "  %-26s %d\n", $name, $count );
        print( "Expired: " . $status['expired'] . "\n" );
        if ( count( $status['unknown_ids'] ) )
            print( "Legacy hashes of an unknown format (cannot be wrapped; these users must reset their password), user IDs: " .
                   implode( ", ", $status['unknown_ids'] ) . "\n" );
        print( "Legacy cutoff: " . ( eZPasswordHash::cutoffTime() === false ? "disabled" :
                                     ( eZPasswordHash::cutoffTime() === 0 ? "enabled" : date( "Y-m-d H:i", eZPasswordHash::cutoffTime() ) ) ) . "\n" );
        exit( 0 );
    }

    case 'wrap':
    {
        $dryRun = isset( $options['dry-run'] );
        $batch = isset( $options['batch'] ) ? (int) $options['batch'] : 200;
        foreach ( array_keys( $options ) as $name )
        {
            if ( !in_array( $name, array( 'dry-run', 'batch' ), true ) )
                ezuserpasswords_usage();
        }
        $result = eZUserPasswordUpgrade::wrapAll( $db, $dryRun, $batch, function ( $done, $total )
        {
            print( "  $done / $total\n" );
        } );
        print( ( $dryRun ? "Would wrap: " : "Wrapped: " ) . $result['wrapped'] . "\n" );
        print( "Skipped (already wrapped or rehashed): " . $result['skipped'] . "\n" );
        if ( count( $result['unknown_ids'] ) )
            print( "Left as they are (unknown legacy format; these users must reset their password), user IDs: " .
                   implode( ", ", $result['unknown_ids'] ) . "\n" );
        if ( count( $result['failed_ids'] ) )
        {
            print( "FAIL: the update failed for user IDs: " . implode( ", ", $result['failed_ids'] ) . "\n" );
            exit( 1 );
        }
        print( $dryRun ? "PASS: dry run, nothing changed\n" : "PASS: every legacy hash is wrapped\n" );
        exit( 0 );
    }

    case 'expire':
    case 'unexpire':
    {
        $expire = $command == 'expire';
        if ( isset( $options['login'] ) && is_string( $options['login'] ) )
            $where = array( 'login' => $options['login'] );
        else if ( isset( $options['id'] ) && ctype_digit( (string) $options['id'] ) )
            $where = array( 'id' => (int) $options['id'] );
        else if ( isset( $options['all'] ) )
            $where = 'all';
        else if ( $expire && isset( $options['legacy'] ) )
            $where = 'legacy';
        else
            ezuserpasswords_usage();

        $count = eZUserPasswordUpgrade::setExpired( $where, $expire, $db );
        if ( $count === false )
        {
            print( "FAIL: nothing changed\n" );
            exit( 1 );
        }
        print( "PASS: " . ( $expire ? "expired" : "no longer expired" ) . ": $count user(s)\n" );
        exit( 0 );
    }
}

ezuserpasswords_usage();

?>
