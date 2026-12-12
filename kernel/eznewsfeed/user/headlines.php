<?php
// 
// $Id: headlines.php 9590 2002-06-03 17:15:29Z fh $
//
// Created on: <16-Nov-2000 10:51:34 bf>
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

// this page requires the variable $categoryID to be set

// this allows several newslistings on the same page:
if( !function_exists( 'printNewsHeaderList' ) )
{
    function printNewsHeaderList( $categoryID, $generateStaticPage, $cachedFile )
        {
            // include_once( "classes/INIFile.php" );
            // include_once( "classes/eztemplate.php" );
            // include_once( "classes/ezlocale.php" );
    
            // include_once( "eznewsfeed/classes/eznews.php" );
            // include_once( "eznewsfeed/classes/eznewscategory.php" );
    
            // include_once( "classes/ezdatetime.php" );
    
            $news = new eZNews( );
    
            $ini = eZINI::instance( 'site.ini' );
    
            $Language = $ini->variable( "eZNewsFeedMain", "Language" );
            $ImageDir = $ini->variable( "eZNewsFeedMain", "ImageDir" );
    
            $t = new eZTemplate( "kernel/eznewsfeed/user/" . $ini->variable( "eZNewsFeedMain", "TemplateDir" ),
                                 "kernel/eznewsfeed/user/intl/", $Language, "headlines.php" );
    
            $t->setAllStrings();

            $t->set_file( array(
                "headlines_page_tpl" => "headlines.tpl"
                ) );

            $t->set_block( "headlines_page_tpl", "head_line_item_tpl", "head_line_item" );

            $t->set_var( "head_line_item", "" );
	
            if ( $categoryID != "" )
            {
                $category = new eZNewsCategory( $categoryID );
                $newsList = $category->newsList( "time", "no", 0, 5 );
                $t->set_var( "category_name", $category->name() );    }
            else
            {
                print( "to" );
//        $newsList = $news->newsList();
            }
    
            $locale = new eZLocale();
    
            foreach ( $newsList as $newsItem )
            {
                $t->set_var( "head_line", $newsItem->name() );
                $t->set_var( "head_line_url", $newsItem->url() );
        
                $t->set_var( "head_line_origin", $newsItem->origin() );
        
                $published = $newsItem->originalPublishingDate();
                $date = $published->date();            
                $t->set_var( "head_line_date", $locale->format( $date ) );
        
                $t->parse( "head_line_item", "head_line_item_tpl", true );
            }    
    
            if ( $generateStaticPage == "true" )
            {
                $fp = eZPBFile::fopen( $cachedFile, "w+");
        
                $output = $t->parse( "output", "headlines_page_tpl" );
    
                // print the output the first time while printing the cache file.
                print( $output );
                fwrite ( $fp, $output );
                fclose( $fp );
            }
            else
            {
                $t->pparse( "output", "headlines_page_tpl" );
            }
        }
}

$pageCaching = $ini->variable( "eZNewsFeedMain", "PageCaching" );
$cachedFile = "kernel/eznewsfeed/cache/headlines," . $categoryID . ".cache";

if ( $pageCaching == "enabled" )
{
    if ( eZPBFile::file_exists( $cachedFile ) )
    {
        include( eZModuleCache::resolve( $cachedFile ) );
    }
    else
    {
        printNewsHeaderList( $categoryID, "true", $cachedFile );
    }            
}
else
{
    printNewsHeaderList( $categoryID, "false", $cachedFile );
}

?>