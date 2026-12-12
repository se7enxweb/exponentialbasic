<?php
//
// $Id: ezproduct.php 9895 2004-04-06 11:08:44Z br $
//
// Definition of eZProduct class
//
// Created on: <11-Sep-2000 22:10:06 bf>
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
//!! eZTrade
//! eZProduct handles product information.
/*!

  Example code:
  \code
  // Create a new product and set some values.
  $product = new eZProduct();
  $product->setName( "Toothbrush" );
  $product->setBrief( "A nice and small toothbrush" );
  $product->setDescription( "Bla bla environment bla bla cheap bla bla must have." );
  $product->setProductNumber( "Jordan-A101" );
  $product->setKeywords( "teeth cheap cool brush" );
  $product->setPrice( 21.50 );

  // Store the product to the database
  $product->store();

  \endcode
  \sa eZProductCategory eZOption
*/

/*!TODO
  Add query builder to search. Use same as in eZLink.
*/

// include_once( "classes/ezdb.php" );
// include_once( "classes/ezdatetime.php" );
// include_once( "classes/ezcurrency.php" );
// include_once( "classes/ezlocale.php" );

// include_once( "eztrade/classes/ezoption.php" );
// include_once( "eztrade/classes/ezproductcategory.php" );
// include_once( "ezimagecatalogue/classes/ezimage.php" );
// include_once( "eztrade/classes/ezproducttype.php" );
// include_once( "eztrade/classes/ezvattype.php" );
// include_once( "eztrade/classes/ezvoucher.php" );
// include_once( "eztrade/classes/ezvoucherinformation.php" );
// include_once( "eztrade/classes/ezproductcategory.php" );
// include_once( "eztrade/classes/ezshippinggroup.php" );
// include_once( "eztrade/classes/ezproductpricerange.php" );

class eZProduct
{
    /** Maps ProductID -> ThumbnailImageID (or false). Populated by prewarmThumbnails(). */
    static $thumbnailIDCache = [];
    static $catDefIDCache = [];

    /** Instance cache for options(): populated once per product object. */
    public $optionsCache = null;

    /** Instance cache for vatType(): called 3-5× per product across correctPrice/correctPriceRange/localePrice. */
    public $vatTypeCache = null;

    /** Instance cache for correctPrice() results keyed by "calcVAT|withPriceGroups". */
    public $correctPriceCache = [];

    /** Instance cache for brief() XML render result. */
    public $briefCache = null;

    /*!
      Constructs a new eZProduct object.

      If $id is set the object's values are fetched from the
      database.
    */
    function __construct( $id="" )
    {
        $this->ExpiryTime = 0;
        $this->FlatCombine = 0;
        $this->Weight = 0;
        $this->StockDate = 0;

        if ( $id != "" )
        {
            $this->ID = $id;
            $this->get( $this->ID );
        }
        else
        {
            // default verdier
            $this->ShowPrice = true;
            $this->ShowProduct = true;
            $this->Discontinued = false;
        }
    }

    /*!
      Stores a product to the database.
    */
    function store()
    {
        $db = eZDB::globalDatabase();
        $db->begin();

        if ( $this->ShowPrice == true )
            $showPrice = 1;
        else
            $showPrice = 0;

        if ( $this->ShowProduct == true )
            $showProduct = 1;
        else
            $showProduct = 0;

        if ( $this->Discontinued == true )
            $discontinued = 1;
        else
            $discontinued = 0;

        if ( isset( $this->Price ) and $this->Price != "" and is_numeric( $this->Price ) )
        {
            $price = "'$this->Price'";
        }
        else
        {
            $price = "NULL";
        }
		
		if ( isSet( $this->ListPrice ) and $this->ListPrice != "" and is_numeric( $this->ListPrice ) )
        {
            $listPrice = "'$this->ListPrice'";
        }
        else
        {
            $listPrice = "NULL";
        }
        if ( $this->FlatCombine == null )
        {
            $this->FlatCombine = 0;
        }
        if ( $this->StockDate == null )
        {
            $this->StockDate = 0;
        }

        $name = $db->escapeString( $this->Name );
        $brief = $db->escapeString( $this->Brief );
        $description = $db->escapeString( $this->Description );
        $keywords = $db->escapeString( $this->Keywords );
        $productNumber = $db->escapeString( $this->ProductNumber );
        $contents = $db->escapeString( $this->Contents );

        if ( !isset( $this->ID ) )
        {
            $timeStamp = (new eZDateTime())->timeStamp( true );
            $db->lock( "eZTrade_Product" );
            $nextID = $db->nextID( "eZTrade_Product", "ID" );
            $query = "INSERT INTO eZTrade_Product
                                ( ID,
                                  Name,
                                  Contents,
                                  Keywords,
                                  ProductNumber,
                                  Price,
								  ListPrice,
                                  ShowPrice,
                                  ShowProduct,
                                  Discontinued,
                                  ExternalLink,
                                  RemoteID,
                                  IsHotDeal,
								  Weight,
                                  VATTypeID,
								  BoxTypeID,
                                  ProductType,
                                  ShippingGroupID,
                                  Published,
                                  ExpiryTime,
								  StockDate,
                                  IncludesVAT,
								  FlatUPS,
								  FlatUSPS,
								  FlatCombine )
                                  VALUES
                                  ( '" . (int) $nextID . "',
		                            '$name',
                                    '$contents',
                                    '$keywords',
                                    '$productNumber',
                                     $price,
									 $listPrice,
                                    '" . (int) $showPrice . "',
                                    '" . (int) $showProduct . "',
                                    '" . (int) $discontinued . "',
                                    '$this->ExternalLink',
                                    '$this->RemoteID',
                                    '" . (int) $this->IsHotDeal . "',
									'" . (int) $this->Weight . "',
                                    '" . (int) $this->VATTypeID . "',
									'" . (int) $this->BoxTypeID . "',
                                    '" . (int) $this->ProductType . "',
                                    '" . (int) $this->ShippingGroupID . "',
                                    '" . (int) $timeStamp . "',
                                    '" . (int) $this->ExpiryTime . "',
									'" . (int) $this->StockDate . "',
                                    '" . (int) $this->IncludesVAT . "',
									'$this->FlatUPS',
									'$this->FlatUSPS',
									'" . (int) $this->FlatCombine . "' )";

            $res = $db->query( $query );
            $db->unlock();
			$this->ID = $nextID;
        }
        else
        {
            $query = "UPDATE eZTrade_Product SET
		                         Name='$name',
                                 Contents='$contents',
                                 Keywords='$keywords',
                                 ProductNumber='$productNumber',
                                 CatalogNumber='$catalogNumber',
                                 Price=$price,
								 ListPrice=$listPrice,
                                 ShowPrice='" . (int) $showPrice . "',
                                 ShowProduct='" . (int) $showProduct . "',
                                 Discontinued='" . (int) $discontinued . "',
                                 ExternalLink='$this->ExternalLink',
                                 IsHotDeal='" . (int) $this->IsHotDeal . "',
								 Weight='" . (int) $this->Weight . "',
                                 VATTypeID='" . (int) $this->VATTypeID . "',
								 BoxTypeID='" . (int) $this->BoxTypeID . "',
                                 ShippingGroupID='" . (int) $this->ShippingGroupID . "',
                                 ProductType='" . (int) $this->ProductType . "',
                                 Published=Published,
                                 ExpiryTime='" . (int) $this->ExpiryTime . "',
								 StockDate='" . (int) $this->StockDate . "',
                                 IncludesVAT='" . (int) $this->IncludesVAT . "',
                                 FlatUPS='$this->FlatUPS',
                                 FlatUSPS='$this->FlatUSPS',
								 FlatCombine='" . (int) $this->FlatCombine . "'
                                 WHERE ID='$this->ID'
                                 ";

            $res = $db->query( $query );
        }

        if ( $res == false )
        {
            $db->rollback( );
        }
        else
            $db->commit();

        return true;
    }

    /*!
      Fetches the object information from the database.
    */
    function get( $id="", $categoryID = false )
    {
        $db = eZDB::globalDatabase();
        $ret = false;

        if ( $id != "" )
        {
            $permissionTableSQL = "";
            $permissionSQL = "";
            if ( is_Numeric( $categoryID ) )
            {
                $permissionSQLArray = eZProductCategory::generatePermissionSQL( false );
                $permissionTableSQL = $permissionSQLArray["TableSQL"];
                $permissionSQL = $permissionSQLArray["SQL"];
            }
            $query = "SELECT eZTrade_Product.* FROM eZTrade_Product $permissionTableSQL WHERE $permissionSQL  eZTrade_Product.ID='$id'";

            $db->array_query( $category_array, $query );
            if ( count( $category_array ) > 1 )
            {
                die( "Error: Category's with the same ID was found in the database. This shouldent happen." );
            }
            else if ( count( $category_array ) == 1 )
            {
                $this->ID =& $category_array[0][$db->fieldName( "ID" )];
                $this->Name =& $category_array[0][$db->fieldName( "Name" )];
                $this->Contents =& $category_array[0][$db->fieldName( "Contents" )];
                $this->Keywords =& $category_array[0][$db->fieldName( "Keywords" )];
                $this->ProductNumber =& $category_array[0][$db->fieldName( "ProductNumber" )];
                $this->CatalogNumber =& $category_array[0][$db->fieldName( "CatalogNumber" )];
                $this->ExternalLink =& $category_array[0][$db->fieldName( "ExternalLink" )];
                $this->Price =& $category_array[0][$db->fieldName( "Price" )];
				$this->ListPrice =& $category_array[0][$db->fieldName( "ListPrice" )];
                $this->IsHotDeal =& $category_array[0][$db->fieldName( "IsHotDeal" )];
				$this->Weight =& $category_array[0][$db->fieldName( "Weight" )];
                $this->RemoteID =& $category_array[0][$db->fieldName( "RemoteID" )];
                $this->VATTypeID =& $category_array[0][$db->fieldName( "VATTypeID" )];
				$this->BoxTypeID =& $category_array[0][$db->fieldName( "BoxTypeID" )];
                $this->ShippingGroupID =& $category_array[0][$db->fieldName( "ShippingGroupID" )];
                $this->ProductType =& $category_array[0][$db->fieldName( "ProductType" )];
                $this->ExpiryTime =& $category_array[0][$db->fieldName( "ExpiryTime" )];
                $this->StockDate =& $category_array[0][$db->fieldName( "StockDate" )];
                $this->IncludesVAT =& $category_array[0][$db->fieldName( "IncludesVAT" )];
                $this->FlatUPS =& $category_array[0][$db->fieldName( "FlatUPS" )];
                $this->FlatUSPS =& $category_array[0][$db->fieldName( "FlatUSPS" )];
				$this->FlatCombine =& $category_array[0][$db->fieldName( "FlatCombine")];
                if ( $this->Price == "NULL" )
                    unset( $this->Price );
                if ( $this->ListPrice == "NULL" )
                    unset( $this->ListPrice );
                if ( $category_array[0][ $db->fieldName( "ShowPrice" )] == 1 )
                    $this->ShowPrice = true;
                else
                    $this->ShowPrice = false;

                if ( $category_array[0][$db->fieldName( "ShowProduct" )] == 1 )
                    $this->ShowProduct = true;
                else
                    $this->ShowProduct = false;

                if ( $category_array[0][$db->fieldName( "Discontinued" )] == 1 )
                    $this->Discontinued = true;
                else
                    $this->Discontinued = false;
                $ret = true;
            }
        }
        return $ret;
    }

    /*!
      Hydrates this product from an already-fetched DB row array.
      Used by products() bulk-load to avoid N individual SELECT queries.
    */
    function hydrateRow( $row, $db )
    {
        $this->ID              = $row[$db->fieldName( "ID" )];
        $this->Name            = $row[$db->fieldName( "Name" )];
        $this->Contents        = $row[$db->fieldName( "Contents" )];
        $this->Keywords        = $row[$db->fieldName( "Keywords" )];
        $this->ProductNumber   = $row[$db->fieldName( "ProductNumber" )];
        $this->CatalogNumber   = $row[$db->fieldName( "CatalogNumber" )];
        $this->ExternalLink    = $row[$db->fieldName( "ExternalLink" )];
        $this->Price           = $row[$db->fieldName( "Price" )];
        $this->ListPrice       = $row[$db->fieldName( "ListPrice" )];
        $this->IsHotDeal       = $row[$db->fieldName( "IsHotDeal" )];
        $this->Weight          = $row[$db->fieldName( "Weight" )];
        $this->RemoteID        = $row[$db->fieldName( "RemoteID" )];
        $this->VATTypeID       = $row[$db->fieldName( "VATTypeID" )];
        $this->BoxTypeID       = $row[$db->fieldName( "BoxTypeID" )];
        $this->ShippingGroupID = $row[$db->fieldName( "ShippingGroupID" )];
        $this->ProductType     = $row[$db->fieldName( "ProductType" )];
        $this->ExpiryTime      = $row[$db->fieldName( "ExpiryTime" )];
        $this->StockDate       = $row[$db->fieldName( "StockDate" )];
        $this->IncludesVAT     = $row[$db->fieldName( "IncludesVAT" )];
        $this->FlatUPS         = $row[$db->fieldName( "FlatUPS" )];
        $this->FlatUSPS        = $row[$db->fieldName( "FlatUSPS" )];
        $this->FlatCombine     = $row[$db->fieldName( "FlatCombine" )];
        if ( $this->Price    == "NULL" ) unset( $this->Price );
        if ( $this->ListPrice == "NULL" ) unset( $this->ListPrice );
        $this->ShowPrice    = ( $row[$db->fieldName( "ShowPrice" )]    == 1 );
        $this->ShowProduct  = ( $row[$db->fieldName( "ShowProduct" )]  == 1 );
        $this->Discontinued = ( $row[$db->fieldName( "Discontinued" )] == 1 );
    }

    /*!
      Deletes a eZProduct object from the database.

    */
    function delete()
    {
        $db = eZDB::globalDatabase();
        $qry_array = array();
        $db->begin();

        if ( isset( $this->ID ) )
        {
            echo "Removing: ". $this->ID;
            $res[] = $db->query( "DELETE FROM eZTrade_ProductTypeLink WHERE ProductID='$this->ID'" );
            $res[] = $db->query( "DELETE FROM eZTrade_AttributeValue WHERE ProductID='$this->ID'" );

            $res[] = $db->query( "DELETE FROM eZTrade_ProductCategoryLink WHERE ProductID='$this->ID'" );
            $res[] = $db->query( "DELETE FROM eZTrade_ProductCategoryDefinition WHERE ProductID='$this->ID'" );

            $res[] = $db->query( "DELETE FROM eZTrade_ProductImageLink WHERE ProductID='$this->ID'" );
            $res[] = $db->query( "DELETE FROM eZTrade_ProductImageDefinition WHERE ProductID='$this->ID'" );
			$res[] = $db->query( "DELETE FROM eZTrade_ProductForumLink WHERE ProductID='$this->ID'" );

            $db->array_query( $qry_array, "SELECT QuantityID FROM eZTrade_ProductQuantityDict
                                                       WHERE ProductID='$this->ID'" );
            foreach( $qry_array as $row )
            {
                $id = $row[$db->fieldName( "QuantityID" )];
                $res[] = $db->query( "DELETE FROM eZTrade_Quantity WHERE ID='$id'" );
            }
            $res[] = $db->query( "DELETE FROM eZTrade_ProductQuantityDict WHERE ProductID='$this->ID'" );

            $db->commit();
            $db->begin();
            $options = $this->options();
            foreach ( $options as $option )
            {
                $option->delete();
            }

            $query = "DELETE FROM eZTrade_Product WHERE ID='$this->ID';";
            $res[] = $db->query( $query );

            if ( in_array( false, $res ) )
                $db->rollback( );
            else
                $db->commit();
        }
        return true;
    }

    /*!
      Returns the object ID to the product. This is the unique ID stored in the database.
    */
    function id()
    {
        return $this->ID;
    }

    /*!
      Returns the name of the product.
    */
    function name( )
    {
       // return htmlspecialchars( $this->Name );
       return stripslashes( $this->Name ?? '' );
    }

    /*!
      Returns the remote ID of the product.
    */
    function remoteID( )
    {
       return $this->RemoteID;
    }


    /*!
      Returns the price of the product.
    */
    function price()
    {
        return $this->Price;
    }

    /*!
      Returns the manufacturer's list 'price of the product.
    */
    function listPrice()
    {
        return $this->ListPrice;
    } 
	
    /*!
      Returns the flat UPS shipping amount for the product.
    */
    function flatUps()
    {
        return $this->FlatUPS;
    } 	

    /*!
      Returns the flat USPS shipping amount for the product.
    */
    function flatUsps()
    {
        return $this->FlatUSPS;
    } 

    /*!
      Returns bool value indicating if the flat shipped product should be combined with others if purchased in a group.
    */
    function flatCombine()
    {
        return $this->FlatCombine;
    } 
    /*!
      Returns the correct price of the product based on the logged in user, and the
      VAT status and use.
    */
    function correctPrice( $calcVAT, $withPriceGroups = true )
    {
        // Instance cache: called redundantly from localePrice→correctPriceRange→correctPrice
        // and again directly from productlist.php price block.
        $cacheKey = ( $calcVAT ? '1' : '0' ) . '|' . ( $withPriceGroups ? '1' : '0' );
        if ( isset( $this->correctPriceCache[$cacheKey] ) ) return $this->correctPriceCache[$cacheKey];

        $db = eZDB::globalDatabase();
        $inUser = eZUser::currentUser();
        $price = 0;

        if ( is_a( $inUser, "eZUser" ) && $withPriceGroups == true )
        {
            $groups = eZPriceGroup::priceGroups( $inUser, false );

            $priceIdArr = eZPriceGroup::prices( $this->ID );

            for( $i=0; $i< count( $priceIdArr ); $i++ )
            {
                $priceId = $priceIdArr[$i][$db->fieldName( "PriceID" )];

                if ( in_Array( $priceId, $groups ) )
                {
                    $tmpPrice = eZPriceGroup::correctPrice( $this->ID, $priceId );

                    if ( $tmpPrice < $price || !$price )
                        $price = $tmpPrice;
                }
            }
        }

        if ( empty( $price ) || $price == 0 )
        {
            $price = $this->Price;
        }

        $vatType = $this->vatType();

        if ( $calcVAT == true )
        {
            if ( $this->excludedVAT() )
            {
                $vatType = $this->vatType();
                $vat = 0;

                if ( $vatType )
                {
                    $vat = $vatType->value();
                }

                $price = ( $price * $vat / 100 ) + $price;
            }
        }
        else
        {
            if ( $this->includesVAT() )
            {
                $vatType = $this->vatType();
                $vat = 0;

                if ( $vatType )
                {
                    $vat = $vatType->value();
                }

                $price = $price - ( $price / ( $vat + 100 ) ) * $vat;

            }
        }
       $this->correctPriceCache[$cacheKey] = $price;
       return $price;
    }

    /*!
      Returns the correct localized savings of the product.
    */
    function localeSavings( $calcVAT )
    {
        $inUser = eZUser::currentUser();
        $ini = eZINI::instance( 'site.ini' );
        $inLanguage = $ini->variable( "eZTradeMain", "Language" );

        $locale = new eZLocale( $inLanguage );
        $currency = new eZCurrency();

        $price = $this->correctSavings( $calcVAT );
        $currency->setValue( $price );
        $returnString = $locale->format( $currency );

        return $returnString;
    }

    /*!
      Returns the savings of the product based on the logged in user, and the
      VAT status and use.
    */
    function correctSavings( $calcVAT )
    {
        $db = eZDB::globalDatabase();
        $inUser = eZUser::currentUser();
        $maxPrice = 0;
        $price = 0;

        if ( is_a( $inUser, "eZUser" ) )
        {
            $groups = eZPriceGroup::priceGroups( $inUser, false );
            $priceIdArr = eZPriceGroup::prices( $this->ID );

            for( $i=0; $i< count( $priceIdArr ); $i++ )
            {
                $priceId = $priceIdArr[$i][$db->fieldName( "PriceID" )];
                if ( in_Array( $priceId, $groups ) )
                {
                    $tmpPrice = eZPriceGroup::correctPrice( $this->ID, $priceId );
                    if ( $tmpPrice < $price || !$price )
                    {
                        $price = $tmpPrice;
                    }
                    if ( $tmpPrice <= $maxPrice )
                    {
                        $maxPrice = $tmpPrice;
                    }
                }
            }
        }

        if ( empty( $price ) )
        {
            $price = $this->Price;
        }

        if (  $maxPrice <= $price )
        {
            $maxPrice = $this->Price;
        }

        if ( $maxPrice > $price )
        {
            $savings = $maxPrice - $price;
        }
        else
        {
            $savings = 0;
        }

        $vatType = $this->vatType();

        if ( $calcVAT == true )
        {
            if ( $this->excludedVAT() )
            {
                $vatType = $this->vatType();
                $vat = 0;

                if ( $vatType )
                {
                    $vat = $vatType->value();
                }

                $savings = ( $savings * $vat / 100 ) + $savings;
            }
        }
        else
        {
            if ( $this->includesVAT() )
            {
                $vatType = $this->vatType();
                $vat = 0;

                if ( $vatType )
                {
                    $vat = $vatType->value();
                }

                $savings = $savings - ( $savings / ( $vat + 100 ) ) * $vat;

            }
       }


        return $savings;
    }

    /*!
      Returns the correct price range of the product based on the logged in user, and the
      VAT status and use.
    */
    function correctPriceRange( $calcVAT, $withPriceGroups = true )
    {
        $inUser = eZUser::currentUser();

        if ( !is_a( $inUser, "eZUser" ) )
        {
            $inUser = new eZUser();
        }
        if ( $withPriceGroups == true )
            $groups = eZPriceGroup::priceGroups( $inUser, false );
        else
            $groups = array();

        $options = $this->options();

        $lowPrice = 0;
        $maxPrice = 0;

        foreach ( $options as $option )
        {
            $tmpLowPrice = eZPriceGroup::lowestPrice( $this->ID, $groups, $option->id() );
            $tmpMaxPrice = eZPriceGroup::highestPrice( $this->ID, $groups, $option->id() );

            $lowPrice += $tmpLowPrice;

            $maxPrice += $tmpMaxPrice;
        }

        $vat = $this->vatPercentage();
        $productHasVAT = $this->includesVAT();
        if ( $calcVAT == true )
        {
            if ( $productHasVAT == false )
            {
                $lowPrice = ( $lowPrice * $vat / 100 ) + $lowPrice;
                $maxPrice = ( $maxPrice * $vat / 100 ) + $maxPrice;
            }
        }
        else
        {
            if ( $productHasVAT == true )
            {
                $lowPrice = $lowPrice - ( $lowPrice / ( $vat + 100  ) ) * $vat;
                $maxPrice = $maxPrice - ( $maxPrice / ( $vat + 100  ) ) * $vat;
            }

        }


        $lowPrice += $this->correctPrice( $calcVAT, $withPriceGroups );
        $maxPrice += $this->correctPrice( $calcVAT, $withPriceGroups );

        $price["max"] = $maxPrice;
        $price["min"] = $lowPrice;
        return $price;
    }

    /*!
      Returns the correct localized price of the product.
    */
    function localePrice( $calcVAT, $withPriceGroups = true )
    {
        $inUser = eZUser::currentUser();
        $ini = eZINI::instance( 'site.ini' );
        $inLanguage = $ini->variable( "eZTradeMain", "Language" );

        $locale = new eZLocale( $inLanguage );
        $currency = new eZCurrency();

        if ( $this->hasOptions() )
        {
            $highCurrency = new eZCurrency();
            $lowCurrency = new eZCurrency();

            $prices = $this->correctPriceRange( $calcVAT, $withPriceGroups );
            $highCurrency->setValue( $prices["max"] );
            $lowCurrency->setValue( $prices["min"] );
            if (  $prices["min"] !=  $prices["max"] )
                $returnString = $locale->format( $lowCurrency ) . " - " .$locale->format( $highCurrency );
            else
                $returnString = $locale->format( $highCurrency );
        }
        else
        {
            $price = $this->correctPrice( $calcVAT, $withPriceGroups );
            $currency->setValue( $price );
            $returnString = $locale->format( $currency );
        }

        return $returnString;
    }

    /*!
      Returns the price of the product.
    */
    function hasPrice()
    {
       return isset( $this->Price );
    }

    /*!
      Returns the price of the product exclusive VAT ( prive - VAT value ).

      If a value is given as argument this value is used for VAT calculation.
      This is used in carts where you have multiple products and prices on options.
    */
    function priceExVAT( $price="", $calcVAT = true )
    {
       if ( $price == "" )
       {
           $calcPrice = $this->Price;
       }
       else
       {
           $calcPrice = $price;
       }

       $vatType = $this->vatType();

       if ( $this->includesVAT() )
        {
           $vat = 0;

           if ( $vatType )
           {
               $value = $vatType->value();

               $vat = ( $calcPrice / ( $value + 100  ) ) * $value;
           }

           $priceExVat = $calcPrice - $vat;
        }


       return $priceExVat;
    }

    /*!
      Returns the price of the product included VAT ( prive + VAT value ).

      If a value is given as argument this value is used for VAT calculation.
      This is used in carts where you have multiple products and prices on options.
    */
    function priceIncVAT( $price="" )
    {
       if ( $price == "" )
       {
           $calcPrice = $this->Price;
       }
       else
       {
           $calcPrice = $price;
       }

        $vatType = $this->vatType();

        $vat = 0;

        $priceExVat = $calcPrice;

        if ( $this->excludedVAT() )
        {
            if ( $vatType )
            {
                $value = $vatType->value();

                $vat = $priceExVat / 100 * $value ;
            }

        }
        else
        {
            if ( $vatType )
            {
                $value = $vatType->value();
                $vat = $calcPrice /  ( 100 + $value ) * $value;
                $priceExVat = $calcPrice - ( $calcPrice / ( 100 + $value ) * $value);
            }
        }
        $returnArray = array( "Price" => $priceExVat, "VAT" => $vat );
        return $returnArray;
    }

    /*!
        Returns the VAT percentage of this product
     */
    function vatPercentage()
    {
        $vatType = $this->vatType();
        if ( $vatType )
            return $vatType->value();
    }

    /*!
     Obsolete. Use addVAT() or extractVAT() instead.
    */
    function vat( $price="" )
    {
        return $this->extractVAT( $price );
    }

    function extractVAT( $price="" )
    {
       if ( $price == "" )
       {
           $calcPrice = $this->Price;
       }
       else
       {
           $calcPrice = $price;
       }

        $vatType = $this->vatType();
        $vat = 0;
        if ( $this->includesVAT() )
        {
           if ( $vatType )
           {
               $value = $vatType->value();
               $vat = ( $calcPrice / ( $value + 100  ) ) * $value;
           }
        }
        else
        {
           if ( $vatType )
           {
               $value = $vatType->value();
               $vat = $calcPrice - ( $calcPrice / $value + 100 );
          }
        }
        return $vat;
    }

    /*!
      Returns the VAT value of the product.

      If a value is given as argument this value is used for VAT calculation.
      This is used in carts where you have multiple products and prices on options.
    */
    function addVAT( $price="" )
    {
       if ( $price == "" )
       {
           $calcPrice = $this->Price;
       }
       else
       {
           $calcPrice = $price;
       }

       $vatType = $this->vatType();
       $vat = 0;
       if ( $vatType )
       {
           $value = $vatType->value();
           $vat = ( $calcPrice * $value ) / 100;
       }

       return $vat;
    }

    /*!
      Returns the product type.

      1 = normal product
      2 = voucher
    */
    function productType( $price="" )
    {
       return $this->ProductType;
    }

    /*!
      Returns the products expiry time
    */
    function expiryTime()
    {
        return $this->ExpiryTime;
    }

    /*!
      Returns the products expected stock date
    */
    function stockDate()
    {
        return $this->StockDate;
    }

    /*!
      Sets the product type.

      1 = normal product
      2 = voucher
    */
    function setProductType( $type=1 )
    {
        $this->ProductType = $type;
    }

    /*!
      Sets the total quantity of the product.
    */
    function setTotalQuantity( $quantity )
    {
        $id = $this->ID;
        $db = eZDB::globalDatabase();
        $db->array_query( $qry_array,
                          "SELECT Q.ID
                           FROM eZTrade_Quantity AS Q, eZTrade_ProductQuantityDict AS PQD
                           WHERE Q.ID=PQD.QuantityID AND ProductID='$id'" );
        $db->begin();
        $res[] = $db->query( "DELETE FROM eZTrade_ProductQuantityDict WHERE ProductID='$id'" );

        $db->commit();
        $db->begin();
        foreach( $qry_array as $row )
        {
            $q_id = $row[$db->fieldName( "ID" )];
            $res[] = $db->query( "DELETE FROM eZTrade_Quantity WHERE ID='$q_id'" );
        }
        if ( is_bool( $quantity ) and !$quantity )
            return;

        $db->lock( "eZTrade_Quantity" );
        $nextQuantityID = $db->nextID( "eZTrade_Quantity", "ID" );
        $res[] = $db->query( "INSERT INTO eZTrade_Quantity ( ID, Quantity ) VALUES ('" . (int) $nextQuantityID . "','" . (int) $quantity . "')" );
        $q_id = $nextQuantityID;
        $db->lock( "eZTrade_ProductQuantityDict" );
        $res[] = $db->query( "INSERT INTO eZTrade_ProductQuantityDict ( ProductID, QuantityID ) VALUES ('" . (int) $id . "','" . (int) $q_id . "')" );

        $db->unlock();

        if ( in_array( false, $res ) )
            $db->rollback();
        else
            $db->commit();
    }

    /*!
      Sets the expiry time for this product
    */
    function setExpiryTime( $time )
    {
        $this->ExpiryTime = $time;
    }

    /*!
      Sets the expiry time for this product
    */
    function setStockDate( $time )
    {
        $this->StockDate = $time;
    }

    /*!
      \static
      Returns the total quantity of this product.
    */
    function totalQuantity( $id = false )
    {
        if ( !$id )
            $id = $this->ID;
        $db = eZDB::globalDatabase();
        $db->array_query( $qry_array,
                          "SELECT Q.Quantity
                           FROM eZTrade_Quantity AS Q, eZTrade_ProductQuantityDict AS PQD
                           WHERE Q.ID=PQD.QuantityID AND ProductID='$id'" );

        $quantity = 0;
        if ( count( $qry_array ) > 0 )
        {
            foreach( $qry_array as $row )
            {
                if ( $row[$db->fieldName( "Quantity" )] == "NULL" )
                    return false;
                $quantity += $row[$db->fieldName( "Quantity" )];
            }
        }
        else
            return false;
        return $quantity;
    }

    /*!
      \static
      Returns true if the product has some sort of quantity which can be bought.
    */
    function hasQuantity( $require = true, $id = false )
    {
        if ( !$id )
            $id = $this->ID;
        $quantity = eZProduct::totalQuantity( $id );

        if ( is_bool($quantity) or !$require or ( $require and $quantity > 0 ) )
            return true;
        return false;
    }

    /*!
      Returns a textual version of the quantity, this allows a site to hide the
      exact quantity but instead give indications.
      If no named quantity can be found the quantity is returned.
    */
    static public function namedQuantity( $quantity )
    {
        $db = eZDB::globalDatabase();
        $name = false;
        if ( is_bool( $quantity ) and !$quantity )
        {
            $db->array_query( $qry_array, "SELECT Name FROM eZTrade_QuantityRange
                                       WHERE MaxRange=-1", array( "Limit" => 1 ), 1 );

            if ( count( $qry_array ) == 1 )
            {
                $name = $qry_array[0][$db->fieldName( "Name" )];
            }
        }
        else
        {
            $db->array_query( $qry_array, "SELECT Name FROM eZTrade_QuantityRange
                                       WHERE MaxRange IS NOT NULL AND MaxRange>=$quantity
                                       ORDER BY MaxRange", array( "Limit" => 1 ), 1 );
            $name = "";
            if ( count( $qry_array ) == 1 )
            {
                $name = $qry_array[0][$db->fieldName( "Name" )];
            }
            else
            {
                $db->array_query( $qry_array, "SELECT Name FROM eZTrade_QuantityRange
                                           WHERE MaxRange IS NULL", array( "Limit" => 1 ), 1 );
                if ( count( $qry_array ) == 1 )
                    $name = $qry_array[0][$db->fieldName( "Name" )];
                else
                    $name = $quantity;
            }
        }
        return $name;
    }

    /*!
      Returns the keywords of the product.
    */
    function keywords( )
    {
        if ( !is_null( $this->Keywords ) )
            return htmlspecialchars( $this->Keywords );
        else
            return false;
    }

    /*!
      Returns the product number of the product.
    */
    function productNumber( )
    {
        if ( !is_null( $this->ProductNumber ) )
            return htmlspecialchars( $this->ProductNumber );
        else
            return false;

    }
    /*!
      Returns the catalog product number of the product.
    */
    function catalogNumber( )
    {
        if ( is_null( $this->CatalogNumber ) )
            return false;

        return htmlspecialchars( string: $this->CatalogNumber );
    }
    /*!
      Returns the XML contents of the product.
    */
    function contents( )
    {
        return stripslashes($this->Contents);
    }    

    // returns Box Type ID
    function BoxTypeID( )
    {
        return $this->BoxTypeID;
    }

    /*!
      Returns the introduction to the product.

      This introduction is rendered from the XML contents. If you want to
      use another configuration you must render this from the Contents field
      manualli with the eZArticleRenderer class.
    */
    function brief( )
    {
        if ( $this->briefCache !== null ) return $this->briefCache;
        // include_once( "ezarticle/classes/ezarticlerenderer.php" );
        $renderer = new eZArticleRenderer( $this );
        $articleContents = $renderer->renderPage( 0 );
        $this->briefCache = $articleContents[0];
        return $this->briefCache;
    }    

    function briefPlain( )
    {
        //include_once( "ezarticle/classes/ezarticlegenerator.php" );
        //include_once( "ezarticle/classes/ezarticlerenderer.php" );

        // $renderer = new eZArticleRenderer( $this );
        // $articleContents = $renderer->renderPage( -1 );
	/*
        $generator = new eZArticleGenerator( );
	$articleContents = $generator->decodeXML( $this->content);

        $generator = new eZArticleGenerator();
        $contentsArray = $generator->decodeXML( $product->contents() );
	*/
	/*
	$renderer = new eZArticleRenderer( $this );
        $articleContents = $renderer->renderPage( -1 );
	*/

	$generator = new eZArticleGenerator();
        $articleContents = $generator->decodeXML( $this->Contents );

	//	print_r($contentsArray); exit();

        return $articleContents[0];
    }

    /*!
      Returns the description of the product.
    */
    function description( )
    {
        // include_once( "ezarticle/classes/ezarticlerenderer.php" );
        $renderer = new eZArticleRenderer( $this );
        $articleContents = $renderer->renderPage( -1 );

        return $articleContents[1];
    }

    function descriptionPlain( )
    {
	include_once( "ezarticle/classes/ezarticlegenerator.php" );
	include_once( "ezarticle/classes/ezarticlerenderer.php" );

        // $renderer = new eZArticleRenderer( $this );
        // $articleContents = $renderer->renderPage( 0 );
        /*
        $generator = new eZArticleGenerator( );
        $articleContents = $generator->decodeXML( $this->contents );

        $renderer = new eZArticleRenderer( $this );
        $articleContents = $renderer->renderPage( -1 );
        */

	$generator = new eZArticleGenerator();
	$articleContents = $generator->decodeXML( $this->Contents );

        return $articleContents[1];
    }

    /*!
      Returns the ShowPrice value. The Price should not be shown if this value
      is false.
    */
    function showPrice()
    {
        return $this->ShowPrice;
    }


    /*!
      Returns true if the product should be shown. False if not.
    */
    function showProduct()
    {
        return $this->ShowProduct;
    }

    /*!
      Returns true if the product is discontinued.
    */
    function discontinued()
    {
       return $this->Discontinued;
    }

    /*!
      Returns the external link to the product.
    */
    function externalLink()
    {
        if( $this->ExternalLink != "" )
            return htmlspecialchars( $this->ExternalLink );
        else
            return false;
    }
	
    /*!
      Returns the weight the product.
    */
    function weight()
    {
		$ini = eZINI::instance( 'site.ini' );
		if ( $this->Weight != 0 )
		       return $this->Weight;
		else return $ini->variable( "eZTradeMain", "DefaultWeight" );
    }

    /*!
      Returns true if the product is a hot deal.
      False if not.
    */
    function isHotDeal()
    {
       $ret = false;
       if ( $this->IsHotDeal == 1 )
       {
           $ret = true;
       }

       return $ret;
    }


    /*!
      Sets the product name.
    */
    function setName( $value )
    {
       $this->Name =& $value;
    }

    /*!
      Sets the remote ID.
    */
    function setRemoteID( $remoteID )
    {
       $this->RemoteID = $remoteID;
    }

    /*!
      Sets the brief description of the product.
    */
    function setBrief( $value )
    {
       $this->Brief = $value;
    }

    /*!
      Sets the product description.
    */
    function setDescription( $value )
    {
        $this->Description = $value;
    }
    /*!
        Sets the XML contents of the product.
    */
    function setContents( $value )
    {
        $this->Contents = $value;
    }

    /*!
      Sets the keywords.
    */
    function setKeywords( $value )
    {
       $this->Keywords = $value;
    }

    /*!
      Sets the product number.
    */
    function setProductNumber( $value )
    {
       $this->ProductNumber = $value;
    }

    /*!
      Sets the catalog product number.
    */
    function setCatalogNumber( $value )
    {
        $this->CatalogNumber = $value;
    }
    
    /*!
      Sets the product number.
    */
    function setPrice( $value )
    {
       $this->Price = $value;
       setType( $this->Price, "double" );
	   
    }

    /*!
      Sets the product manufacturer's list price'.
    */
    function setListPrice( $value )
    {
       $this->ListPrice = $value;
       setType( $this->ListPrice, "double" );
	   
    }

    /*!
      Sets the ShowPrice value.
    */
    function setShowPrice( $value )
    {
       $this->ShowPrice = $value;
       setType( $this->ShowPrice, "integer" );
    }

    /*!
      Sets the ShowProduct value.
    */
    function setShowProduct( $value )
    {
       $this->ShowProduct = $value;
       settype( $this->ShowProduct, "integer" );
    }

    /*!
      Sets the Discontinued value. This indicates that the product is no longer
      available. The product is still shown in the store.
    */
    function setDiscontinued( $value )
    {
       $this->Discontinued = $value;
       setType( $this->Discontinued, "integer" );
    }

    /*!
      Sets the external link.
    */
    function setExternalLink( $value )
    {
       $this->ExternalLink = $value;
    }

    /*!
      Sets the product weight.
    */
    function setWeight( $value )
    {
       $this->Weight = $value;
    }

    /*!
      Set the product to be a hot deal or not. True makes
      the product a hot deal, false it it just as an ordinary
      product.
    */
    function setIsHotDeal( $value )
    {
       if ( $value == true )
       {
           $this->IsHotDeal = 1;
       }
       else
       {
           $this->IsHotDeal = 0;
       }
    }
	/*!
	  Sets Flat UPS shipping (price or off)
	*/
	function setFlatUPS ( $value )
	{
		$this->FlatUPS = $value;	
	}
	
	/*!
	  Sets Flat USPS shipping (price or off)
	*/
	function setFlatUSPS ( $value )
	{
		$this->FlatUSPS = $value;	
	}

	/*!
	  Sets bool indicating if the flat-shipped product will combine shipping when purchased with other products.
	*/
	function setFlatCombine ( $value )
	{
		$this->FlatCombine = $value;	
    }

    /*!
      Adds a option to the product.
    */
    function addOption( $value )
    {
        if ( is_a( $value, "eZOption" ) )
        {
            $optionID = $value->id();
            $value->store();

            $db = eZDB::globalDatabase();
            $db->begin();
            $db->lock( "eZTrade_ProductOptionLink" );
            $nextID = $db->nextID( "eZTrade_ProductOptionLink", "ID" );
            $res = $db->query( "delete from eZTrade_ProductOptionLink where ProductID='$this->ID' AND OptionID='$optionID'" );
            $res = $db->query( "INSERT INTO eZTrade_ProductOptionLink ( ID, ProductID, OptionID ) VALUES ( '" . (int) $nextID . "', '" . (int) $this->ID . "', '" . (int) $optionID . "' )" );
            $db->unlock();
            if ( $res == false )
            {
                $db->rollback( );
            }
            else
                $db->commit();
        }
    }

    /*!
      Returns every option to a product as a array of eZOption objects.
    */
    function options()
    {
       // Instance-level cache: options() is called multiple times per product
       // (price range calculation + template loop both need the same data).
       if ( $this->optionsCache !== null ) return $this->optionsCache;

       $return_array = array();
       $option_array = array();
       $db = eZDB::globalDatabase();

       $db->array_query( $option_array, "SELECT OptionID FROM eZTrade_ProductOptionLink WHERE ProductID='$this->ID'" );
       for ( $i = 0; $i < count( $option_array ); $i++ )
       {
           $return_array[$i] = new eZOption( $option_array[$i][$db->fieldName( "OptionID" )], true );
       }

       $this->optionsCache = $return_array;
       return $return_array;
    }

    /*!
      Returns true if the product has options.
    */
    function hasOptions()
    {
       return count( $this->options() ) > 0;
    }

    /*!
      Adds an image to the product.
    */
    function addImage( $value, $placement = false )
    {
        $db = eZDB::globalDatabase();
        $image_array = array();
        $res = array();

        if( is_a( $value, "eZImage" ) )
            $value = $value->id();

        $db->query_single( $res, "SELECT count( * ) as Count FROM eZTrade_ProductImageLink WHERE ProductID='$this->ID' AND ImageID='$value'" );
        if( $res[$db->fieldName("Count")] == 0 )
        {
            $db->begin( );

            $db->lock( "eZTrade_ProductImageLink" );

            if ( is_bool( $placement ) )
            {
                $db->array_query( $image_array, "SELECT ID, ImageID, Placement, Created FROM eZTrade_ProductImageLink WHERE ProductID='$this->ID' ORDER BY Placement DESC" );

                

                if ( $image_array[0][$db->fieldName("Placement")] == "0" )
                {
                    $placement=1;
                    for ( $i=0; $i < count($image_array); $i++ )
                    {
                        $imageLinkID = $image_array[$i][$db->fieldName("ID")];
                        $db->query( "UPDATE eZTrade_ProductImageLink SET Placement='" . (int) $placement . "' WHERE ID='$imageLinkID'" );
                        $image_array[$i][$db->fieldName("Placement")] = $placement;
                        $placement++;
                    }
                }
                $placement = $image_array[0][$db->fieldName("Placement")] + 1;
            }

            $nextID = $db->nextID( "eZTrade_ProductImageLink", "ID" );
            $timeStamp = (new eZDateTime())->timeStamp( true );

            $res = $db->query( "INSERT INTO eZTrade_ProductImageLink
                         ( ID, ProductID, ImageID, Created, Placement )
                         VALUES
                         ( '" . (int) $nextID . "',  '" . (int) $this->ID . "', '" . (int) $value . "', '" . (int) $timeStamp . "', '" . (int) $placement . "' )" );

            $db->unlock();

            if ( $res == false )
                $db->rollback( );
            else
                $db->commit();
        }
    }

    /*!
      Deletes an image from the product.

      NOTE: the image does not get deleted from the image catalogue.
    */
    function deleteImage( $value )
    {
        if( is_a( $value, "eZImage" ) )
        {
            $imageID = $value->id();

            $db = eZDB::globalDatabase();
            $db->begin();
            $res[] = $db->query( "DELETE FROM eZTrade_ProductImageLink WHERE ProductID='$this->ID' AND ImageID='$imageID'" );
            $res[] = $db->query( "DELETE FROM eZTrade_ProductImageDefinition WHERE ProductID='$this->ID' AND MainImageID='$imageID'" );
            $res[] = $db->query( "DELETE FROM eZTrade_ProductImageDefinition WHERE ProductID='$this->ID' AND ThumbnailImageID='$imageID'" );
            if ( in_array( false, $res ) )
                $db->rollback();
            else
                $db->commit();
        }
    }

    /*!
      Returns every image to a product as a array of eZImage objects.
    */
    function images()
    {
        $return_array = array();
        $image_array = array();

        $db = eZDB::globalDatabase();
        $db->array_query( $image_array, "SELECT ID, ImageID, Placement FROM eZTrade_ProductImageLink WHERE ProductID='$this->ID' ORDER BY Created" );

        // convert the database if placement is not set
        if ( count( $image_array ) > 0 )
        {
            if ( $image_array[0][$db->fieldName("Placement")] == "0" )
            {
                $placement=1;
                for ( $i=0; $i < count($image_array); $i++ )
                {
                    $imageLinkID = $image_array[$i][$db->fieldName("ID")];
                    $db->query( "UPDATE eZTrade_ProductImageLink SET Placement='" . (int) $placement . "' WHERE ID='$imageLinkID'" );

                    $image_array[$i][$db->fieldName("Placement")] = $placement;
                    $placement++;
                }
            }
        }

        for ( $i=0; $i < count($image_array); $i++ )
        {
            $return_array[$i]["Image"] = new eZImage( $image_array[$i][$db->fieldName("ImageID")] );
            $return_array[$i]["Placement"] = $image_array[$i][$db->fieldName("Placement")];
        }

        return $return_array;
    }

    /*!
      Sets the main image for the product.

      The argument must be a eZImage object, or false to unset the main image.
    */
    function setMainImage( $image )
    {
        $db = eZDB::globalDatabase();
        $db->begin();
        if( is_a( $image, "eZImage" ) )
        {
            $imageID = $image->id();

            $db->array_query( $res_array, "SELECT COUNT(*) AS Number FROM eZTrade_ProductImageDefinition
                                                       WHERE
                                                       ProductID='$this->ID'" );

            if ( $res_array[0][$db->fieldName( "Number" )] == "1" )
            {
                $res[] = $db->query( "UPDATE eZTrade_ProductImageDefinition
                                         SET
                                         MainImageID='" . (int) $imageID . "'
                                         WHERE
                                         ProductID='$this->ID'" );
            }
            else
            {
                $db->lock( "eZTrade_ProductImageDefinition" );
                $res[] = $db->query( "INSERT INTO eZTrade_ProductImageDefinition
                                   ( ProductID, MainImageID )
                                   VALUES ( '" . (int) $this->ID . "', '" . (int) $imageID . "' )
                                   " );
                $db->unlock();
            }
        }
        else if ( $image == false )
        {
            $db->array_query( $res_array, "SELECT COUNT(*) AS Number FROM eZTrade_ProductImageDefinition
                                                       WHERE
                                                       ProductID='$this->ID'" );

            if ( $res_array[0][$db->fieldName( "Number" )] == "1" )
            {
                $res[] = $db->query( "UPDATE eZTrade_ProductImageDefinition
                                         SET
                                         MainImageID='0'
                                         WHERE
                                         ProductID='$this->ID'" );
            }
        }

        if ( in_array( false, $res ) )
            $db->rollback( );
        else
            $db->commit();
    }

    /*!
      Sets the thumbnail image for the product.

      The argument must be a eZImage object, or false to unset the thumbnail image.
    */
    function setThumbnailImage( $image )
    {
        $db = eZDB::globalDatabase();
        $db->begin();

        if( is_a( $image, "eZImage" ) )
        {
            $imageID = $image->id();

            $db->array_query( $res_array, "SELECT COUNT(*) AS Number FROM eZTrade_ProductImageDefinition
                                                       WHERE
                                                       ProductID='$this->ID'" );

            if ( $res_array[0][$db->fieldName( "Number" )] == "1" )
            {
                $res[] = $db->query( "UPDATE eZTrade_ProductImageDefinition
                                         SET
                                         ThumbnailImageID='" . (int) $imageID . "'
                                         WHERE
                                         ProductID='$this->ID'" );
            }
            else
            {
                $db->lock( "eZTrade_ProductImageDefinition" );

                $res[] = $db->query( "INSERT INTO eZTrade_ProductImageDefinition
                                   ( ProductID, ThumbnailImageID )
                                   VALUES
                                     ( '" . (int) $this->ID . "',
                                     '" . (int) $imageID . "' )" ) ;
                $db->unlock();
            }
        }
        else if ( $image == false )
        {
            $db->array_query( $res_array, "SELECT COUNT(*) AS Number FROM eZTrade_ProductImageDefinition
                                                       WHERE
                                                       ProductID='$this->ID'" );

            if ( $res_array[0][$db->fieldName( "Number" )] == "1" )
            {
                $res[] = $db->query( "UPDATE eZTrade_ProductImageDefinition
                                         SET
                                         ThumbnailImageID='0'
                                         WHERE
                                         ProductID='$this->ID'" );
            }
        }

        if ( in_array( false, $res ) )
            $db->rollback( );
        else
            $db->commit();
    }

    /*!
      Returns the main image of the product as a eZImage object.

      false (0) is returned if no main image is found.
    */
    function mainImage( )
    {
        $db = eZDB::globalDatabase();
        $ret = false;
        $res = $db->array_query( $res_array, "SELECT * FROM eZTrade_ProductImageDefinition
                                     WHERE
                                     ProductID='$this->ID'
                                   " );

        if ( count( $res_array ) == 1 )
        {
            if ( $res_array[0][$db->fieldName( "MainImageID" )] != "NULL" )
            {
                $ret = new eZImage( $res_array[0][$db->fieldName( "MainImageID" )], false );
            }
        }

        return $ret;
    }

    /*!
      Returns the thumbnail image of the product as a eZImage object.
    */
    /*!
      Batch pre-warms the thumbnail cache for a list of product IDs.
      Loads all ProductImageDefinition rows in one IN() query, then batch-prefetches
      the eZImage records — eliminating up to N*2 individual SELECT queries per page.
    */
    static function prewarmThumbnails( array $ids )
    {
        if ( empty( $ids ) ) return;
        $db = eZDB::globalDatabase();
        $idList = implode( ',', array_map( 'intval', $ids ) );
        // Mark every requested ID as checked (default: no thumbnail)
        foreach ( $ids as $id )
            self::$thumbnailIDCache[$id] = false;

        $res = [];
        $db->array_query( $res, "SELECT ProductID, ThumbnailImageID FROM eZTrade_ProductImageDefinition WHERE ProductID IN ($idList)" );

        $imageIDs = [];
        foreach ( $res as $row )
        {
            $imageID   = $row[$db->fieldName( 'ThumbnailImageID' )];
            $productID = $row[$db->fieldName( 'ProductID' )];
            if ( is_numeric( $imageID ) )
            {
                self::$thumbnailIDCache[$productID] = $imageID;
                $imageIDs[] = (int) $imageID;
            }
        }
        // Batch-prefetch eZImage records so thumbnailImage() skips individual SELECTs
        if ( !empty( $imageIDs ) )
            eZImage::prefetch( $imageIDs );
    }

    function thumbnailImage( )
    {
        // Fast path: use image ID from prewarm cache if available
        if ( array_key_exists( $this->ID, self::$thumbnailIDCache ) )
        {
            $imageID = self::$thumbnailIDCache[$this->ID];
            return is_numeric( $imageID ) ? new eZImage( $imageID ) : false;
        }

        $db = eZDB::globalDatabase();
        $ret = false;

        $db->array_query( $res_array, "SELECT * FROM eZTrade_ProductImageDefinition
                                     WHERE
                                     ProductID='$this->ID'
                                   " );

        if ( count( $res_array ) == 1 )
        {
           if ( is_numeric( $res_array[0][$db->fieldName( "ThumbnailImageID" )] ) )
           {
               $ret = new eZImage( $res_array[0][$db->fieldName( "ThumbnailImageID" )], false );
           }
        }

        return $ret;

    }

    /*!
      Searches through every product and returns the result as an array
      of eZProduct objects.
    */
    function activeProductSearch( $query=false, $offset=false, $limit=false , $active=TRUE, $sortMode="time")
    {
        $db = eZDB::globalDatabase();
        $ret = array();
        $res_array = array();
        
		if ( $active==FALSE )
			$activeText="";
		else
			$activeText=" ShowProduct='1' AND ";

        // kracker: 6/12/2002: added sortMode to activeProductSearch, this creates a new paramiter dependancies for productsearch. 
        // ps does this actualy even check active status ? better add the code to do it hommie!
        
        switch( $sortMode )
        {
            case 1 :
            case "time" :
            {
                $OrderBy = "eZTrade_Product.Published DESC";
            }
            break;

            case 2 :
            case "alpha" :
            {
                $OrderBy = "eZTrade_Product.Name ASC";
            }
            break;


            case 3 :
            case "alphadesc" :
            {
                $OrderBy = "eZTrade_Product.Name DESC";
            }
            break;
        
            case 4 :
            case "absolute_placement" :
            {
                $OrderBy = "eZTrade_ProductCategoryLink.Placement ASC";
            }
            break;
            
            default :
            {
                $OrderBy = "eZTrade_Product.Published DESC";
            }
        } 


        $nonActiveCode = "";
        $discontinuedCode = "";

        // This looks like hardcoded logic which should be abstracted, tisk tisk.
        $fetchNonActive = false;
        $fetchDiscontinued = false;

        if ( $fetchNonActive == true && $fetchDiscontinued == true )
        {
            $nonActiveCode = "";
            $discontinuedCode = "";
        }
        elseif ( $fetchNonActive == false && $fetchDiscontinued == false)
        {
            $nonActiveCode = "AND ShowProduct='1'";
            $discontinuedCode = "AND Discontinued='0'";
        }
        elseif ( $fetchNonActive == false && $fetchDiscontinued == true)
        {
            $nonActiveCode = "AND ShowProduct='1'";
            $discontinuedCode = "AND Discontinued='1'";
        }
        elseif ( $fetchNonActive == true && $fetchDiscontinued == false)
        {
            $nonActiveCode = "";
            $discontinuedCode = "AND Discontinued='0'";
        }
        else
        {
            $nonActiveCode = "AND ShowProduct='1'";
            $discontinuedCode = "";
        }
        $query = "SELECT ID FROM eZTrade_Product
                                        WHERE
                                        Name LIKE '%$query%' OR
                                        Description LIKE '%$query%' OR
                                        ( ProductNumber LIKE '%$query%' ) OR
                                        ( CatalogNumber LIKE '%$query%' ) OR
                                       ( Keywords LIKE '%$query%' )
                                        $nonActiveCode
                                        $discontinuedCode 
                                        ORDER BY $OrderBy";

        $db->array_query( $res_array, $query,
                                             array( "Limit" => $limit, "Offset" => $offset ) );

        // $db->array_query( $res_array, "SELECT ID FROM eZTrade_Product
        //                              WHERE
        //                              ( Name LIKE '%$query%' ) OR
        //                              ( Description LIKE '%$query%' ) OR
        //                              ( Keywords LIKE '%$query%' )",
        //                              array( "Limit" => $limit, "Offset" => $offset ) );

       foreach ( $res_array as $product )
       {
           $ret[] = new eZProduct( $product[$db->fieldName( "ID" )] );
       }

       return $ret;
    }

    /*!
      Searches through every product and returns the result count
    */
    function activeProductSearchCount( $query, $active=TRUE )
    {
        $db = eZDB::globalDatabase();
        $ret = array();

		if ( $active==FALSE )
			$activeText="";
		else
			$activeText=" ShowProduct='1' AND ";

        $db->array_query( $res_array, "SELECT count(ID) AS Count FROM eZTrade_Product
                                     WHERE
									 $activeText
                                     (( Name LIKE '%$query%' ) OR
                                     ( Description LIKE '%$query%' ) OR
									 ( ProductNumber LIKE '%$query%' ) OR
                                     ( Keywords LIKE '%$query%' ))
                                   " );

        return $res_array[0][$db->fieldName( "Count" )];
    }

    /*!
      Search through the products.

      Returns the products as an array of eZProducts objects.
    */
    function extendedSearch( $priceLower, $priceHigher, $text, $offset=0, $limit=10, $categoryArrayID=array() )
    {
        $db = eZDB::globalDatabase();

        $products = array();

        if ( is_numeric( $priceLower )  )
        {
            $price = " AND eZTrade_Product.Price > $priceLower";
        }
        if ( is_numeric( $priceHigher )  )
        {
            $price .= " AND eZTrade_Product.Price < $priceHigher";
        }

        $text = trim( $text );
        if ( $text != "" )
        {
            $query = new eZQuery( array( "eZTrade_Product.Name", "eZTrade_Product.Keywords", "eZTrade_Product.Description" ), $text );
            if ( $price || $categorySQL )
                $text = "AND (" . $query->buildQuery()  . ")";
            else
                $text = "AND (" . $query->buildQuery()  . ")";
        }

        $tables = array();

        foreach ( $categoryArrayID as $cat )
        {
            $id = $cat[$db->fieldName( "id" )];
            $table = "eZTrade_ExtendedTemp$id";
            $tables[] = $table;
            $db->query( "CREATE TEMPORARY TABLE $table
                         ( ProductID int(11) NOT NULL, PRIMARY KEY( ProductID ) )" );
            $cats =& $cat["categories"];
            $catSQL = "";
            $i = 0;
            foreach ( $cats as $cat_item )
            {
                if ( $i > 0 )
                    $catSQL .= " OR ";
                $catSQL .= "eZTrade_ProductCategoryLink.CategoryID='$cat_item'";
                ++$i;
            }
            $db->query( "INSERT INTO $table(ProductID)
                         SELECT eZTrade_Product.ID FROM eZTrade_Product, eZTrade_ProductCategoryLink
                         WHERE eZTrade_Product.ID=eZTrade_ProductCategoryLink.ProductID AND ( $catSQL )
                         GROUP BY eZTrade_Product.ID" );
        }

        reset( $tables );
        list($key,$first_table) = each($tables);
        $i = 0;
        $table_sql = "";
        $table_from = ", $first_table";
        while( list($key,$table) = each($tables) )
        {
            if ( $i > 0 )
                $table_sql = " AND ";
            $table_sql .= "$first_table.ProductID=$table.ProductID";
            $table_from .= ", $table";
            ++$i;
        }
        if ( count( $tables ) > 0 )
            $table_sql = "( $table_sql )";

        $queryString = "SELECT eZTrade_Product.ID as PID
                        FROM eZTrade_Product, eZTrade_ProductCategoryLink $table_from
                        WHERE $table_sql $price $text AND
                        eZTrade_Product.ID = $first_table.ProductID GROUP BY PID" . $db->limitSQL( $limit, $offset );

        $db->array_query( $res_array, $queryString );

        if ( count ( $res_array ) > 0 )
        {
            foreach( $res_array as $productItem )
            {
                $products[] = new eZProduct( $productItem["PID"] );
            }
        }

        foreach( $tables as $table )
        {
            $db->query( "DROP TABLE $table" );
        }

        return $products;
    }


    /*!
      Search through the products and returns the count.
    */
    function extendedSearchCount( $priceLower, $priceHigher, $text, $categoryArrayID=array() )
    {
        $db = eZDB::globalDatabase();

        $db->begin();

        $products = array();

        if ( is_numeric( $priceLower )  )
        {
            $price = " AND eZTrade_Product.Price > $priceLower";
        }
        if ( is_numeric( $priceHigher )  )
        {
            $price .= " AND eZTrade_Product.Price < $priceHigher";
        }
        $text = trim( $text );
        if ( $text != "" )
        {
            $query = new eZQuery( array( "eZTrade_Product.Name", "eZTrade_Product.Keywords", "eZTrade_Product.Description" ), $text );
            if ( $price || $categorySQL )
                $text = "AND (" . $query->buildQuery()  . ")";
            else
                $text = "AND (" . $query->buildQuery()  . ")";
        }

        $tables = array();

        foreach( $categoryArrayID as $cat )
        {
            $id = $cat[$db->fieldName( "id" )];
            $table = "eZTrade_ExtendedTemp$id";
            $tables[] = $table;
            $db->query( "CREATE TEMPORARY TABLE $table
                         ( ProductID int(11) NOT NULL, PRIMARY KEY( ProductID ) )" );
            $cats =& $cat["categories"];
            $catSQL = "";
            $i = 0;
            foreach( $cats as $cat_item )
            {
                if ( $i > 0 )
                    $catSQL .= " OR ";
                $catSQL .= "eZTrade_ProductCategoryLink.CategoryID='$cat_item'";
                ++$i;
            }
            $db->query( "INSERT INTO $table(ProductID)
                         SELECT eZTrade_Product.ID FROM eZTrade_Product, eZTrade_ProductCategoryLink
                         WHERE eZTrade_Product.ID=eZTrade_ProductCategoryLink.ProductID AND ( $catSQL )
                         GROUP BY eZTrade_Product.ID" );
        }

        reset( $tables );
        list($key,$first_table) = each($tables);
        $i = 0;
        $table_sql = "";
        $table_from = ", $first_table";
        while( list($key,$table) = each($tables) )
        {
            if ( $i > 0 )
                $table_sql = " AND ";
            $table_sql .= "$first_table.ProductID=$table.ProductID";
            $table_from .= ", $table";
            ++$i;
        }
        if ( count( $tables ) > 0 )
            $table_sql = "( $table_sql )";

        $queryString = "SELECT count( DISTINCT eZTrade_Product.ID ) AS Count
                        FROM eZTrade_Product, eZTrade_ProductCategoryLink $table_from
                        WHERE $table_sql $price $text AND
                        eZTrade_Product.ID = $first_table.ProductID";
        $db->query_single( $res_array, $queryString );

        foreach( $tables as $table )
        {
            $db->query( "DROP TABLE $table" );
        }

        return $res_array[$db->fieldName( "Count" )];
    }


    /*!
      Returns the products set to hot deal.
    */
    function hotDealProducts( $limit = false )
    {
       $limit_text = '';
       if ( is_numeric( $limit ) and $limit >= 0 )
       {
           $limit_text = "array( \"Limit\" => $limit, \"Offset\" => 0 )";
       } 

       $permissionSQLArray = eZProductCategory::generatePermissionSQL( false );
       $permissionTableSQL = $permissionSQLArray["TableSQL"];
       $permissionSQL = $permissionSQLArray["SQL"];

       $ret = array();
       $db = eZDB::globalDatabase();
       $query = "SELECT eZTrade_Product.ID FROM eZTrade_Product $permissionTableSQL
                                     WHERE
                                     $permissionSQL IsHotDeal='1'  ORDER BY Name";
       $db->array_query( $res_array, $query, $limit_text );

       foreach ( $res_array as $product )
       {
           $ret[] = new eZProduct( $product[$db->fieldName( "ID" )] );
       }

       return $ret;

    }

    /*!
      Returns the products for a given product number (SKU)).
    */
    function findProductNumber( $id )
    {
        $db = eZDB::globalDatabase();
        
        $product = false;
        
        $db->array_query( $res, "SELECT ID FROM
                                            eZTrade_Product
                                            WHERE ProductNumber='$id'" );
        
        if ( count( $res ) == 1 )
        {
            $product = new eZProduct( $res[0][$db->fieldName( "ID" )] );
        }
        
        return $product;
    }
	

    /*!
      Returns the categrories a product is assigned to.

      The categories are returned as an array of eZProductCategory objects.
    */
    function categories( $as_object = true )
    {
       $db = eZDB::globalDatabase();

       $ret = array();
       $db->array_query( $category_array, "SELECT * FROM eZTrade_ProductCategoryLink WHERE ProductID='$this->ID'" );

       if ( $as_object )
       {
           foreach ( $category_array as $category )
           {
               $ret[] = new eZProductCategory( $category[$db->fieldName( "CategoryID" )] );
           }
       }
       else
       {
           foreach ( $category_array as $category )
           {
               $ret[] = $category[$db->fieldName( "CategoryID" )];
           }
       }

       return $ret;
    }


    /*!
      Removes every category assignments from the current product.
    */
    function removeFromCategories()
    {
        $db = eZDB::globalDatabase();
        $db->begin();

        $res = $db->query( "DELETE FROM eZTrade_ProductCategoryLink WHERE ProductID='$this->ID'" );
        eZDB::finish( $res, $db );

    }

    /*!
      Returns true if the product is assigned to the category given
      as argument. False if not.
     */
    function existsInCategory( $category )
    {
       $ret = false;
       if ( is_a( $category, "eZProductCategory" ) )
       {
           $db = eZDB::globalDatabase();
           $catID = $category->id();

           $db->array_query( $ret_array, "SELECT ID FROM eZTrade_ProductCategoryLink
                                    WHERE ProductID='$this->ID' AND CategoryID='$catID'" );

           if ( count( $ret_array ) == 1 )
           {
               $ret = true;
           }
       }
       return $ret;
    }

    /*!
      Set's the products defined category. This is the main category for the product.
      Additional categories can be added with eZProductCategory::addProduct();
    */
    function setCategoryDefinition( $value )
    {
       if ( is_a( $value, "eZProductCategory" ) )
       {
           $db = eZDB::globalDatabase();
           $res = array();
           $db->begin();

           $categoryID = $value->id();

           $db->query( "DELETE FROM eZTrade_ProductCategoryDefinition
                                     WHERE ProductID='$this->ID'" );

           $db->lock( "eZTrade_ProductCategoryDefinition" );
           $nextID = $db->nextID( "eZTrade_ProductCategoryDefinition", "ID" );

           $query = "INSERT INTO eZTrade_ProductCategoryDefinition
                    ( ID,
                    CategoryID,
                    ProductID )
                    VALUES
                    ( '" . (int) $nextID . "',
                    '" . (int) $categoryID . "',
                    '" . (int) $this->ID . "' )";

           $res[] = $db->query( $query );

           $db->unlock();
           $db->commit();

           return $res[0];
       }
    }

    /*!
      Returns the product's definition category.
    */
    function categoryDefinition( $as_object = true )
    {
        if ( array_key_exists( $this->ID, self::$catDefIDCache ) )
        {
            $catID = self::$catDefIDCache[$this->ID];
            if ( $catID === false ) return false;
            return $as_object ? new eZProductCategory( $catID ) : $catID;
        }

       $db = eZDB::globalDatabase();
       $res = array();

       $query = "SELECT CategoryID FROM
                        eZTrade_ProductCategoryDefinition
                        WHERE ProductID='$this->ID'";

       $db->array_query( $res, $query );
       $category = false;

       if ( count( $res ) == 1 )
       {
           $catID = $res[0][$db->fieldName( "CategoryID" )];
           self::$catDefIDCache[$this->ID] = $catID;
           if ( $as_object )
               $category = new eZProductCategory( $catID );
           else
               $category = $catID;
       }
       else
       {
           self::$catDefIDCache[$this->ID] = false;
           print( "<br><b>Failed to fetch product category definition for ID $this->ID</b><br>" );
           debug_print_backtrace();
       }

       return $category;
    }

    /*!
      Batch pre-warms the category definition cache for a list of product IDs.
      Eliminates N individual SELECT queries from categoryDefinition() calls.
    */
    static function prewarmCategoryDefinitions( array $ids )
    {
        if ( empty( $ids ) ) return;
        $db = eZDB::globalDatabase();
        // Mark all as checked (default: no definition found)
        foreach ( $ids as $id )
            if ( !array_key_exists( $id, self::$catDefIDCache ) )
                self::$catDefIDCache[$id] = false;
        $idList = implode( ',', array_map( 'intval', $ids ) );
        $res = [];
        $db->array_query( $res, "SELECT ProductID, CategoryID FROM eZTrade_ProductCategoryDefinition WHERE ProductID IN ($idList)" );
        foreach ( $res as $row )
            self::$catDefIDCache[ $row[$db->fieldName( 'ProductID' )] ] = $row[$db->fieldName( 'CategoryID' )];
    }

    /*!
      Sets the products type.
    */
    function setType( $type )
    {
       if ( is_a( $type, "eZProductType" ) )
       {
            $db = eZDB::globalDatabase();
            $db->begin();

            $typeID = $type->id();
            $db->array_query( $typeArray, "SELECT ID FROM eZTrade_ProductTypeLink WHERE ProductID='$this->ID'" );

            $res[] = $db->query( "DELETE FROM eZTrade_AttributeValue
                                     WHERE ProductID='$this->ID'" );

            if ( count( $typeArray ) == 0 )
            {
                $db->lock( "eZTrade_ProductTypeLink" );
                $nextID = $db->nextID( "eZTrade_ProductTypeLink", "ID" );
                $query = "INSERT INTO eZTrade_ProductTypeLink
                         ( ID,
                           TypeID,
                           ProductID )
                         VALUES
                         ( '" . (int) $nextID . "',
                           '" . (int) $typeID . "',
                           '" . (int) $this->ID . "' )";
                $db->unlock();
                $res[] = $db->query( $query );
            }
            else
            {
                $res[] = $db->query( "UPDATE eZTrade_ProductTypeLink SET
                                TypeID='" . (int) $typeID . "',
                                ProductID='" . (int) $this->ID . "'
                                WHERE ID='" . $typeArray[0][$db->fieldName( "ID" )] . "'" );
            }

            eZDB::finish( $res, $db );
       }
    }

    /*!
      Returns the product's type.
    */
    function type( )
    {
       $db = eZDB::globalDatabase();

       $db->array_query( $res, "SELECT TypeID FROM
                                            eZTrade_ProductTypeLink
                                            WHERE ProductID='$this->ID'" );

       $type = false;

       if ( count( $res ) == 1 )
       {
           $type = new eZProductType( $res[0][$db->fieldName( "TypeID" )] );
       }

       return $type;
    }

    /*!
      Removes the products type definition.
    */
    function removeType()
    {
       $db = eZDB::globalDatabase();
       $db->begin();

       // delete values
       $res[] = $db->query( "DELETE FROM eZTrade_AttributeValue
                                     WHERE ProductID='$this->ID'" );

       $res[] = $db->query( "DELETE FROM eZTrade_ProductTypeLink
                                     WHERE ProductID='$this->ID'" );
       eZDB::finish( $res, $db );

    }

    /*!
      Check if there are a product where RemoteID == $id. Return the product if true.
    */
    function getByRemoteID( $id )
    {
        $db = eZDB::globalDatabase();

        $product = false;

        $db->array_query( $res, "SELECT ID FROM
                                            eZTrade_Product
                                            WHERE RemoteID='$id'" );

        if ( count( $res ) == 1 )
        {
            $product = new eZProduct( $res[0][$db->fieldName( "ID" )] );
        }

        return $product;
    }

    /*!
      Returns the name of the product with the given id.
    */
    function productName( $id )
    {
        $db = eZDB::globalDatabase();
        $ret = false;

        if ( $id != "" )
        {
            $db->array_query( $product_array, "SELECT * FROM eZTrade_Product WHERE ID='$id'" );

            if( count( $product_array ) == 1 )
            {
                $ret =& $product_array[0][$db->fieldName( "Name" )];
            }
        }

        return $ret;
    }

    /*!
      Sets the VAT type.
    */
    function setVATType( $type )
    {
       $db = eZDB::globalDatabase();

       if ( is_a( $type, "eZVATType" ) )
       {
           $this->VATTypeID = $type->id();
       }
    }

    /*!
      Sets the box type.
    */
    function setBoxType( $type )
    {
       $db = eZDB::globalDatabase();

       if ( get_class( $type ) == "ezboxtype" )
       {
           $this->BoxTypeID = $type->id();
       }
	   elseif ($type="false")
	   		$this->BoxTypeID = -1;	   		
    }
	
	   /*!
      Returns the box type as a eZBoxType object.

      False if no type is not assigned.
    */
    function boxType( )
    {
       $db = eZDB::globalDatabase();

       $ret = false;
       if ( is_numeric( $this->BoxTypeID ) and ( $this->BoxTypeID > 0 ) )
       {
           $ret = new eZBoxType( $this->BoxTypeID );
       }
//	   else $ret = new eZBoxType( 1 );

       return $ret;
    }

    /*!
      Returns the VAT type.

      False if no type is assigned.
    */
    function vatType( )
    {
        // Instance cache: vatType() is called many times per product per request
        // (correctPrice, correctPriceRange, localePrice all invoke it).
        if ( $this->vatTypeCache !== null ) return $this->vatTypeCache;

        $user = eZUser::currentUser();
        $ret = new eZVATType();

        $ini = eZINI::instance( 'site.ini' );
        if ( $ini->variable( "eZTradeMain", "PricesIncVATBeforeLogin" ) == "enabled" )
            $useVAT = true;
        else
            $useVAT = false;

        if ( $ini->variable( "eZTradeMain", "CountryVATDiscrimination" ) == "enabled" )
            $CountryDisc = true;
        else
            $CountryDisc = false;


       if ( is_a ( $user, "eZUser" ) && $CountryDisc == true )
       {
           $mainAddress = $user->mainAddress();
           if ( is_a ( $mainAddress, "eZAddress" ) )
           {
               $country = $mainAddress->country();
               if ( ( is_a ( $country, "eZCountry" ) ) and ( $country->hasVAT() == true ) )
               {
                   $useVAT = true;
               }
               else
               {
                   $useVAT = false;
               }
           }

       }

        if ( is_a( $user, "eZUser" ) && $CountryDisc == true )
       {
           $mainAddress = $user->mainAddress();
           if ( is_a( $mainAddress , "eZAddress" ) )
           {
              $region = $mainAddress->region();
               if ( ( is_a ( $region, "eZRegion" ) ) and ( $region->hasVAT() == true ) )
               {
                   $useVAT = true;
               }
               else
               {
                   $useVAT = false;
               }
          }      
       }

       if ( ( $useVAT == true ) and ( is_numeric( $this->VATTypeID ) ) and ( $this->VATTypeID > 0 ) )
       {
           $ret = new eZVATType( $this->VATTypeID );
       }

       $this->vatTypeCache = $ret;
       return $ret;
    }

    /*!
      Sets the shipping group
    */
    function setShippingGroup( $group )
    {
       $db = eZDB::globalDatabase();

       if ( is_a( $group, "eZShippingGroup" ) )
       {
           $this->ShippingGroupID = $group->id();
       }
    }


    /*!
      Returns the shipping group as a eZShippingGroup object.

      False if no type is not assigned.
    */
    function shippingGroup( )
    {
       $db = eZDB::globalDatabase();

       $ret = false;
       if ( is_numeric( $this->ShippingGroupID ) and ( $this->ShippingGroupID > 0 ) )
       {
           $ret = new eZShippingGroup( $this->ShippingGroupID );
       }

       return $ret;
    }

    function priceRange( $id=false )
    {
        $db = eZDB::globalDatabase();

        if ( !$id )
            $id = $this->ID;

        $db->query_single( $priceRange, "SELECT ID FROM eZTrade_ProductPriceRange WHERE ProductID='$id'" );

        if ( isset( $priceRange[ (int) $db->fieldName( "ID" ) ] ) && is_numeric( $priceRange[ (int) $db->fieldName( "ID" ) ] ) )
            $ret = new eZProductPriceRange( $priceRange[ (int) $db->fieldName( "ID" ) ] );
        else
            $ret = new eZProductPriceRange();

        return $ret;
    }

    /*!
        Set the "includes vat" status. If true, the price stored in the database includes
        vat, if false the price stored exlcudes vat.

        This value must be checked and the correct values computed based on the state.
     */
    function setIncludesVAT( $inValue = true )
    {
        if ( $inValue == true )
        {
            $this->IncludesVAT = 1;
        }
        else
        {
            $this->IncludesVAT = 0;
        }
    }

    /*!
        Returns true if the prices of this product includes vat.
     */
    function includesVAT()
    {
        $ret = false;

        if ( $this->IncludesVAT == 1 )
        {
            $ret = true;
        }

        return $ret;
    }

    /*!
        Returns true if the prices of this product doesn't include vat.
     */
    function excludedVAT()
    {
        $ret = false;

        if ( $this->IncludesVAT == 0 )
        {
            $ret = true;
        }

        return $ret;
    }

    /*!
      Deletes all forms associated with the product.
    */
    function deleteForms()
    {
        $db = eZDB::globalDatabase();

        $ProductID = $this->ID;

        $query = "DELETE FROM eZTrade_ProductFormDict
                  WHERE ProductID=$ProductID
                  ";
        $db->query( $query );
    }


    /*!
      Adds a form to the product.
    */
    function addForm( $form )
    {
        $db = eZDB::globalDatabase();

        if( is_a( $form, "eZForm" ) )
        {
            $ProductID = $this->ID;
            $FormID = $form->id();

            $db->begin( );

            $db->lock( "eZTrade_ProductFormDict" );

            $nextID = $db->nextID( "eZTrade_ProductFormDict", "ID" );

            $query = "INSERT INTO eZTrade_ProductFormDict
                      ( ID, ProductID, FormID )
                      VALUES ( '" . (int) $nextID . "', '" . (int) $ProductID . "', '" . (int) $FormID . "' )
                      ";
            $res = $db->query( $query );

            $db->unlock();

            if ( $res == false )
                $db->rollback( );
            else
                $db->commit();

        }
    }

    /*!
      Returns an array of the forms for the current product.
    */
    function forms( $as_object = true)
    {
        $db = eZDB::globalDatabase();

        // include_once( "ezform/classes/ezform.php" );

        $ProductID = $this->ID;

        $return_array = array();

        $query = "SELECT FormID FROM eZTrade_ProductFormDict
                      WHERE ProductID=$ProductID
                      ";

        $db->array_query( $ret_array, $query );
        $count = count( $ret_array );
        for( $i = 0; $i < $count; $i++ )
        {
            $id = $ret_array[$i][$db->fieldName("FormID")];
            $return_array[] = $as_object ? new eZForm( $id ) : $id;
        }
        return $return_array;
    }

    /*!
      Returns every active product as a array of eZProduct objects.
    */
    function activeProducts( $sortMode="time",
                              $offset=0,
                              $limit=50,
                              $categoryID=false )
    {
       return $this->products( $sortMode, false, $offset, $limit, false, $categoryID );
    }


        /*!
      Returns every product to a category as a array of eZProduct objects.
    */
    function products( $sortMode="time",
                        $fetchNonActive=false,
                        $offset=0,
                        $limit=50,
                        $fetchDiscontinued=false,
                        $categoryID=false )
    {
       $db = eZDB::globalDatabase();

       switch( $sortMode )
       {
           case "time" :
           {
               $OrderBy = "eZTrade_Product.Published DESC";
           }
           break;

           case "alpha" :
           {
               $OrderBy = "eZTrade_Product.Name ASC";
           }
           break;

           case "alphadesc" :
           {
               $OrderBy = "eZTrade_Product.Name DESC";
           }
           break;

           default :
           {
               $OrderBy = "eZTrade_Product.Published DESC";
           }
       }

       $return_array = array();
       $product_array = array();

       $user = eZUser::currentUser();
       if ( $user )
       {
           $groups = $user->groups();
       }
       else
       {
           $groups = array();
       }

       $permissionSQLArray = eZProductCategory::generatePermissionSQL( $categoryID );
       $permissionTableSQL = $permissionSQLArray["TableSQL"];
       $permissionSQL = $permissionSQLArray["SQL"];


       if ( $fetchNonActive  == true )
       {
           $nonActiveCode = "";
       }
       else
       {
           $nonActiveCode = " eZTrade_Product.ShowProduct='1' AND";
       }
       $discontinuedCode = "";
       if ( !$fetchDiscontinued )
           $discontinuedCode = " eZTrade_Product.Discontinued='0'";

       $query = "SELECT eZTrade_Product.ID AS ProductID, eZTrade_Product.Name
                FROM $permissionTableSQL eZTrade_Product
                WHERE
                $nonActiveCode
                $discontinuedCode
                $permissionSQL
                ORDER BY $OrderBy";
       $db->array_query( $product_array, $query, array( "Limit" => $limit, "Offset" => $offset ) );

       // Batch-load all product rows in one IN() query instead of N individual get() calls
       $batchMap = [];
       if ( !empty( $product_array ) )
       {
           $idList = [];
           foreach ( $product_array as $batchRow )
               $idList[] = (int) $batchRow[$db->fieldName( 'ProductID' )];
           $batchRows = [];
           $db->array_query( $batchRows, "SELECT * FROM eZTrade_Product WHERE ID IN (" . implode( ',', $idList ) . ")" );
           foreach ( $batchRows as $batchRow )
               $batchMap[ $batchRow[$db->fieldName( 'ID' )] ] = $batchRow;
       }

       for ( $i = 0; $i < count( $product_array ); $i++ )
       {
           $pid = $product_array[$i][$db->fieldName( 'ProductID' )];
           $obj = new eZProduct();
           if ( isset( $batchMap[$pid] ) )
               $obj->hydrateRow( $batchMap[$pid], $db );
           $return_array[$i] = $obj;
       }
       return $return_array;
    }

    /*!
      Returns the voucher if this product is a voucher.
    */
    function voucher()
    {
        $db = eZDB::globalDatabase();

        $ProductID = $this->ID;

        $ret = false;

        $query = "SELECT ID FROM eZTrade_Voucher
                      WHERE ProductID='$ProductID'
                      ";

        $db->query_single( $ret, $query );

        if ( is_numeric ( $ret["ID"] ) )
        {
            $ret = new eZVoucher( $ret["ID"] );
        }

        return $ret;
    }

    /*!
      Returns the voucher information if this product is a voucher.
    */
    function voucherInformation()
    {
        $db = eZDB::globalDatabase();

        $ProductID = $this->ID;

        $ret = false;

        $query = "SELECT ID FROM eZTrade_VoucherInformation
                  WHERE ProductID='$ProductID'";

        $db->query_single( $res, $query );

        if ( isset( $res[$db->fieldName( "ID" )] ) )
        {
            $ret = new eZVoucherInformation( $res[$db->fieldName( "ID" )] );
        }

        return $ret;
    }


/*!
      Returns the review for the product.
    */
    function forum( $as_object = true )
    {
        $ini = eZINI::instance( 'site.ini' );
        $db = eZDB::globalDatabase();

        $db->array_query( $res, "SELECT ForumID FROM
                                            eZTrade_ProductForumLink
                                            WHERE ProductID='$this->ID'" );
        $forum = false;
        if ( count( $res ) == 1 )
        {
            if ( $as_object )
                $forum = new eZForum( $res[0][$db->fieldName( "ForumID" )] );
            else
                $forum = $res[0][$db->fieldName( "ForumID" )];
        }
        else
        {
            $forum = new eZForum();
            $forum->setName( $db->escapeString( $this->Name ) );

	      	$forum->setIsModerated(true);
	      	$moderatorgroup = new eZUserGroup( 1 ); //should be a variable - administrator groupid
            $forum->setModerator( $moderatorgroup );

            $forum->store();
			
			$ini = eZINI::instance( 'site.ini' );
			$linkModules = $ini->variable( "eZForumMain", "LinkModules" );
			$module_array = explode(',', $linkModules );
			unset ($linkModules);
			foreach ( $module_array as $module)
			{
				$moduleSubArray = explode( ':', $module );
				list($module_name, $forum_id) = $moduleSubArray;
				$linkModules[$module_name] = $forum_id;
			}	

            $category = new eZForumCategory( $linkModules['eZTrade'] );  //should be a variable - categoryid
            $category->addForum( $forum );

            $forumID = $forum->id();

            $db->begin( );

            $db->lock( "eZTrade_ProductForumLink" );

            $nextID = $db->nextID( "eZTrade_ProductForumLink", "ID" );

            $res = $db->query( "INSERT INTO eZTrade_ProductForumLink
                                ( ID, ProductID, ForumID )
                                VALUES
                                ( '" . (int) $nextID . "', '" . (int) $this->ID . "', '" . (int) $forumID . "' )" );

            $db->unlock();

            if ( $res == false )
                $db->rollback( );
            else
                $db->commit();


            if ( $as_object )
                $forum = new eZForum( $forumID );
            else
                $forum = $forumID;
/*				
			//insert reverse-link post
			$postTemplate = new eZTemplate( "eztrade/user/" . $ini->variable( "eZTradeMain", "TemplateDir" ),
                                        "eztrade/user/intl", $this->Language, "posttemplate.php" );

	        $postTemplateIni = new eZINI( "eztrade/user/intl/" . $this->Language . "/posttemplate.php.ini", false );
    	    $postTemplate->set_file( "post_template_tpl", "posttemplate.tpl" );
        	$postTemplate->setAllStrings();
			
			$NewMessagePostedAt = htmlspecialchars( $ini->variable( "eZForumMain", "FutureDate" ) );
			$msg = new eZForumMessage();
            $msg->setForumID( $forumID );
*/			
				
        }
        return $forum;
    }

/*!
      Returns the product which a review is connected to.
     */
    function productIDFromForum( $ForumID )
    {
        $db = eZDB::globalDatabase();

        $ProductID = 0;

        $db->array_query( $result, "SELECT ProductID FROM
                                    eZTrade_ProductForumLink
                                    WHERE ForumID='$ForumID' GROUP BY ProductID" );

        if( count( $result ) > 0 )
        {
            $ProductID = $result[0][$db->fieldName("ProductID")];
        }

        return $ProductID;
    }

 /*!
      Adds an file to the product.
      $value can either be a eZVirtualFile or an ID
    */
    function addFile( $value )
    {
        if ( get_class( $value ) == "ezvirtualfile" )
        {
            $fileID = $value->id();
        }
        else
            $fileID = $value;

        $db = eZDB::globalDatabase();

        $db->begin( );

        $db->lock( "eZTrade_ProductFileLink" );

        $nextID = $db->nextID( "eZTrade_ProductFileLink", "ID" );

        $timeStamp = eZDateTime::timeStamp( true );

        $res = $db->query( "INSERT INTO eZTrade_ProductFileLink
                         ( ID, ProductID, FileID, Created ) VALUES ( '" . (int) $nextID . "', '" . (int) $this->ID . "', '" . (int) $fileID . "', '" . (int) $timeStamp . "' )" );

        $db->unlock();

        if ( $res == false )
            $db->rollback( );
        else
            $db->commit();
    }

    /*!
      Deletes an file from the product.
      $value can either be a eZVirtualFile or an ID

      NOTE: the file does not get deleted from the file catalogue.
    */
    function deleteFile( $value )
    {
        if ( get_class( $value ) == "ezvirtualfile" )
        {
            $fileID = $value->id();

        }
        else
            $fileID = $value;

        $db = eZDB::globalDatabase();
        $db->query( "DELETE FROM eZTrade_ProductFileLink WHERE ProductID='$this->ID' AND FileID='$fileID'" );
    }

    /*!
      Returns every file to a product as an array of eZFile objects.
    */
    function files( $as_object = true )
    {
        $db = eZDB::globalDatabase();

        $return_array = array();
        $file_array = array();

        $db->array_query( $file_array, "SELECT FileID, Created FROM eZTrade_ProductFileLink WHERE ProductID='$this->ID' ORDER BY Created" );

        for ( $i=0; $i < count($file_array); $i++ )
        {
            $id = $file_array[$i][$db->fieldName("FileID")];
            $return_array[$i] = $as_object ? new eZVirtualFile( $id, false ) : $id;
        }

        return $return_array;
    }


    var $ID;
    var $Name;

    // XML of the product information.
    var $Contents;
    var $Brief;
    var $Description;
    var $Keywords;
    var $ProductNumber;
    var $CatalogNumber;
    var $ShowPrice;
    var $ShowProduct;
    var $Discontinued;
    var $ExternalLink;
    var $IsHotDeal;
    var $Weight;
    var $RemoteID;
    var $VATTypeID;
    var $BoxTypeID;
    var $ShippingGroupID;
    var $ProductType;
    var $Price;
    var $ListPrice;
    var $ExpiryTime;
    var $StockDate;
    var $IncludesVAT;
    var $FlatUPS;
    var $FlatUSPS;
    var $FlatDHL;
    var $FlatCombine;
}

?>