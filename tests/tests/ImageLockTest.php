<?php
//
// Image variation conversion locks: a lock left behind by a conversion that never finished is removed instead of
// making every request for that variation wait 5 seconds and fail ("locked").
//
// This source file is part of Exponential Basic, publishing software.
// Copyright (C) 7x. GNU General Public License v2.0 (or any later version).
//

use PHPUnit\Framework\TestCase;

class ImageLockTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = EBTestDatabase::tmpDir( 'imagelock' );
        foreach ( glob( $this->dir . '/*' ) as $file )
            unlink( $file );
        $ini = eZINI::instance( 'site.ini' );
        $ini->setVariable( 'classes', 'ImageLockMaxAge', '300' );
    }

    protected function tearDown(): void
    {
        foreach ( glob( $this->dir . '/*' ) as $file )
            unlink( $file );
        $ini = eZINI::instance( 'site.ini' );
        $ini->setVariable( 'classes', 'ImageLockMaxAge', '300' );
        $ini->setVariable( 'classes', 'ImageConversionProgram', 'convert' );
    }

    private function lock( $name, $age )
    {
        $file = $this->dir . '/' . $name;
        touch( $file, time() - $age );
        clearstatcache( true, $file );
        return $file;
    }

    public function testStaleLockIsRemoved()
    {
        $lock = $this->lock( '1-150x150.jpg.lock', 3600 );
        $this->assertTrue( eZPBImageFile::removeStaleLock( $lock ) );
        $this->assertFileDoesNotExist( $lock );
    }

    public function testFreshLockIsKept()
    {
        $lock = $this->lock( '2-150x150.jpg.lock', 5 );
        $this->assertFalse( eZPBImageFile::removeStaleLock( $lock ) );
        $this->assertFileExists( $lock );
    }

    public function testMissingLockIsNoError()
    {
        $this->assertFalse( eZPBImageFile::removeStaleLock( $this->dir . '/none.lock' ) );
    }

    public function testMaxAgeComesFromSiteIni()
    {
        eZINI::instance( 'site.ini' )->setVariable( 'classes', 'ImageLockMaxAge', '10' );
        $lock = $this->lock( '3-40x40.png.lock', 60 );
        $this->assertTrue( eZPBImageFile::removeStaleLock( $lock ) );
        $this->assertFileDoesNotExist( $lock );
    }

    public function testScaleCopyDoesNotWaitForAStaleLock()
    {
        // "true" stands in for ImageMagick: it accepts any arguments and succeeds, so only the locking is tested.
        eZINI::instance( 'site.ini' )->setVariable( 'classes', 'ImageConversionProgram', 'true' );
        $source = $this->dir . '/source.jpg';
        file_put_contents( $source, 'x' );
        $image = new eZPBImageFile();
        $image->TmpFileName = $source;
        $dest = $this->dir . '/4-150x150.jpg';
        $this->lock( '4-150x150.jpg.lock', 3600 );

        $start = microtime( true );
        $result = $image->scaleCopy( $dest, 150, 150 );
        $took = microtime( true ) - $start;

        $this->assertNotSame( 'locked', $result );
        $this->assertLessThan( 2.0, $took, 'scaleCopy() waited for a stale lock' );
        $this->assertFileDoesNotExist( $dest . '.lock' );
    }

    public function testScaleCopyStillWaitsForAConversionInProgress()
    {
        eZINI::instance( 'site.ini' )->setVariable( 'classes', 'ImageConversionProgram', 'true' );
        $image = new eZPBImageFile();
        $image->TmpFileName = $this->dir . '/source.jpg';
        $dest = $this->dir . '/5-150x150.jpg';
        $lock = $this->lock( '5-150x150.jpg.lock', 0 );

        $this->assertSame( 'locked', $image->scaleCopy( $dest, 150, 150 ) );
        $this->assertFileExists( $lock );
    }
}
