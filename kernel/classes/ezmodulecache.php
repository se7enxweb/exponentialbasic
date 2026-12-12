<?php
//
// Definition of eZModuleCache class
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
//! Expiry and cluster-wide invalidation of the module view caches.
/*!
  The module view caches (var/cache/<module>/cache/ and
  var/cache/<module>/user/cache/: articles, products, forums, links, news
  feeds, polls, quizzes, calendars) are plain files on the node that wrote
  them. This class gives them two things they did not have:

  - an age limit, site.ini [ModuleCache] TTL (seconds, 0 = none): a cache
    file older than that counts as missing and is built again;
  - a generation stamp in the database (table eZModuleCache_Generation, one
    row). When a request removes a module view cache file, the stamp is raised
    once at the end of that request. Every node compares the stamp with the
    one it saw last (var/cache/modulecache-generation) at the start of each
    web request, and when it changed removes its own module view caches and
    site page cache files (the node where the edit was made too, since an
    edit does not always name every cache file it makes stale). Nodes that share a database therefore never keep
    serving a page another node has invalidated. site.ini [ModuleCache]
    ClusterInvalidation=disabled turns the stamp off.

  The check costs one single-row SELECT and one small file read per request.
*/

class eZModuleCache
{
    const TABLE = "eZModuleCache_Generation";
    const STAMP_FILE = "var/cache/modulecache-generation";

    /*!
      \static
      Whether $path (as eZPBFile maps it, relative to the site root or
      absolute) is a module view cache file.
    */
    static public function isModuleCachePath( $path )
    {
        return (bool) preg_match( "#(^|/)var/cache/(?!classes/|ini/|codepages/)[^/]+/((user|admin)/)?cache/[^/]+$#", (string) $path );
    }

    /*!
      \static
      Seconds a module view cache file may be used; 0 means no limit.
    */
    static public function ttl()
    {
        if ( self::$TTL === null )
        {
            self::$TTL = 0;
            $ini = eZINI::instance( "site.ini" );
            if ( $ini && $ini->hasVariable( "ModuleCache", "TTL" ) )
                self::$TTL = max( 0, (int) $ini->variable( "ModuleCache", "TTL" ) );
        }
        return self::$TTL;
    }

    /*!
      \static
      Whether the database generation stamp is used.
    */
    static public function clusterInvalidation()
    {
        if ( self::$Cluster === null )
        {
            $ini = eZINI::instance( "site.ini" );
            self::$Cluster = !( $ini && $ini->hasVariable( "ModuleCache", "ClusterInvalidation" ) &&
                                $ini->variable( "ModuleCache", "ClusterInvalidation" ) == "disabled" );
        }
        return self::$Cluster;
    }

    /*!
      \static
      Whether the module view cache file $path exists and is younger than the
      TTL. An expired file is removed, so a reader that only checks whether
      the file exists builds it again too.
    */
    static public function isFresh( $path )
    {
        if ( !file_exists( $path ) )
            return false;

        $ttl = self::ttl();
        if ( $ttl > 0 )
        {
            $mtime = @filemtime( $path );
            if ( $mtime !== false && ( time() - $mtime ) >= $ttl )
            {
                @unlink( $path );
                return false;
            }
        }
        return true;
    }

    /*!
      \static
      Called when a module view cache file was removed because content
      changed. Raises the generation stamp once, at the end of the request,
      when the database work of the request is done.
    */
    static public function markChanged()
    {
        if ( self::$Changed || !self::clusterInvalidation() )
            return;
        self::$Changed = true;
        register_shutdown_function( array( "eZModuleCache", "publishChange" ) );
    }

    /*!
      \static
      Raises the generation stamp in the database. Returns the new value, or
      false when it could not be written.
    */
    static public function publishChange()
    {
        if ( !self::$Changed || self::$Published )
            return false;
        self::$Published = true;

        try
        {
            // At shutdown the kernel has closed its connection already; open
            // a new one then.
            if ( self::$Closed )
                $GLOBALS["eZDB"] = null;
            $db = eZDB::globalDatabase();
            if ( !$db )
                return false;
            // A table lock left by the request would refuse the update.
            if ( $db->isA() == "mysql" )
                $db->unlock();

            $before = self::readGeneration( $db, true );
            if ( $before === false )
                return false;

            $table = self::TABLE;
            $now = time();
            $result = $db->query( "UPDATE $table SET Generation=Generation+1, Modified=$now WHERE ID=1" );
            if ( $result === false )
                return false;

            // This node clears its caches at its next request too: an edit
            // does not always name every cache file it makes stale.
            return self::readGeneration( $db, false );
        }
        catch ( \Throwable $e )
        {
            error_log( "Exponential Basic: could not raise the module cache generation: " . $e->getMessage() );
            return false;
        }
    }

    /*!
      \static
      Called by the kernels just before they close the database connection:
      publishes a pending change while the connection is still open.
    */
    static public function beforeClose()
    {
        self::publishChange();
        self::$Closed = true;
    }

    /*!
      \static
      The per-request check: when the stamp in the database differs from the
      one this node saw last, remove this node's module view caches and site
      page cache, and remember the new stamp. Returns true when caches were
      removed.
    */
    static public function check()
    {
        if ( !self::clusterInvalidation() )
            return false;

        try
        {
            $db = eZDB::globalDatabase();
            if ( !$db )
                return false;

            $local = self::localGeneration();
            // Without a local stamp this node has not seen the table yet:
            // make sure it exists (an upgraded site gets it here).
            $generation = self::readGeneration( $db, $local === null );
            // The table went missing (a restored or replaced database): make it
            // again rather than stop checking.
            if ( $generation === false && $local !== null )
                $generation = self::readGeneration( $db, true );
            if ( $generation === false || $generation === $local )
                return false;

            self::removeAll();
            self::writeLocalGeneration( $generation );
            return true;
        }
        catch ( \Throwable $e )
        {
            error_log( "Exponential Basic: module cache generation check failed: " . $e->getMessage() );
            return false;
        }
    }

    /*!
      \static
      Reads the generation stamp. With $create the table and its row are
      created first when missing. Returns an integer or false.
    */
    static public function readGeneration( $db, $create = false )
    {
        $table = self::TABLE;
        if ( $create )
        {
            self::tryQuery( $db, "CREATE TABLE IF NOT EXISTS $table ( ID int NOT NULL, Generation int NOT NULL DEFAULT 0, Modified int NOT NULL DEFAULT 0, PRIMARY KEY (ID) )" );
        }

        $generation = self::selectGeneration( $db );
        if ( $generation !== false || !$create )
            return $generation;

        // Another request may insert the row first; the SELECT below reads
        // whichever row is there.
        $now = time();
        self::tryQuery( $db, "INSERT INTO $table ( ID, Generation, Modified ) VALUES ( 1, 1, $now )" );
        return self::selectGeneration( $db );
    }

    /*!
      \static
      \private
      Reads the stamp; false when the table or the row is missing.
    */
    static private function selectGeneration( $db )
    {
        $table = self::TABLE;
        $rows = array();
        // A driver prints query errors when DebugOutput is enabled; a missing
        // table is expected here and must not show up in the page.
        ob_start();
        try
        {
            @$db->array_query( $rows, "SELECT Generation FROM $table WHERE ID=1" );
        }
        catch ( \Throwable $e )
        {
            $rows = false;
        }
        ob_end_clean();
        if ( $rows === false )
            return false;
        if ( is_array( $rows ) && count( $rows ) > 0 )
            return (int) $rows[0][$db->fieldName( "Generation" )];
        return false;
    }

    /*!
      \static
      \private
      Runs a statement whose failure is expected now and then (the table or
      row exists already); errors are neither shown nor thrown.
    */
    static private function tryQuery( $db, $sql )
    {
        ob_start();
        try
        {
            $result = @$db->query( $sql );
        }
        catch ( \Throwable $e )
        {
            $result = false;
        }
        ob_end_clean();
        return $result;
    }

    /*!
      \static
      The stamp this node saw last, or null.
    */
    static public function localGeneration()
    {
        $file = self::sitePath( self::STAMP_FILE );
        if ( !is_file( $file ) )
            return null;
        $value = trim( (string) @file_get_contents( $file ) );
        return ( $value !== "" && ctype_digit( $value ) ) ? (int) $value : null;
    }

    /*!
      \static
      Stores the stamp this node has seen; written to a temporary file and
      renamed, so a reader never sees half a value.
    */
    static public function writeLocalGeneration( $generation )
    {
        $file = self::sitePath( self::STAMP_FILE );
        $dir = dirname( $file );
        if ( !is_dir( $dir ) )
            @mkdir( $dir, 0775, true );
        $tmp = $file . "." . getmypid() . "." . mt_rand();
        if ( @file_put_contents( $tmp, (string) (int) $generation ) === false )
            return false;
        if ( !@rename( $tmp, $file ) )
        {
            @unlink( $tmp );
            return false;
        }
        return true;
    }

    /*!
      \static
      Removes every module view cache file and site page cache file on this
      node. Returns the number of files removed.
    */
    static public function removeAll()
    {
        $removed = 0;
        $root = self::sitePath( "var/cache" );
        $dirs = array_merge( glob( "$root/*/cache", GLOB_ONLYDIR ) ?: array(),
                             glob( "$root/*/user/cache", GLOB_ONLYDIR ) ?: array(),
                             glob( "$root/*/admin/cache", GLOB_ONLYDIR ) ?: array() );
        foreach ( $dirs as $dir )
        {
            if ( preg_match( "#/var/cache/(classes|ini|codepages)/#", $dir . "/" ) )
                continue;
            foreach ( glob( "$dir/*" ) ?: array() as $file )
            {
                if ( is_file( $file ) && @unlink( $file ) )
                    $removed++;
            }
        }
        foreach ( glob( "$root/classes/site-*.php" ) ?: array() as $file )
        {
            if ( @unlink( $file ) )
                $removed++;
        }
        return $removed;
    }

    /*!
      \static
      $path relative to the site root, as eZPBFile resolves it.
    */
    static public function sitePath( $path )
    {
        global $GlobalSiteIni;
        if ( $GlobalSiteIni && !empty( $GlobalSiteIni->SiteDir ) && $path[0] != "/" )
            return $GlobalSiteIni->SiteDir . $path;
        return $path;
    }

    /*!
      \static
      The file a module view cache path names (kernel/<module>/cache/... as the
      modules write it), as eZPBFile maps it under var/cache/.
    */
    static public function resolve( $path )
    {
        return self::sitePath( eZPBFile::mapPath( $path ) );
    }

    /*!
      \static
      Forgets the settings read so far (used by the tests).
    */
    static public function reset()
    {
        self::$TTL = null;
        self::$Cluster = null;
        self::$Changed = false;
        self::$Published = false;
        self::$Closed = false;
    }

    static private $TTL = null;
    static private $Cluster = null;
    static private $Changed = false;
    static private $Published = false;
    static private $Closed = false;
}

?>
