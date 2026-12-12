<?php
//
// $Id: ezshippingtype.php 8565 2001-11-21 17:34:16Z br $
//
// Definition of eZShippingType class
//
// Created on: <22-Feb-2001 11:48:05 bf>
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
//! This class handles shipping types.
/*!
  Shipping types is different kinds of shipping methods,
  e.g. Fed. Ex. and DHL could be different shipping types.

  \sa eZProduct
*/

// include_once( "classes/ezdb.php" );
// include_once( "classes/ezdatetime.php" );
// include_once( "eztrade/classes/ezvattype.php" );
// include_once( "eztrade/classes/ezshippinggroup.php" );

class eZShippingType
{
    /*!
      Constructs a new object.
    */
    function __construct( $id=-1 )
    {
        if ( $id != -1 )
        {
            $this->ID = $id;
            $this->get( $this->ID );
        }
    }

    /*!
      Stores/updates the Shipping type in the database.
    */
    function store()
    {
        $db = eZDB::globalDatabase();
        $db->begin();

        $this->Name = $db->escapeString( $this->Name );

        if ( !isset( $this->ID ) )
        {
            $timeStamp = (new eZDateTime())->timeStamp( true );
            $db->lock( "eZTrade_ShippingType" );
            $nextID = $db->nextID( "eZTrade_ShippingType", "ID" );
            $res[] = $db->query( "INSERT INTO eZTrade_ShippingType
                       ( ID,
		                 Name,
		                 VATTypeID,
		                 IsDefault,
		                 Created )
                       VALUES
		               ( '" . (int) $nextID . "',
                         '$this->Name',
		                 '" . (int) $this->VATTypeID . "',
		                 '" . (int) $this->IsDefault . "',
		                 '" . (int) $timeStamp . "' )" );
            $db->unlock();
			$this->ID = $nextID;
        }
        else
        {
            $res[] = $db->query( "UPDATE eZTrade_ShippingType SET
                        Name='$this->Name',
  	                    VATTypeID='" . (int) $this->VATTypeID . "',
  	                    IsDefault='" . (int) $this->IsDefault . "',
  	                    Created=Created
                        WHERE ID='$this->ID'" );
        }

        eZDB::finish( $res, $db );
        return true;
    }

    /*!
      Fetches the Shipping Type from the database.
    */
    function get( $id=-1 )
    {
        $db = eZDB::globalDatabase();

        if ( $id != -1  )
        {
            $db->array_query( $shipping_array, "SELECT * FROM eZTrade_ShippingType WHERE ID='$id'" );

            if ( count( $shipping_array ) > 1 )
            {
                die( "Error: Shipping Types's with the same ID was found in the database. This shouldn't happen." );
            }
            else if( count( $shipping_array ) == 1 )
            {
                $this->ID =& $shipping_array[0][$db->fieldName( "ID" )];
                $this->Name =& $shipping_array[0][$db->fieldName( "Name" )];
                $this->VATTypeID =& $shipping_array[0][$db->fieldName( "VATTypeID" )];
                $this->IsDefault =& $shipping_array[0][$db->fieldName( "IsDefault" )];
            }
        }
    }

    /*!
      Retrieves all the VAT types from the database.
    */
    function getAll()
    {
        $db = eZDB::globalDatabase();

        $return_array = array();
        $shipping_array = array();

        $db->array_query( $shipping_array, "SELECT ID FROM eZTrade_ShippingType ORDER BY Created" );

        for ( $i=0; $i<count($shipping_array); $i++ )
        {
            $return_array[$i] = new eZShippingType( $shipping_array[$i][$db->fieldName( "ID" )] );
        }

        return $return_array;
    }

    /*!
      Deletes a Shipping Type from the database.
    */
    function delete()
    {
        $db = eZDB::globalDatabase();

        $db->query( "DELETE FROM eZTrade_ShippingValue WHERE ShippingTypeID='$this->ID'" );

        $db->query( "DELETE FROM eZTrade_ShippingType WHERE ID='$this->ID'" );
    }

    /*!
      Sets this shipping type to be the default shipping type.
    */
    function setAsDefault()
    {
        $db = eZDB::globalDatabase();
        $db->begin();

        $res[] = $db->query( "UPDATE eZTrade_ShippingType SET IsDefault='0', Created=Created" );
        $res[] = $db->query( "UPDATE eZTrade_ShippingType SET IsDefault='1', Created=Created WHERE ID='$this->ID'" );

        eZDB::finish( $res, $db );
    }

    /*!
      Returns true if this is the default type.
    */
    function isDefault()
    {
        if ( $this->IsDefault == 0 )
            return false;
        else
            return true;
    }

    /*!
      Returns the default shipping type.
    */
    function defaultType()
    {
        $db = eZDB::globalDatabase();

        $shipping_array = array();

        $db->array_query( $shipping_array, "SELECT ID FROM eZTrade_ShippingType WHERE IsDefault='1'" );

        $ret = false;
        if ( count( $shipping_array ) == 1 )
        {
            $ret = new eZShippingType( $shipping_array[0][$db->fieldName( "ID" )] );
        }

        return $ret;
    }


    /*!
      Returns the object ID to the option. This is the unique ID stored in the database.
    */
    function id()
    {
       return $this->ID;
    }

    /*!
      Returns the name of the vat type.
    */
    function name()
    {
		if  ( substr($this->ID, 0, 3) == "UPS" )
		{
	        // include_once( "eztrade/classes/ezupsxml.php" );
			$ups = new upsRate('','','');
			$upsRateNames = $ups->upsRateNames;
			$nameID = substr($this->ID, 3);
			return $upsRateNames[$nameID];
		}
		else
        return $this->Name;
    }


    /*!
      Sets the name of the vat type.
    */
    function setName( $value )
    {
        $this->Name = $value;
    }

    /*!
      Sets the VAT type.
    */
    function setVATType( $type )
    {
        if ( is_a( $type, "eZVATType" ) )
        {
           $this->VATTypeID = $type->id();
        }
    }


    /*!
      Returns the VAT type.

      False if no type is assigned.
    */
    function vatType( )
    {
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
	  		$cart = new eZCart();
			$session = eZSession::globalSession();
			// if no session exist create one.
			if ( !$session->fetch() )
		    	$session->store();
		
			// get the cart or create it
			$cart = $cart->getBySession( $session, "Cart" );

			/*
			if ( !$cart || !$cart->items() )
			{
			    eZHTTPTool::header( "Location: /trade/cart/" );
			    exit();
			}
			*/

           if ( eZHTTPTool::getVar( "ShippingTypeID" ) )
			   $currentTypeID = eZHTTPTool::getVar( "ShippingTypeID" );
			elseif ( isset( $cart->AddressID ) )
				$currentTypeID = $cart->AddressID;
			else
                $currentTypeID = "";
            
           $mainAddress = $user->mainAddress();
           if ( is_a ( $mainAddress, "eZAddress" ) )
           {
               $country = $mainAddress->country();
               $region = $mainAddress->region();
               if ( ( is_a( $country, "eZCountry") ) and ( $country->hasVAT() == true )
			   || ( is_a( $region, "eZRegion" ) ) and ( $region->hasVAT() == true ) 
			   || ( $currentTypeID != "" ) )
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

       return $ret;
    }

    var $ID;
    var $Name;
    var $VATTypeID;
    var $IsDefault;
}

?>