<?php
//
// Definition of expBasicTelemetry class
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
//! Anonymous install and upgrade reports to install.exponential.earth.
/*!
  Every install and upgrade run of Exponential Basic is reported twice under
  one random run id: a "start" report when the run begins and a "result"
  report when it ends (result.success or result.failure). The receiver counts
  the run once, even when one of the two calls is lost. The reports follow
  schema 2 of https://install.exponential.earth/schema/telemetry.schema.json:

    {"kind":"run","schema":2,"run_id":"<32 random hex>","type":"install",
     "channel":"basic","internal":false,"exponential":"2.4.0.10",
     "via":"server","events":["start"],"php":"8.4","db":"mysql"}

  That is all that is sent: no IP address is stored by the receiver, and no
  host name, path, user name, e-mail address or setting is ever part of a
  report. documentation/TELEMETRY.md lists every field.

  Never sent when EXP_SETUP_TELEMETRY=0, DO_NOT_TRACK=1 (or any value but 0
  and false) or the script's --no-telemetry flag is given.
  EXP_TELEMETRY_CHANNEL_INTERNAL=1 marks our own test and demo runs.

  Each call has a few seconds, is tried once, and never throws: a report can
  never fail or hold up an install or an upgrade. No Composer hook sends one.
*/

class expBasicTelemetry
{
    const URL = 'https://install.exponential.earth/api/v1/telemetry';
    const TIMEOUT = 4;
    const VERSION_PATTERN = '/^\d{1,2}\.\d{1,3}(\.\d{1,4}){0,2}([.+-]?[0-9A-Za-z]{1,16})?$/';
    const CHANNELS = array( 'wizard', 'kickstart', 'cli', 'installer', 'basic', 'xne', 'cjw' );

    /*!
      \a $type is install or upgrade. \a $env is the environment (getenv()),
      \a $optOut true when the script's own --no-telemetry flag was given.
    */
    function __construct( $type, $env = null, $optOut = false )
    {
        $this->Type = $type === 'upgrade' ? 'upgrade' : 'install';
        $this->Env = is_array( $env ) ? $env : getenv();
        $this->OptOut = (bool) $optOut;

        // A run handed over by another install path (the Exponential Installer installing Basic) is reported
        // under its run id and channel, so it counts once.
        $run = $this->env( 'EXP_TELEMETRY_RUN' );
        $channel = $this->env( 'EXP_TELEMETRY_CHANNEL' );
        $this->RunID = preg_match( '/^[0-9a-f]{32}$/', $run ) ? $run : bin2hex( random_bytes( 16 ) );
        $this->Channel = in_array( $channel, self::CHANNELS, true ) ? $channel : 'basic';
    }

    /*!
      \return true when reports may be sent: none of the opt-outs is set.
    */
    function enabled()
    {
        if ( $this->OptOut || $this->env( 'EXP_SETUP_TELEMETRY' ) === '0' )
            return false;
        $dnt = strtolower( trim( $this->env( 'DO_NOT_TRACK' ) ) );
        return $dnt === '' || $dnt === '0' || $dnt === 'false';
    }

    /*!
      \return true for our own automation (EXP_TELEMETRY_CHANNEL_INTERNAL=1).
    */
    function internal()
    {
        return $this->env( 'EXP_TELEMETRY_CHANNEL_INTERNAL' ) === '1';
    }

    function runID()
    {
        return $this->RunID;
    }

    /*!
      The one line a run prints when it reports (empty when it does not).
    */
    function notice()
    {
        if ( !$this->enabled() )
            return '';
        return "Anonymous " . $this->Type . " report to install.exponential.earth (a random run id, the version, PHP and database type; " .
               "off: --no-telemetry, EXP_SETUP_TELEMETRY=0 or DO_NOT_TRACK=1). See documentation/TELEMETRY.md\n";
    }

    /*!
      The report of one call. \a $events is a list of schema 2 events (start,
      auto.Final, result.success, result.failure). \a $version is the
      Exponential Basic version (for an upgrade, the version after it),
      \a $db the database engine, \a $from the version before an upgrade.
      \return the report, or null when the version is not a release number.
    */
    function payload( $events, $version, $db = '', $from = '' )
    {
        $version = ltrim( (string) $version, 'v' );
        if ( !preg_match( self::VERSION_PATTERN, $version ) )
            return null;
        $payload = array(
            'kind' => 'run',
            'schema' => 2,
            'run_id' => $this->RunID,
            'type' => $this->Type,
            'channel' => $this->Channel,
            'internal' => $this->internal(),
            'exponential' => $version,
            'via' => 'server',
            'events' => array_values( $events ),
            'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        );
        $db = self::database( $db );
        if ( $db !== '' )
            $payload['db'] = $db;
        $from = ltrim( (string) $from, 'v' );
        if ( $this->Type === 'upgrade' && preg_match( self::VERSION_PATTERN, $from ) )
            $payload['upgrade_from'] = $from;
        return $payload;
    }

    /*!
      Sends the start report. \return the HTTP status, 0 when nothing was sent.
    */
    function start( $version, $db = '', $from = '' )
    {
        return $this->send( $this->payload( array( 'start' ), $version, $db, $from ) );
    }

    /*!
      Sends the result report, once per run. \return the HTTP status, 0 when
      nothing was sent.
    */
    function result( $ok, $version, $db = '', $from = '' )
    {
        if ( $this->ResultSent )
            return 0;
        $this->ResultSent = true;
        return $this->send( $this->payload( self::resultEvents( $ok, $this->Type ), $version, $db, $from ) );
    }

    /*!
      \static
      The result events: an install that worked passed every step; an upgrade
      reports start and result only.
    */
    static function resultEvents( $ok, $type )
    {
        if ( !$ok )
            return array( 'result.failure' );
        return $type === 'upgrade' ? array( 'result.success' ) : array( 'auto.Final', 'result.success' );
    }

    /*!
      Posts one report: one try, a few seconds, never an exception.
      \return the HTTP status, 0 when nothing was sent or the call failed.
    */
    function send( $payload )
    {
        if ( !is_array( $payload ) || !$this->enabled() )
            return 0;
        $body = json_encode( $payload, JSON_UNESCAPED_SLASHES );
        $url = $this->env( 'EXP_TELEMETRY_URL' ) !== '' ? $this->env( 'EXP_TELEMETRY_URL' ) : self::URL;
        if ( $body === false || strlen( $body ) > 4096 || !preg_match( '#^https?://#', $url ) )
            return 0;
        try
        {
            if ( $this->UseCurl && function_exists( 'curl_init' ) )
            {
                $ch = curl_init( $url );
                curl_setopt_array( $ch, array(
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => array( 'Content-Type: application/json', 'User-Agent: exponential-basic' ),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                    CURLOPT_TIMEOUT => self::TIMEOUT,
                    CURLOPT_FOLLOWLOCATION => false,
                ) );
                $done = curl_exec( $ch );
                $status = $done === false ? 0 : (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
                if ( PHP_VERSION_ID < 80000 )
                    curl_close( $ch );
                return $status;
            }
            $context = stream_context_create( array( 'http' => array(
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nUser-Agent: exponential-basic\r\n",
                'content' => $body,
                'timeout' => self::TIMEOUT,
                'ignore_errors' => true,
                'follow_location' => 0,
            ) ) );
            $old = ini_set( 'default_socket_timeout', (string) self::TIMEOUT );
            $fp = @fopen( $url, 'r', false, $context );
            if ( $old !== false )
                ini_set( 'default_socket_timeout', $old );
            if ( !$fp )
                return 0;
            $meta = stream_get_meta_data( $fp );
            fclose( $fp );
            $headers = isset( $meta['wrapper_data'] ) && is_array( $meta['wrapper_data'] ) ? $meta['wrapper_data'] : array();
            return isset( $headers[0] ) && preg_match( '#^HTTP/\S+\s+(\d{3})#', $headers[0], $m ) ? (int) $m[1] : 0;
        }
        catch ( \Throwable $e )
        {
            return 0;
        }
    }

    /*!
      \static
      The Exponential Basic version of the files in \a $root (lib/version.php),
      read without loading the class.
    */
    static function version( $root = '.' )
    {
        $source = @file_get_contents( rtrim( $root, '/' ) . '/lib/version.php' );
        if ( is_string( $source ) && preg_match( "/const\s+VERSION_ALIAS\s*=\s*'([^']+)'/", $source, $m ) )
            return $m[1];
        return '';
    }

    /*!
      \static
      The database engine in the schema's words (site.ini [site]
      DatabaseImplementation), empty when unknown.
    */
    static function database( $engine )
    {
        $engine = strtolower( trim( (string) $engine ) );
        if ( $engine === '' )
            return '';
        $map = array( 'mysql' => 'mysql', 'mysqli' => 'mysqli', 'mariadb' => 'mariadb', 'postgresql' => 'postgresql',
                      'pgsql' => 'pgsql', 'sqlite' => 'sqlite', 'sqlite3' => 'sqlite3', 'informix' => 'other' );
        return isset( $map[$engine] ) ? $map[$engine] : 'other';
    }

    private function env( $name )
    {
        return isset( $this->Env[$name] ) ? (string) $this->Env[$name] : '';
    }

    /// false: send with PHP's own http:// streams even where cURL is there (the fallback; tests)
    public $UseCurl = true;

    private $Type;
    private $Env;
    private $OptOut;
    private $RunID;
    private $Channel;
    private $ResultSent = false;
}

?>
