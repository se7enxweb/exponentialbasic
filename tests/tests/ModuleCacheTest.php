<?php
//
// Module view caches: the age limit (site.ini [ModuleCache] TTL) and the
// generation stamp that clears them on every node sharing the database.
// Two nodes are simulated by two site directories on one database.
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class ModuleCacheTest extends TestCase
{
    private $db;
    private $nodes = array();

    protected function setUp(): void
    {
        $this->db = EBTestDatabase::connect();
        $this->db->query( "DROP TABLE IF EXISTS eZModuleCache_Generation" );

        $ini = eZINI::instance( 'site.ini' );
        $ini->setVariable( 'ModuleCache', 'TTL', '60' );
        $ini->setVariable( 'ModuleCache', 'ClusterInvalidation', 'enabled' );
        eZModuleCache::reset();

        foreach ( array( 'a', 'b' ) as $name )
        {
            $dir = EBTestDatabase::tmpDir( "node-$name" ) . '/';
            $this->removeTree( $dir . 'var' );
            $this->nodes[$name] = $dir;
        }
    }

    protected function tearDown(): void
    {
        $this->useNode( null );
        foreach ( $this->nodes as $dir )
            $this->removeTree( $dir . 'var' );
        $this->db->query( "DROP TABLE IF EXISTS eZModuleCache_Generation" );
        eZModuleCache::reset();
    }

    private function removeTree( $dir )
    {
        if ( !is_dir( $dir ) )
            return;
        $items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
                                                RecursiveIteratorIterator::CHILD_FIRST );
        foreach ( $items as $item )
            $item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
        rmdir( $dir );
    }

    /*!
      Makes eZPBFile and eZModuleCache work in the site directory of a node.
    */
    private function useNode( $name )
    {
        $GLOBALS['GlobalSiteIni'] = $name === null ? null : (object) array( 'SiteDir' => $this->nodes[$name] );
        eZModuleCache::reset();
    }

    private function writeCache( $name, $relative, $age = 0 )
    {
        $path = $this->nodes[$name] . $relative;
        if ( !is_dir( dirname( $path ) ) )
            mkdir( dirname( $path ), 0775, true );
        file_put_contents( $path, "<?php // cached ?>" );
        touch( $path, time() - $age );
        return $path;
    }

    public function testModuleCachePathsAreRecognized()
    {
        $this->assertTrue( eZModuleCache::isModuleCachePath( 'var/cache/ezarticle/cache/articlelist,1.cache' ) );
        $this->assertTrue( eZModuleCache::isModuleCachePath( '/srv/site/var/cache/ezcalendar/user/cache/dayview.tpl-x.cache' ) );
        $this->assertFalse( eZModuleCache::isModuleCachePath( 'var/cache/ini/kernel/site.ini.php' ) );
        $this->assertFalse( eZModuleCache::isModuleCachePath( 'var/cache/classes/site-0123.php' ) );
        $this->assertFalse( eZModuleCache::isModuleCachePath( 'var/site/storage/ezfilemanager/files/x' ) );
    }

    public function testCacheFileOlderThanTTLCountsAsMissing()
    {
        $this->useNode( 'a' );
        $fresh = $this->writeCache( 'a', 'var/cache/ezarticle/cache/articlelist,1.cache', 10 );
        $old = $this->writeCache( 'a', 'var/cache/ezarticle/cache/articlelist,2.cache', 120 );

        $this->assertTrue( eZPBFile::file_exists( 'kernel/ezarticle/cache/articlelist,1.cache' ) );
        $this->assertFalse( eZPBFile::file_exists( 'kernel/ezarticle/cache/articlelist,2.cache' ) );
        $this->assertFileDoesNotExist( $old );

        $cacheFile = new eZCacheFile( 'kernel/ezarticle/cache/', array( 'articlelist', 1 ), 'cache', ',' );
        $this->assertTrue( $cacheFile->exists() );
        touch( $fresh, time() - 61 );
        clearstatcache();
        $this->assertFalse( $cacheFile->exists() );
    }

    public function testTTLZeroMeansNoAgeLimit()
    {
        eZINI::instance( 'site.ini' )->setVariable( 'ModuleCache', 'TTL', '0' );
        $this->useNode( 'a' );
        $this->writeCache( 'a', 'var/cache/eztrade/cache/productlist,1.cache', 86400 * 30 );
        $this->assertTrue( eZPBFile::file_exists( 'eztrade/cache/productlist,1.cache' ) );
    }

    public function testEditOnOneNodeClearsCachesOnTheOther()
    {
        // Both nodes take part and have cached pages.
        $this->useNode( 'a' );
        eZModuleCache::check();
        $keptOnA = $this->writeCache( 'a', 'var/cache/ezarticle/cache/articlelist,3.cache' );
        $editedOnA = $this->writeCache( 'a', 'var/cache/ezarticle/cache/articleview,7,1.cache' );

        $this->useNode( 'b' );
        eZModuleCache::check();
        $listOnB = $this->writeCache( 'b', 'var/cache/ezarticle/cache/articlelist,3.cache' );
        $viewOnB = $this->writeCache( 'b', 'var/cache/ezarticle/cache/articleview,7,1.cache' );
        $pageOnB = $this->writeCache( 'b', 'var/cache/classes/site-' . md5( '/article/view/7' ) . '.php' );
        $iniOnB = $this->writeCache( 'b', 'var/cache/ini/site.ini.php' );
        $this->assertFalse( eZModuleCache::check(), 'nothing changed yet' );

        // An edit on node a removes its cache file for the article.
        $this->useNode( 'a' );
        $before = eZModuleCache::readGeneration( $this->db );
        $file = new eZCacheFile( 'kernel/ezarticle/cache/', array( 'articleview', 7, 1 ), 'cache', ',' );
        $file->delete();
        $this->assertFileDoesNotExist( $editedOnA );
        eZModuleCache::beforeClose();
        $this->assertSame( $before + 1, eZModuleCache::readGeneration( $this->db ) );

        // Node a clears the rest of its caches at its next request too: an
        // edit does not always name every file it makes stale.
        eZModuleCache::reset();
        $this->assertTrue( eZModuleCache::check() );
        $this->assertFileDoesNotExist( $keptOnA );

        // Node b drops its module view caches and page cache, not other caches.
        $this->useNode( 'b' );
        $this->assertTrue( eZModuleCache::check() );
        $this->assertFileDoesNotExist( $listOnB );
        $this->assertFileDoesNotExist( $viewOnB );
        $this->assertFileDoesNotExist( $pageOnB );
        $this->assertFileExists( $iniOnB );

        // And only once.
        $this->writeCache( 'b', 'var/cache/ezarticle/cache/articlelist,3.cache' );
        $this->assertFalse( eZModuleCache::check() );
        $this->assertFileExists( $listOnB );
    }

    public function testRemovingAFileTheNodeDoesNotHoldStillTellsOtherNodes()
    {
        $this->useNode( 'b' );
        eZModuleCache::check();
        $onB = $this->writeCache( 'b', 'var/cache/eztrade/cache/productview,5.cache' );

        $this->useNode( 'a' );
        eZModuleCache::check();
        eZPBFile::unlink( 'kernel/eztrade/cache/productview,5.cache' );
        eZModuleCache::beforeClose();

        $this->useNode( 'b' );
        $this->assertTrue( eZModuleCache::check() );
        $this->assertFileDoesNotExist( $onB );
    }

    public function testClusterInvalidationCanBeDisabled()
    {
        eZINI::instance( 'site.ini' )->setVariable( 'ModuleCache', 'ClusterInvalidation', 'disabled' );
        $this->useNode( 'a' );
        $this->assertFalse( eZModuleCache::check() );
        eZPBFile::unlink( 'kernel/eztrade/cache/productview,5.cache' );
        $this->assertFalse( eZModuleCache::publishChange() );
    }

    public function testUpgradedSiteGetsTheTableOnFirstRequest()
    {
        $this->useNode( 'a' );
        $this->assertFalse( eZModuleCache::readGeneration( $this->db, false ) );
        eZModuleCache::check();
        $this->assertSame( 1, eZModuleCache::readGeneration( $this->db ) );
        $this->assertSame( 1, eZModuleCache::localGeneration() );
    }

    /*!
      Module code names its cache files kernel/<module>/cache/...; they are
      read from var/cache/<module>/cache/, where eZPBFile writes them.
    */
    public function testReaderPathIsTheWrittenFile()
    {
        $this->useNode( 'a' );
        $written = $this->writeCache( 'a', 'var/cache/ezarticle/cache/articleview,1,1,1,,1.cache' );
        $this->assertSame( $written, eZModuleCache::resolve( 'kernel/ezarticle/cache/articleview,1,1,1,,1.cache' ) );
        $this->assertSame( $this->nodes['a'] . 'var/cache/eznewsfeed/cache/latestnews,0.cache',
                           eZModuleCache::resolve( 'eznewsfeed/cache/latestnews,0.cache' ) );
    }

    public function testMissingTableIsMadeAgain()
    {
        $this->useNode( 'a' );
        eZModuleCache::check();
        $this->db->query( "DROP TABLE IF EXISTS eZModuleCache_Generation" );
        ob_start();
        eZModuleCache::check();
        $output = ob_get_clean();
        $this->assertSame( '', $output );
        $this->assertSame( 1, eZModuleCache::readGeneration( $this->db ) );
    }
}
