<?php

    Class eZResponseMultiple
    {
        function __construct( $id = "-1" )
        {
            if ( $id != -1 )
            {
                $this->ID = $id;
                $this->get( $this->ID );
            }
        }

        function get( $id = "-1" )
        {
            $SqlQuery = "SELECT
                           ID,
                           ResponseID,
                           QuestionID,
                           ChoiceID,
                           Other
                         FROM
                           eZSurvey_ResponseMultiple
                         WHERE
                           ID = '$id'";

            $db = eZDB::globalDatabase();

            $db->array_query( $object_array, $SqlQuery );
            if ( count( $object_array ) > 1 )
            {
                die( "Error: More than one object with the same ID found." );
            }
            elseif ( count( $object_array ) == 1 )
            {
                $this->ID = $object_array[ 0 ][ "ID" ];
                $this->ResponseID = $object_array[ 0 ][ "ResponseID" ];
                $this->QuestionID = $object_array[ 0 ][ "QuestionID" ];
                $this->ChoiceID = $object_array[ 0 ][ "ChoiceID" ];
                $this->Other = $object_array[ 0 ][ "Other" ];

                return $this;
            }
        }

        function getAll( $OrderBy = "ID", $ResponseID = "", $QuestionID = "", $LimitStart = "None", $LimitBy = "None" )
        {
            $db = eZDB::globalDatabase();
    
            // order by
            switch ( strtolower( $OrderBy ) )
            {
                case "choiceid":
                    $OrderBy = "ORDER BY ChoiceID";
                    break;
                    
                default:
                    $OrderBy = "ORDER BY ID";
                    break;
            }
    
            // limit
            if ( is_numeric( $LimitStart ) )
            {
                $LimitArray = array( "Offset" => $LimitStart );
    
                if ( is_numeric( $LimitBy ) )
                {
                    $LimitArray = array_merge( $LimitArray, array( "Limit" => $LimitBy ) );
                }
            }
            else
            {
                $LimitArray = array();
            }
            
            // condi��es
            if ( $ResponseID != "" ) { $SqlCond .= " AND ResponseID = '$ResponseID'"; }
            if ( $QuestionID != "" ) { $SqlCond .= " AND QuestionID = '$QuestionID'"; }
            
            $SQLQuery = "SELECT
                            ID as A
                        FROM
                            eZSurvey_ResponseMultiple";
                            
            if ( $SqlCond != "" )
            {
                $SQLQuery .= " WHERE " . substr( $SqlCond, 4, strlen($SqlCond) );
            }
            
            $response_array = array();
            $return_array = array();
            
            $db->array_query( $response_array, $SQLQuery );
    
            foreach ( $response_array as $responseItem )
            {
                $return_array[] = new eZResponseMultiple( $responseItem[ $db->fieldName( "A" ) ] );
            }
            return $return_array;
        }
        
        function store()
        {
            $ret = false;
            $db = eZDB::globalDatabase();
            $db->begin();

            if ( !isSet( $this->ID) )
            {
                // create
                $db->lock( "eZSurvey_ResponseMultiple" );
                $this->ID = $db->nextID( "eZSurvey_ResponseMultiple", "ID" );
                $res[] = $db->query( "INSERT INTO eZSurvey_ResponseMultiple
                                   (ID, ResponseID, QuestionID, ChoiceID, Other)
                                   VALUES (
                                    '" . (int) $this->ID . "',
                                    '" . (int) $this->ResponseID . "',
                                    '" . (int) $this->QuestionID . "',
                                    '" . (int) $this->ChoiceID . "',
                                    '$this->Other'
                                   )");

                $db->unlock();
            }
            else
            {
                // update
                $db->lock( "eZSurvey_ResponseMultiple" );
                $res[] = $db->query( "UPDATE eZSurvey_ResponseMultiple set
                                      ID = '" . (int) $this->ID . "',
                                      ResponseID = '" . (int) $this->ResponseID . "',
                                      QuestionID = '" . (int) $this->QuestionID . "',
                                      ChoiceID = '" . (int) $this->ChoiceID . "',
                                      Other = '$this->Other'
                                      WHERE ID = '$this->ID'");

                $db->unlock();
            }
            eZDB::finish( $res, $db );
            return true;
        }

        function delete()
        {
            $db = eZDB::globalDatabase();
            $db->begin();

            $res[] = $db->query( "DELETE FROM eZSurvey_ResponseMultiple WHERE ID='$this->ID'" );

            eZDB::finish( $res, $db );
        }
        
        function deleteResponse( $ResponseID, $QuestionID )
        {
            $db = eZDB::globalDatabase();
            $db->begin();
            
            $res[] = $db->query( "DELETE FROM eZSurvey_ResponseMultiple WHERE ResponseID = '$ResponseID' AND QuestionID = '$QuestionID'" );
            
            eZDB::finish( $res, $db );
        }

        function deleteByQuestion( $QuestionID )
        {
            $db = eZDB::globalDatabase();
            $db->begin();
            
            $res[] = $db->query( "DELETE FROM eZSurvey_ResponseMultiple WHERE QuestionID = '$QuestionID'" );
            
            eZDB::finish( $res, $db );
        }
        
        // get functions
        function id() { return $this->ID; }
        function responseID() { return $this->ResponseID; }
        function questionID() { return $this->QuestionID; }
        function choiceID() { return $this->ChoiceID; }
        function other() { return $this->Other; }

        // set functions
        function setID( $value ) { $this->ID = $value; }
        function setResponseID( $value ) { $this->ResponseID = $value; }
        function setQuestionID( $value ) { $this->QuestionID = $value; }
        function setChoiceID( $value ) { $this->ChoiceID = $value; }
        function setOther( $value ) { $this->Other = $value; }

        // internal variables
        var $ID;
        var $ResponseID;
        var $QuestionID;
        var $ChoiceID;
        var $Other;
    }

?>
